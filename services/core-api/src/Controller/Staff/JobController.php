<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Domain\ContractType;
use App\Domain\WorkMode;
use App\Dto\JobInput;
use App\Entity\JobOffer;
use App\Http\ApiException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\JobOfferRepository;
use App\Security\ApplicationVoter;
use App\Security\StaffUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[Route('/api/jobs')]
final class JobController extends AbstractController
{
    public function __construct(
        private readonly JobOfferRepository $jobs,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] StaffUser $user): JsonResponse
    {
        [$page, $size] = Pagination::fromRequest($request);
        $status = $request->query->get('status');
        $result = $this->jobs->searchForStaff($user, \is_string($status) ? $status : null, $page, $size);

        return Pagination::response(array_map(Presenter::staffJob(...), $result['items']), $result['total'], $page, $size);
    }

    #[Route('', methods: ['POST'])]
    public function create(
        #[MapRequestPayload(validationGroups: ['create'])] JobInput $in,
        #[CurrentUser] StaffUser $user,
    ): JsonResponse {
        if (!$user->isRecruiterOrAdmin()) {
            throw new ApiException(403, 'Only recruiters and administrators can create offers.');
        }
        $job = new JobOffer(
            (string) $in->title,
            (string) $in->department,
            (string) $in->location,
            ContractType::from((string) $in->contractType),
            WorkMode::from((string) $in->workMode),
            (string) $in->description,
            (string) $in->requirements,
            $in->hiringManagerId,
            $user->getUserIdentifier(),
            $this->clock->now(),
        );
        $this->em->persist($job);
        $this->em->flush();

        return new JsonResponse(Presenter::staffJob($job), 201);
    }

    #[Route('/{id}', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $job = $this->load($id, ApplicationVoter::VIEW);

        return new JsonResponse(Presenter::staffJob($job));
    }

    #[Route('/{id}', methods: ['PATCH'])]
    public function update(string $id, #[MapRequestPayload(validationGroups: ['update'])] JobInput $in): JsonResponse
    {
        $job = $this->load($id, ApplicationVoter::EDIT);
        $changes = array_filter([
            'title' => $in->title,
            'department' => $in->department,
            'location' => $in->location,
            'contractType' => null !== $in->contractType ? ContractType::from($in->contractType) : null,
            'workMode' => null !== $in->workMode ? WorkMode::from($in->workMode) : null,
            'description' => $in->description,
            'requirements' => $in->requirements,
            'hiringManagerId' => $in->hiringManagerId,
        ], static fn ($v) => null !== $v);
        $job->update($changes, $this->clock->now());
        $this->em->flush();

        return new JsonResponse(Presenter::staffJob($job));
    }

    #[Route('/{id}/publish', methods: ['POST'])]
    public function publish(string $id): JsonResponse
    {
        $job = $this->load($id, ApplicationVoter::EDIT);
        try {
            $job->publish($this->clock->now());
        } catch (\DomainException $e) {
            throw new ApiException(409, $e->getMessage());
        }
        $this->em->flush();

        return new JsonResponse(Presenter::staffJob($job));
    }

    #[Route('/{id}/close', methods: ['POST'])]
    public function close(string $id): JsonResponse
    {
        $job = $this->load($id, ApplicationVoter::EDIT);
        $job->close($this->clock->now());
        $this->em->flush();

        return new JsonResponse(Presenter::staffJob($job));
    }

    private function load(string $id, string $attribute): JobOffer
    {
        $job = Uuid::isValid($id) ? $this->jobs->find($id) : null;
        // 404 (not 403) when the user may not see it: do not confirm that it exists.
        if (null === $job || !$this->isGranted(ApplicationVoter::VIEW, $job)) {
            throw new ApiException(404, 'Job offer not found.');
        }
        if (!$this->isGranted($attribute, $job)) {
            throw new ApiException(403, 'You are not allowed to modify this offer.');
        }

        return $job;
    }
}
