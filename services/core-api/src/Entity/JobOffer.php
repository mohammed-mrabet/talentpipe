<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\ContractType;
use App\Domain\JobStatus;
use App\Domain\WorkMode;
use App\Repository\JobOfferRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: JobOfferRepository::class)]
#[ORM\Table(name: 'job_offer')]
#[ORM\Index(name: 'idx_job_status_published', columns: ['status', 'published_at'])]
#[ORM\Index(name: 'idx_job_manager', columns: ['hiring_manager_id'])]
class JobOffer
{
    public const EDITABLE = ['title', 'department', 'location', 'contractType', 'workMode', 'description', 'requirements', 'hiringManagerId'];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 160, unique: true)]
    private string $slug;

    #[ORM\Column(length: 16, enumType: JobStatus::class)]
    private JobStatus $status = JobStatus::Draft;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\Column(length: 140)]
        private string $title,
        #[ORM\Column(length: 80)]
        private string $department,
        #[ORM\Column(length: 80)]
        private string $location,
        #[ORM\Column(length: 16, enumType: ContractType::class)]
        private ContractType $contractType,
        #[ORM\Column(length: 16, enumType: WorkMode::class)]
        private WorkMode $workMode,
        #[ORM\Column(type: Types::TEXT)]
        private string $description,
        #[ORM\Column(type: Types::TEXT)]
        private string $requirements,
        /** Gateway user id of the manager who owns the hiring decision. */
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $hiringManagerId,
        #[ORM\Column(length: 64)]
        private string $createdBy,
        \DateTimeImmutable $now,
    ) {
        $this->id = Uuid::v7();
        $this->slug = self::slugify($title).'-'.substr($this->id->toRfc4122(), -8);
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public static function slugify(string $text): string
    {
        $ascii = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        $slug = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $ascii), '-'));

        return '' === $slug ? 'offre' : substr($slug, 0, 120);
    }

        /**
     * Applies a partial update. Keys are checked at runtime against EDITABLE,
     * so a field like "status" or "id" can never be changed through this method.
     *
     * @param array<string, mixed> $changes
     */
    public function update(array $changes, \DateTimeImmutable $now): void
    {
        foreach ($changes as $field => $value) {
            if (!\in_array($field, self::EDITABLE, true)) {
                throw new \InvalidArgumentException(sprintf('Field "%s" is not editable.', $field));
            }
            $this->{$field} = $value;
        }
        $this->updatedAt = $now;
    }

    public function publish(\DateTimeImmutable $now): void
    {
        if (JobStatus::Closed === $this->status) {
            throw new \DomainException('A closed offer cannot be published again.');
        }
        $this->status = JobStatus::Published;
        $this->publishedAt ??= $now;
        $this->updatedAt = $now;
    }

    public function close(\DateTimeImmutable $now): void
    {
        $this->status = JobStatus::Closed;
        $this->updatedAt = $now;
    }

    public function isOpenForApplications(): bool
    {
        return JobStatus::Published === $this->status;
    }

    public function getId(): Uuid { return $this->id; }
    public function getSlug(): string { return $this->slug; }
    public function getTitle(): string { return $this->title; }
    public function getDepartment(): string { return $this->department; }
    public function getLocation(): string { return $this->location; }
    public function getContractType(): ContractType { return $this->contractType; }
    public function getWorkMode(): WorkMode { return $this->workMode; }
    public function getDescription(): string { return $this->description; }
    public function getRequirements(): string { return $this->requirements; }
    public function getHiringManagerId(): ?string { return $this->hiringManagerId; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getStatus(): JobStatus { return $this->status; }
    public function getPublishedAt(): ?\DateTimeImmutable { return $this->publishedAt; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
