<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class FeedbackInput
{
    public function __construct(
        #[Assert\Range(min: 1, max: 5)]
        public readonly int $score = 0,
        #[Assert\NotBlank]
        #[Assert\Length(max: 5000)]
        public readonly string $feedback = '',
    ) {
    }
}
