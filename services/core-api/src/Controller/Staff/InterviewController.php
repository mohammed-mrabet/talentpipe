<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Dto\FeedbackInput;
use App\Http\ApiException;
use App\Http\Presenter;
use App\Repository\InterviewRepository;
use App\Security\ApplicationVoter;
use App\Security\StaffUser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

final class InterviewController extends AbstractController
{
    public function __construct(
        private readonly InterviewRepository $interviews,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Feedback is written by the interviewer (or a recruiter/admin), once the interview exists. */
    #[Route('/api/interviews/{id}/feedback', methods: ['PUT'])]
    public function feedback(string $id, #[MapRequestPayload] FeedbackInput $in, #[CurrentUser] StaffUser $user): JsonResponse
    {
        $interview = Uuid::isValid($id) ? $this->interviews->find($id) : null;
        if (null === $interview || !$this->isGranted(ApplicationVoter::VIEW, $interview->getApplication())) {
            throw new ApiException(404, 'Interview not found.');
        }
        if ($interview->getInterviewerId() !== $user->getUserIdentifier() && !$user->isRecruiterOrAdmin()) {
            throw new ApiException(403, 'Only the interviewer can record feedback.');
        }
        $interview->recordFeedback($in->score, $in->feedback);
        $this->em->flush();

        return new JsonResponse(Presenter::interview($interview));
    }
}
