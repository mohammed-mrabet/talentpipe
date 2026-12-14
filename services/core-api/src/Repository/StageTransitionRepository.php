<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StageTransition;
use App\Entity\Application;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StageTransition>
 */
class StageTransitionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StageTransition::class);
    }

    /** @return list<StageTransition> */
    public function history(Application $application): array
    {
        return $this->findBy(['application' => $application], ['occurredAt' => 'ASC']);
    }
}
