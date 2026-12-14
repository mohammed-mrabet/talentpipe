<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CandidateRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Personal data lives here and only here, so a GDPR erasure request is a single
 * anonymisation of this row (plus deleting CV files), without breaking the
 * statistics kept on applications.
 */
#[ORM\Entity(repositoryClass: CandidateRepository::class)]
#[ORM\Table(name: 'candidate')]
class Candidate
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    public function __construct(
        #[ORM\Column(length: 120)]
        private string $fullName,
        #[ORM\Column(length: 254, unique: true)]
        private string $email,
        #[ORM\Column(length: 30, nullable: true)]
        private ?string $phone,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->id = Uuid::v7();
        $this->email = self::normalizeEmail($email);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function updateContact(string $fullName, ?string $phone): void
    {
        $this->fullName = $fullName;
        $this->phone = $phone;
    }

    public function anonymize(\DateTimeImmutable $now): void
    {
        $this->fullName = 'Candidat anonymisé';
        $this->email = sprintf('anonymized+%s@invalid.local', $this->id->toRfc4122());
        $this->phone = null;
        $this->anonymizedAt = $now;
    }

    public function getId(): Uuid { return $this->id; }
    public function getFullName(): string { return $this->fullName; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): ?string { return $this->phone; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnonymizedAt(): ?\DateTimeImmutable { return $this->anonymizedAt; }
    public function isAnonymized(): bool { return null !== $this->anonymizedAt; }
}
