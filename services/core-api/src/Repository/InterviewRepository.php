<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Interview;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Interview>
 */
class InterviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Interview::class);
    }

    /**
     * Does this interviewer already have an interview overlapping [start, end)?
     * Interviews last at most 8 hours, which bounds the search window.
     */
    public function hasOverlap(string $interviewerId, \DateTimeImmutable $start, \DateTimeImmutable $end): bool
    {
        /** @var list<Interview> $candidates */
        $candidates = $this->createQueryBuilder('i')
            ->where('i.interviewerId = :who')
            ->andWhere('i.scheduledAt < :end')
            ->andWhere('i.scheduledAt > :windowStart')
            ->setParameter('who', $interviewerId)
            ->setParameter('end', $end)
            ->setParameter('windowStart', $start->modify('-8 hours'))
            ->getQuery()->getResult();

        foreach ($candidates as $existing) {
            if ($existing->getScheduledAt() < $end && $existing->endsAt() > $start) {
                return true;
            }
        }

        return false;
    }
}
