<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Create (all required) or update (PATCH: only the fields sent) a job offer. */
final class JobInput
{
    public function __construct(
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Length(min: 3, max: 140, groups: ['create', 'update'])]
        public readonly ?string $title = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Length(max: 80, groups: ['create', 'update'])]
        public readonly ?string $department = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Length(max: 80, groups: ['create', 'update'])]
        public readonly ?string $location = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Choice(choices: ['CDI', 'CDD', 'STAGE', 'ALTERNANCE'], groups: ['create', 'update'])]
        public readonly ?string $contractType = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Choice(choices: ['onsite', 'hybrid', 'remote'], groups: ['create', 'update'])]
        public readonly ?string $workMode = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Length(min: 20, max: 10000, groups: ['create', 'update'])]
        public readonly ?string $description = null,
        #[Assert\NotBlank(groups: ['create'])]
        #[Assert\Length(max: 5000, groups: ['create', 'update'])]
        public readonly ?string $requirements = null,
        #[Assert\Regex(pattern: '/^[A-Za-z0-9-]{1,64}$/', groups: ['create', 'update'])]
        public readonly ?string $hiringManagerId = null,
    ) {
    }
}
