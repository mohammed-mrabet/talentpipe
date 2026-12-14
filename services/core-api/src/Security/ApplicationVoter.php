<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Application;
use App\Entity\JobOffer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Object-level access: a hiring manager sees only the offers they own and the
 * applications to those offers (no peeking at other teams' candidates).
 *
 * @extends Voter<string, JobOffer|Application>
 */
final class ApplicationVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const EDIT = 'EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT], true)
            && ($subject instanceof JobOffer || $subject instanceof Application);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof StaffUser) {
            return false;
        }
        $job = $subject instanceof Application ? $subject->getJob() : $subject;
        $owns = $job->getHiringManagerId() === $user->getUserIdentifier();

        return match ($attribute) {
            self::VIEW => $user->isRecruiterOrAdmin() || $owns,
            // Editing offers and interview planning is recruiting work.
            self::EDIT => $user->isRecruiterOrAdmin(),
            default => false,
        };
    }
}
