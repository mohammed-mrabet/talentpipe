<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Application;
use App\Security\StaffUser;
use App\Entity\Candidate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Application>
 */
class ApplicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Application::class);
    }

    /**
     * @return array{items: list<Application>, total: int}
     */
    public function searchForStaff(StaffUser $user, ?string $jobId, ?string $stage, int $page, int $size): array
    {
        $qb = $this->createQueryBuilder('a')
            ->join('a.job', 'j')->addSelect('j')
            ->join('a.candidate', 'c')->addSelect('c');
        $this->restrictTo($qb, $user);
        if (null !== $jobId && \Symfony\Component\Uid\Uuid::isValid($jobId)) {
            $qb->andWhere('j.id = :job')->setParameter('job', $jobId, 'uuid');
        }
        if (null !== $stage && null !== \App\Domain\Stage::tryFrom($stage)) {
            $qb->andWhere('a.stage = :stage')->setParameter('stage', $stage);
        }
        $total = (int) (clone $qb)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Application> $items */
        $items = $qb->orderBy('a.submittedAt', 'DESC')
            ->setFirstResult(($page - 1) * $size)->setMaxResults($size)
            ->getQuery()->getResult();

        return ['items' => $items, 'total' => $total];
    }

    /** @return array<string, int> stage => count */
    public function countByStage(StaffUser $user): array
    {
        $qb = $this->createQueryBuilder('a')->join('a.job', 'j')
            ->select('a.stage AS stage, COUNT(a.id) AS n')->groupBy('a.stage');
        $this->restrictTo($qb, $user);
        $counts = array_fill_keys(array_map(fn (\App\Domain\Stage $s) => $s->value, \App\Domain\Stage::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $counts[$row['stage']] = (int) $row['n'];
        }

        return $counts;
    }

    /** @return list<array{jobId: string, title: string, applications: int}> */
    public function countByJob(StaffUser $user, int $limit = 10): array
    {
        $qb = $this->createQueryBuilder('a')->join('a.job', 'j')
            ->select('j.id AS jobId, j.title AS title, COUNT(a.id) AS applications')
            ->groupBy('j.id, j.title')->orderBy('applications', 'DESC')->setMaxResults($limit);
        $this->restrictTo($qb, $user);

        return array_values(array_map(static fn (array $r) => [
            'jobId' => (string) $r['jobId'],
            'title' => (string) $r['title'],
            'applications' => (int) $r['applications'],
        ], $qb->getQuery()->getArrayResult()));
    }

    /** @return list<Application> */
    public function hiredSince(StaffUser $user, \DateTimeImmutable $since): array
    {
        $qb = $this->createQueryBuilder('a')->join('a.job', 'j')
            ->where('a.stage = :hired')->andWhere('a.closedAt >= :since')
            ->setParameter('hired', 'hired')->setParameter('since', $since);
        $this->restrictTo($qb, $user);
        /** @var list<Application> $r */
        $r = $qb->getQuery()->getResult();

        return $r;
    }

    /** @return list<Application> */
    public function findByCandidate(Candidate $candidate): array
    {
        return $this->findBy(['candidate' => $candidate]);
    }

    private function restrictTo(\Doctrine\ORM\QueryBuilder $qb, StaffUser $user): void
    {
        if ($user->isManagerOnly()) {
            $qb->andWhere('j.hiringManagerId = :me')->setParameter('me', $user->getUserIdentifier());
        }
    }
}
