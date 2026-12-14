<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Entity\Application;
use App\Entity\StageTransition;
use App\Outbox\EventRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\CompletedEvent;

/** After every transition: an audit row and a domain event, in the same unit of work. */
final class AuditTrailListener
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EventRecorder $events,
    ) {
    }

    #[AsEventListener(event: 'workflow.application.completed')]
    public function __invoke(CompletedEvent $event): void
    {
        $application = $event->getSubject();
        if (!$application instanceof Application) {
            return;
        }
        $transition = $event->getTransition();
        if (null === $transition) {
            return;
        }
        $context = $event->getContext();
        $from = $transition->getFroms()[0];
        // A transition from several places (reject): keep the place we actually left.
        foreach ($transition->getFroms() as $place) {
            if (($context['previous'] ?? null) === $place) {
                $from = $place;
            }
        }
        $to = $transition->getTos()[0];
        $actor = (string) ($context['actor'] ?? 'system');

        $this->em->persist(new StageTransition(
            $application,
            $from,
            $to,
            $transition->getName(),
            $actor,
            isset($context['reason']) ? (string) $context['reason'] : null,
            $context['now'] ?? new \DateTimeImmutable(),
        ));
        $this->events->stageChanged($application, $from, $to, $actor);
    }
}
