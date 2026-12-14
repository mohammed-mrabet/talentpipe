<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Application;
use App\Security\StaffUser;

/**
 * Who may fire which transition of the recruitment process.
 *
 *  - Recruiters run the funnel (screen, invite, reject).
 *  - The decision to make an offer and to hire belongs to the hiring manager
 *    who owns the offer (or an administrator), not to the recruiter.
 */
final class TransitionPolicy
{
    public static function allows(StaffUser $user, Application $application, string $transition): bool
    {
        if ($user->hasRole('ADMIN')) {
            return true;
        }
        $ownsJob = $user->getUserIdentifier() === $application->getJob()->getHiringManagerId();

        return match ($transition) {
            'screen', 'invite' => $user->hasRole('RECRUITER'),
            'reject' => $user->hasRole('RECRUITER') || $ownsJob,
            'make_offer', 'hire' => $ownsJob,
            default => false,
        };
    }
}
