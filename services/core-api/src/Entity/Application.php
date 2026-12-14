<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Stage;
use App\Repository\ApplicationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ApplicationRepository::class)]
#[ORM\Table(name: 'application')]
#[ORM\UniqueConstraint(name: 'uniq_application_job_candidate', columns: ['job_id', 'candidate_id'])]
#[ORM\Index(name: 'idx_application_stage', columns: ['stage'])]
class Application
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    /** Short public reference given to the candidate (no internal id leaked). */
    #[ORM\Column(length: 12, unique: true)]
    private string $reference;

    /** Marking of the "application" state machine. */
    #[ORM\Column(length: 16)]
    private string $stage = 'applied';

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $rating = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** CV / offer relevance (0-100) computed by the matching service: an aid, never a decision. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $matchScore = null;

    /** @var array<string, mixed>|null explanation: matched / missing skills, summary, model version */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $matchDetails = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $matchedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** Optimistic locking: two recruiters moving the same card cannot silently overwrite each other. */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'job_id', nullable: false, onDelete: 'CASCADE')]
        private JobOffer $job,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'candidate_id', nullable: false, onDelete: 'CASCADE')]
        private Candidate $candidate,
        #[ORM\Embedded(class: StoredFile::class, columnPrefix: 'cv_')]
        private StoredFile $cv,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $coverLetter,
        /** When the candidate accepted the privacy notice (GDPR art. 7: proof of consent). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $consentAt,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $submittedAt,
    ) {
        $this->id = Uuid::v7();
        $this->reference = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
        $this->updatedAt = $submittedAt;
    }

    public function getId(): Uuid { return $this->id; }
    public function getReference(): string { return $this->reference; }
    public function getJob(): JobOffer { return $this->job; }
    public function getCandidate(): Candidate { return $this->candidate; }
    /** Doctrine hydrates embeddables even when all columns are NULL: treat "no key" as "no CV". */
    public function getCv(): ?StoredFile
    {
        return null !== $this->cv->storageKey ? $this->cv : null;
    }
    public function getCoverLetter(): ?string { return $this->coverLetter; }
    public function getConsentAt(): \DateTimeImmutable { return $this->consentAt; }
    public function getSubmittedAt(): \DateTimeImmutable { return $this->submittedAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function getRating(): ?int { return $this->rating; }
    public function getVersion(): int { return $this->version; }

    public function getStage(): string { return $this->stage; }
    public function getStageEnum(): Stage { return Stage::from($this->stage); }

    /**
     * Called by the workflow component only (marking store).
     *
     * @param array<string, mixed> $context
     */
    public function setStage(string $stage, array $context = []): void
    {
        $this->stage = $stage;
        $now = $context['now'] ?? new \DateTimeImmutable();
        $this->updatedAt = $now;
        $this->closedAt = Stage::from($stage)->isFinal() ? $now : null;
    }

    public function rate(int $rating, \DateTimeImmutable $now): void
    {
        if ($rating < 1 || $rating > 5) {
            throw new \InvalidArgumentException('Rating must be between 1 and 5.');
        }
        $this->rating = $rating;
        $this->updatedAt = $now;
    }

    public function getMatchScore(): ?int { return $this->matchScore; }
    /** @return array<string, mixed>|null */
    public function getMatchDetails(): ?array { return $this->matchDetails; }
    public function getMatchedAt(): ?\DateTimeImmutable { return $this->matchedAt; }

    /** GDPR erasure: personal free text and the CV go away, the statistics stay. */
    public function erasePersonalData(\DateTimeImmutable $now): void
    {
        $this->coverLetter = null;
        $this->matchDetails = null;
        $this->cv = new StoredFile();
        $this->updatedAt = $now;
    }
}
