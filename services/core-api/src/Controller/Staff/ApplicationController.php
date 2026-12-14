<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Dto\InterviewInput;
use App\Dto\RatingInput;
use App\Dto\TransitionInput;
use App\Entity\Application;
use App\Entity\Interview;
use App\Http\ApiException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Outbox\EventRecorder;
use App\Repository\ApplicationRepository;
use App\Repository\InterviewRepository;
use App\Repository\StageTransitionRepository;
use App\Security\ApplicationVoter;
use App\Security\StaffUser;
use App\Storage\CvStorage;
use App\Workflow\ApplicationGuardListener;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

#[Route('/api/applications')]
final class ApplicationController extends AbstractController
{
    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly StageTransitionRepository $transitions,
        private readonly InterviewRepository $interviews,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly CvStorage $storage,
        private readonly EventRecorder $events,
        #[Target('application')]
        private readonly WorkflowInterface $workflow,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] StaffUser $user): JsonResponse
    {
        [$page, $size] = Pagination::fromRequest($request, 50);
        $jobId = $request->query->get('jobId');
        $stage = $request->query->get('stage');
        $result = $this->applications->searchForStaff(
            $user,
            \is_string($jobId) ? $jobId : null,
            \is_string($stage) ? $stage : null,
            $page,
            $size,
            'match' === $request->query->get('sort') ? 'match' : 'recent',
        );

        return Pagination::response(
            array_map(fn (Application $a) => Presenter::application($a, $this->allowedTransitions($a)), $result['items']),
            $result['total'],
            $page,
            $size,
        );
    }

    #[Route('/{id}', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $a = $this->load($id);

        return new JsonResponse(Presenter::application($a, $this->allowedTransitions($a), true));
    }

    #[Route('/{id}/transitions', methods: ['POST'])]
    public function transition(string $id, #[MapRequestPayload] TransitionInput $in, #[CurrentUser] StaffUser $user): JsonResponse
    {
        $a = $this->load($id);
        try {
            // Optimistic lock: refuse if the card changed since the user loaded it.
            $this->em->lock($a, LockMode::OPTIMISTIC, $in->expectedVersion);
        } catch (OptimisticLockException) {
            throw new ApiException(409, 'This application was moved by someone else. Reload and try again.');
        }

        $blockers = $this->workflow->buildTransitionBlockerList($a, $in->transition);
        if (!$blockers->isEmpty()) {
            foreach ($blockers as $blocker) {
                if (ApplicationGuardListener::CODE_FORBIDDEN === $blocker->getCode()) {
                    throw new ApiException(403, 'You are not allowed to perform this transition.');
                }
            }
            throw new ApiException(409, sprintf('Transition "%s" is not possible from stage "%s".', $in->transition, $a->getStage()));
        }
        if ('reject' === $in->transition && (null === $in->reason || '' === trim($in->reason))) {
            throw new ApiException(422, 'A reason is required to reject an application.', ['reason' => ['This value should not be blank.']]);
        }

        $this->workflow->apply($a, $in->transition, [
            'actor' => $user->getUserIdentifier(),
            'reason' => $in->reason,
            'previous' => $a->getStage(),
            'now' => $this->clock->now(),
        ]);
        $this->em->flush();

        return new JsonResponse(Presenter::application($a, $this->allowedTransitions($a)));
    }

    #[Route('/{id}/history', methods: ['GET'])]
    public function history(string $id): JsonResponse
    {
        $a = $this->load($id);

        return new JsonResponse(array_map(Presenter::transition(...), $this->transitions->history($a)));
    }

    #[Route('/{id}/rating', methods: ['PUT'])]
    public function rate(string $id, #[MapRequestPayload] RatingInput $in): JsonResponse
    {
        $a = $this->load($id);
        $a->rate($in->rating, $this->clock->now());
        $this->em->flush();

        return new JsonResponse(Presenter::application($a, $this->allowedTransitions($a)));
    }

    #[Route('/{id}/cv', methods: ['GET'])]
    public function downloadCv(string $id): BinaryFileResponse
    {
        $a = $this->load($id);
        $cv = $a->getCv();
        if (null === $cv || null === $cv->storageKey || !$this->storage->exists($cv->storageKey)) {
            throw new ApiException(404, 'No CV for this application.');
        }
        $response = new BinaryFileResponse($this->storage->path($cv->storageKey));
        $response->headers->set('Content-Type', 'application/pdf');
        // Always a download, never rendered inline by the browser in the app's origin.
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, (string) $cv->originalName, 'cv.pdf');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/{id}/interviews', methods: ['GET'])]
    public function listInterviews(string $id): JsonResponse
    {
        $a = $this->load($id);

        return new JsonResponse(array_map(Presenter::interview(...), $this->interviews->findBy(['application' => $a], ['scheduledAt' => 'ASC'])));
    }

    #[Route('/{id}/interviews', methods: ['POST'])]
    public function scheduleInterview(string $id, #[MapRequestPayload] InterviewInput $in, #[CurrentUser] StaffUser $user): JsonResponse
    {
        $a = $this->load($id);
        if (!$this->isGranted(ApplicationVoter::EDIT, $a)) {
            throw new ApiException(403, 'Only recruiters can schedule interviews.');
        }
        if ('interview' !== $a->getStage()) {
            throw new ApiException(409, 'Move the application to the "interview" stage first.');
        }
        // All timestamps are stored in UTC; the client's offset is applied here.
        $start = (new \DateTimeImmutable($in->scheduledAt))->setTimezone(new \DateTimeZone('UTC'));
        if ($start <= $this->clock->now()) {
            throw new ApiException(422, 'The interview must be in the future.', ['scheduledAt' => ['Must be in the future.']]);
        }
        $end = $start->modify(sprintf('+%d minutes', $in->durationMinutes));
        if ($this->interviews->hasOverlap($in->interviewerId, $start, $end)) {
            throw new ApiException(409, 'The interviewer already has an interview at that time.');
        }

        $interview = new Interview($a, $start, $in->durationMinutes, $in->location, $in->interviewerId, $user->getUserIdentifier());
        $this->em->persist($interview);
        $this->events->interviewScheduled($interview);
        $this->em->flush();

        return new JsonResponse(Presenter::interview($interview), 201);
    }

    /** @return list<string> */
    private function allowedTransitions(Application $a): array
    {
        return array_values(array_map(
            static fn ($t) => $t->getName(),
            $this->workflow->getEnabledTransitions($a),
        ));
    }

    private function load(string $id): Application
    {
        $a = Uuid::isValid($id) ? $this->applications->find($id) : null;
        if (null === $a || !$this->isGranted(ApplicationVoter::VIEW, $a)) {
            throw new ApiException(404, 'Application not found.');
        }

        return $a;
    }
}
