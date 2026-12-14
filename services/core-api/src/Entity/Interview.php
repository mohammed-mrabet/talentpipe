<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InterviewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: InterviewRepository::class)]
#[ORM\Table(name: 'interview')]
#[ORM\Index(name: 'idx_interview_interviewer_time', columns: ['interviewer_id', 'scheduled_at'])]
class Interview
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $score = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $feedback = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'application_id', nullable: false, onDelete: 'CASCADE')]
        private Application $application,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $scheduledAt,
        #[ORM\Column(type: Types::SMALLINT)]
        private int $durationMinutes,
        #[ORM\Column(length: 200)]
        private string $location,
        #[ORM\Column(length: 64)]
        private string $interviewerId,
        #[ORM\Column(length: 64)]
        private string $createdBy,
    ) {
        $this->id = Uuid::v7();
    }

    public function endsAt(): \DateTimeImmutable
    {
        return $this->scheduledAt->modify(sprintf('+%d minutes', $this->durationMinutes));
    }

    public function recordFeedback(int $score, string $feedback): void
    {
        if ($score < 1 || $score > 5) {
            throw new \InvalidArgumentException('Score must be between 1 and 5.');
        }
        $this->score = $score;
        $this->feedback = $feedback;
    }

    public function getId(): Uuid { return $this->id; }
    public function getApplication(): Application { return $this->application; }
    public function getScheduledAt(): \DateTimeImmutable { return $this->scheduledAt; }
    public function getDurationMinutes(): int { return $this->durationMinutes; }
    public function getLocation(): string { return $this->location; }
    public function getInterviewerId(): string { return $this->interviewerId; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getScore(): ?int { return $this->score; }
    public function getFeedback(): ?string { return $this->feedback; }
}
