<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Repository\ApplicationRepository;
use App\Security\StaffUser;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Recruitment KPIs, scoped to what the user may see. */
final class DashboardController
{
    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/api/dashboard', methods: ['GET'])]
    public function __invoke(#[CurrentUser] StaffUser $user): JsonResponse
    {
        $byStage = $this->applications->countByStage($user);
        $total = array_sum($byStage);
        $decided = $byStage['hired'] + $byStage['rejected'];

        $hired = $this->applications->hiredSince($user, $this->clock->now()->modify('-90 days'));
        $days = array_map(
            static fn ($a) => (($a->getClosedAt() ?? $a->getUpdatedAt())->getTimestamp() - $a->getSubmittedAt()->getTimestamp()) / 86400,
            $hired,
        );

        return new JsonResponse([
            'totalApplications' => $total,
            'byStage' => $byStage,
            'inProgress' => $total - $decided,
            // Share of decided applications that ended in a hire.
            'hireRate' => $decided > 0 ? round($byStage['hired'] / $decided, 3) : null,
            'averageDaysToHire90d' => [] === $days ? null : round(array_sum($days) / \count($days), 1),
            'topJobs' => $this->applications->countByJob($user, 5),
        ]);
    }
}
