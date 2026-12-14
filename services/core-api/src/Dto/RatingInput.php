<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class RatingInput
{
    public function __construct(
        #[Assert\Range(min: 1, max: 5)]
        public readonly int $rating = 0,
    ) {
    }
}
