<?php

declare(strict_types=1);

namespace App\Outbox;

use App\Entity\Application;
use App\Entity\Interview;
use App\Entity\OutboxMessage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Writes domain events to the outbox. Callers flush inside their own
 * transaction, so the event is committed together with the change.
 */
class EventRecorder
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function applicationSubmitted(Application $a): void
    {
        $this->record('application.submitted', self::ref($a));
    }

    public function stageChanged(Application $a, string $from, string $to, string $actorId): void
    {
        $this->record('application.stage_changed', self::ref($a) + ['from' => $from, 'to' => $to, 'changedBy' => $actorId]);
    }

    public function interviewScheduled(Interview $i): void
    {
        $this->record('interview.scheduled', self::ref($i->getApplication()) + [
            'interviewId' => $i->getId()->toRfc4122(),
            'scheduledAt' => $i->getScheduledAt()->format(\DATE_ATOM),
            'durationMinutes' => $i->getDurationMinutes(),
            'location' => $i->getLocation(),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function record(string $type, array $payload): void
    {
        $this->em->persist(new OutboxMessage($type, $payload, $this->clock->now()));
    }

    /** @return array<string, mixed> */
    private static function ref(Application $a): array
    {
        return [
            'applicationId' => $a->getId()->toRfc4122(),
            'jobId' => $a->getJob()->getId()->toRfc4122(),
            'jobTitle' => $a->getJob()->getTitle(),
            'candidateName' => $a->getCandidate()->getFullName(),
            'candidateEmail' => $a->getCandidate()->getEmail(),
            'hiringManagerId' => $a->getJob()->getHiringManagerId(),
        ];
    }
}
