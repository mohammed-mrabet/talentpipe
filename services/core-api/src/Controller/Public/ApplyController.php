<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Dto\PublicApplicationInput;
use App\Entity\Application;
use App\Entity\Candidate;
use App\Http\ApiException;
use App\Outbox\EventRecorder;
use App\Repository\ApplicationRepository;
use App\Repository\CandidateRepository;
use App\Repository\JobOfferRepository;
use App\Storage\CvStorage;
use App\Storage\PdfInspector;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ApplyController
{
    public function __construct(
        private readonly JobOfferRepository $jobs,
        private readonly CandidateRepository $candidates,
        private readonly ApplicationRepository $applications,
        private readonly CvStorage $storage,
        private readonly EventRecorder $events,
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'limiter.application_per_ip')]
        private readonly RateLimiterFactory $perIp,
        #[Autowire(service: 'limiter.application_per_email')]
        private readonly RateLimiterFactory $perEmail,
    ) {
    }

    #[Route('/api/public/jobs/{id}/applications', methods: ['POST'])]
    public function __invoke(string $id, Request $request): JsonResponse
    {
        $this->consume($this->perIp->create((string) $request->getClientIp()));

        $job = Uuid::isValid($id) ? $this->jobs->find($id) : null;
        if (null === $job || !$job->isOpenForApplications()) {
            throw new ApiException(404, 'This offer does not exist or is no longer open.');
        }

        $input = PublicApplicationInput::fromRequest($request);
        if ('' !== $input->website) {
            // Honeypot filled: answer like a success so the bot learns nothing, store nothing.
            return new JsonResponse(['reference' => strtoupper(bin2hex(random_bytes(5)))], 201);
        }
        $violations = $this->validator->validate($input);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $v) {
                $errors[$v->getPropertyPath()][] = (string) $v->getMessage();
            }
            throw new ApiException(422, 'The application contains invalid data.', $errors);
        }
        $this->consume($this->perEmail->create(Candidate::normalizeEmail($input->email)));

        \assert(null !== $input->cv);
        $problems = PdfInspector::inspect((string) $input->cv->getRealPath());
        if ([] !== $problems) {
            throw new ApiException(422, 'The CV was refused.', ['cv' => $problems]);
        }

        $now = $this->clock->now();
        $candidate = $this->candidates->findOneByEmail($input->email);
        if (null === $candidate) {
            $candidate = new Candidate($input->fullName, $input->email, $input->phone, $now);
            $this->em->persist($candidate);
        } else {
            if (null !== $this->applications->findOneBy(['job' => $job, 'candidate' => $candidate])) {
                throw new ApiException(409, 'You have already applied to this offer.');
            }
            $candidate->updateContact($input->fullName, $input->phone);
        }

        $stored = $this->storage->store($input->cv);
        try {
            $application = new Application($job, $candidate, $stored, $input->coverLetter, $now, $now);
            $this->em->persist($application);
            $this->events->applicationSubmitted($application);
            $this->em->flush();
        } catch (\Throwable $e) {
            // No orphan file on disk if the database refused the application.
            $this->storage->delete((string) $stored->storageKey);
            throw $e;
        }

        return new JsonResponse(['reference' => $application->getReference()], 201);
    }

    private function consume(\Symfony\Component\RateLimiter\LimiterInterface $limiter): void
    {
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            $retry = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            throw new ApiException(429, 'Too many applications, please try again later.', [], ['Retry-After' => (string) $retry]);
        }
    }
}
