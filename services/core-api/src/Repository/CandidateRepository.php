<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Candidate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Candidate>
 */
class CandidateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Candidate::class);
    }

    public function findOneByEmail(string $email): ?Candidate
    {
        return $this->findOneBy(['email' => Candidate::normalizeEmail($email)]);
    }

    /**
     * Candidates whose every application was closed before $before (retention period over).
     *
     * @return list<Candidate>
     */
    public function findExpired(\DateTimeImmutable $before, int $limit = 500): array
    {
        /** @var list<Candidate> $result */
        $result = $this->createQueryBuilder('c')
            ->where('c.anonymizedAt IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Application a1 WHERE a1.candidate = c AND (a1.closedAt IS NULL OR a1.closedAt >= :before))')
            ->andWhere('EXISTS (SELECT 1 FROM App\Entity\Application a2 WHERE a2.candidate = c)')
            ->setParameter('before', $before)
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return $result;
    }
}
