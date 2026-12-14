<?php

declare(strict_types=1);

namespace App\Domain;

enum ContractType: string
{
    case Cdi = 'CDI';
    case Cdd = 'CDD';
    case Internship = 'STAGE';
    case WorkStudy = 'ALTERNANCE';
}
