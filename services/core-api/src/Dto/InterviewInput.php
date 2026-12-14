<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class InterviewInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\DateTime(format: \DateTimeInterface::ATOM)]
        public readonly string $scheduledAt = '',
        #[Assert\Range(min: 15, max: 480)]
        public readonly int $durationMinutes = 60,
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public readonly string $location = '',
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: '/^[A-Za-z0-9-]{1,64}$/')]
        public readonly string $interviewerId = '',
    ) {
    }
}
