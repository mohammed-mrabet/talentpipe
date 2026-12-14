<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Application;
use App\Security\StaffUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/** Plugs TransitionPolicy into the workflow, so `can()` and `apply()` both respect it. */
final class ApplicationGuardListener
{
    public const CODE_FORBIDDEN = 'talentpipe.transition_forbidden';

    public function __construct(private readonly Security $security)
    {
    }

    #[AsEventListener(event: 'workflow.application.guard')]
    public function __invoke(GuardEvent $event): void
    {
        $user = $this->security->getUser();
        $application = $event->getSubject();
        if (!$application instanceof Application) {
            return;
        }
        if (!$user instanceof StaffUser || !TransitionPolicy::allows($user, $application, $event->getTransition()->getName())) {
            $event->addTransitionBlocker(new TransitionBlocker('You are not allowed to perform this transition.', self::CODE_FORBIDDEN));
        }
    }
}
