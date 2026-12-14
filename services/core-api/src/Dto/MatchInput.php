<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class MatchInput
{
    /**
     * @param list<string> $matchedSkills
     * @param list<string> $missingSkills
     * @param list<string> $extraSkills
     */
    public function __construct(
        #[Assert\Range(min: 0, max: 100)]
        public readonly int $score = -1,
        #[Assert\Count(max: 60)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 60)])]
        public readonly array $matchedSkills = [],
        #[Assert\Count(max: 60)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 60)])]
        public readonly array $missingSkills = [],
        #[Assert\Count(max: 20)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 60)])]
        public readonly array $extraSkills = [],
        #[Assert\NotBlank]
        #[Assert\Length(max: 500)]
        public readonly string $summary = '',
        #[Assert\NotBlank]
        #[Assert\Regex(pattern: '/^[a-z0-9.\-]{1,40}$/')]
        public readonly string $modelVersion = '',
    ) {
    }
}
