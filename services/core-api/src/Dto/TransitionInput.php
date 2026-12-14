<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class TransitionInput
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Choice(choices: ['screen', 'invite', 'make_offer', 'hire', 'reject'])]
        public readonly string $transition = '',
        /** Version the user saw: refused with 409 if someone moved the card meanwhile. */
        #[Assert\NotNull]
        #[Assert\Positive]
        public readonly ?int $expectedVersion = null,
        #[Assert\Length(max: 500)]
        public readonly ?string $reason = null,
    ) {
    }
}
