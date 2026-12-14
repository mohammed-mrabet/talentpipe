<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\StageTransitionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** Append-only audit trail: who moved which application, when and why. */
#[ORM\Entity(repositoryClass: StageTransitionRepository::class, readOnly: true)]
#[ORM\Table(name: 'stage_transition')]
#[ORM\Index(name: 'idx_transition_application', columns: ['application_id', 'occurred_at'])]
class StageTransition
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'application_id', nullable: false, onDelete: 'CASCADE')]
        private Application $application,
        #[ORM\Column(length: 16)]
        private string $fromStage,
        #[ORM\Column(length: 16)]
        private string $toStage,
        #[ORM\Column(length: 32)]
        private string $transition,
        #[ORM\Column(length: 64)]
        private string $actorId,
        #[ORM\Column(length: 500, nullable: true)]
        private ?string $reason,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $occurredAt,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid { return $this->id; }
    public function getApplication(): Application { return $this->application; }
    public function getFromStage(): string { return $this->fromStage; }
    public function getToStage(): string { return $this->toStage; }
    public function getTransition(): string { return $this->transition; }
    public function getActorId(): string { return $this->actorId; }
    public function getReason(): ?string { return $this->reason; }
    public function getOccurredAt(): \DateTimeImmutable { return $this->occurredAt; }
}
