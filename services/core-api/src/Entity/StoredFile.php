<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A file kept in private storage. The storage key is random: the candidate's
 * file name is kept for display only and never used as a path.
 */
#[ORM\Embeddable]
final class StoredFile
{
    public function __construct(
        #[ORM\Column(length: 80, nullable: true)]
        public readonly ?string $storageKey = null,
        #[ORM\Column(length: 160, nullable: true)]
        public readonly ?string $originalName = null,
        #[ORM\Column(length: 80, nullable: true)]
        public readonly ?string $mimeType = null,
        #[ORM\Column(nullable: true)]
        public readonly ?int $size = null,
        /** SHA-256 of the content: integrity check and duplicate detection. */
        #[ORM\Column(length: 64, nullable: true)]
        public readonly ?string $sha256 = null,
    ) {
    }
}
