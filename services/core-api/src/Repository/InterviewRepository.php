<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Interview;
use App\Security\StaffUser;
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

    /**
     * Interviews starting in [from, to). Recruiters and admins see all of them;
     * a hiring manager sees those of their offers and those they conduct.
     *
     * @return list<Interview>
     */
    public function between(StaffUser $user, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $qb = $this->createQueryBuilder('i')
            ->join('i.application', 'a')->addSelect('a')
            ->join('a.job', 'j')->addSelect('j')
            ->join('a.candidate', 'c')->addSelect('c')
            ->where('i.scheduledAt >= :from')->andWhere('i.scheduledAt < :to')
            ->setParameter('from', $from)->setParameter('to', $to)
            ->orderBy('i.scheduledAt', 'ASC');
        if (!$user->isRecruiterOrAdmin()) {
            $qb->andWhere('j.hiringManagerId = :me OR i.interviewerId = :me')->setParameter('me', $user->getUserIdentifier());
        }
        /** @var list<Interview> $r */
        $r = $qb->getQuery()->getResult();

        return $r;
    }
}
