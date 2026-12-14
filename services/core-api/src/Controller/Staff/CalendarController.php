<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Entity\Interview;
use App\Http\ApiException;
use App\Repository\InterviewRepository;
use App\Security\StaffUser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Interviews over a period (calendar view), scoped to what the user may see. */
final class CalendarController
{
    public const MAX_DAYS = 62;

    public function __construct(private readonly InterviewRepository $interviews)
    {
    }

    #[Route('/api/interviews', methods: ['GET'])]
    public function __invoke(Request $request, #[CurrentUser] StaffUser $user): JsonResponse
    {
        try {
            $from = new \DateTimeImmutable((string) $request->query->get('from'), new \DateTimeZone('UTC'));
            $to = new \DateTimeImmutable((string) $request->query->get('to'), new \DateTimeZone('UTC'));
        } catch (\Exception) {
            throw new ApiException(422, 'from and to must be ISO-8601 dates.');
        }
        if ($to <= $from || $from->diff($to)->days > self::MAX_DAYS) {
            throw new ApiException(422, sprintf('The period must be positive and at most %d days.', self::MAX_DAYS));
        }

        return new JsonResponse(array_map(static function (Interview $i): array {
            $a = $i->getApplication();

            return [
                'id' => $i->getId()->toRfc4122(),
                'scheduledAt' => $i->getScheduledAt()->format(\DATE_ATOM),
                'endsAt' => $i->endsAt()->format(\DATE_ATOM),
                'durationMinutes' => $i->getDurationMinutes(),
                'location' => $i->getLocation(),
                'interviewerId' => $i->getInterviewerId(),
                'applicationId' => $a->getId()->toRfc4122(),
                'candidateName' => $a->getCandidate()->getFullName(),
                'jobTitle' => $a->getJob()->getTitle(),
                'hasFeedback' => null !== $i->getScore(),
            ];
        }, $this->interviews->between($user, $from, $to)));
    }
}
