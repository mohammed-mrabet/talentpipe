<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\JobOffer;
use App\Domain\JobStatus;
use App\Security\StaffUser;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JobOffer>
 */
class JobOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JobOffer::class);
    }

    /**
     * Public job board: published offers only, newest first.
     *
     * @return array{items: list<JobOffer>, total: int}
     */
    public function searchPublished(?string $q, ?string $location, ?string $contract, int $page, int $size): array
    {
        $qb = $this->createQueryBuilder('j')
            ->where('j.status = :published')
            ->setParameter('published', JobStatus::Published);
        if (null !== $q && '' !== $q) {
            // Parameters, never string concatenation: no SQL injection; LIKE wildcards escaped.
            $qb->andWhere('LOWER(j.title) LIKE :q OR LOWER(j.department) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower($q), '%_').'%');
        }
        if (null !== $location && '' !== $location) {
            $qb->andWhere('LOWER(j.location) = :loc')->setParameter('loc', mb_strtolower($location));
        }
        if (null !== $contract && '' !== $contract) {
            $qb->andWhere('j.contractType = :contract')->setParameter('contract', $contract);
        }

        return $this->paginate($qb->orderBy('j.publishedAt', 'DESC'), $page, $size);
    }

    /**
     * Back-office list. Hiring managers only see the offers they own.
     *
     * @return array{items: list<JobOffer>, total: int}
     */
    public function searchForStaff(StaffUser $user, ?string $status, int $page, int $size): array
    {
        $qb = $this->createQueryBuilder('j');
        if ($user->isManagerOnly()) {
            $qb->andWhere('j.hiringManagerId = :me')->setParameter('me', $user->getUserIdentifier());
        }
        if (null !== $status && null !== JobStatus::tryFrom($status)) {
            $qb->andWhere('j.status = :status')->setParameter('status', JobStatus::from($status));
        }

        return $this->paginate($qb->orderBy('j.createdAt', 'DESC'), $page, $size);
    }

    /**
     * @return array{items: list<JobOffer>, total: int}
     */
    private function paginate(\Doctrine\ORM\QueryBuilder $qb, int $page, int $size): array
    {
        $total = (int) (clone $qb)->select('COUNT(j.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        /** @var list<JobOffer> $items */
        $items = $qb->setFirstResult(($page - 1) * $size)->setMaxResults($size)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total];
    }
}
