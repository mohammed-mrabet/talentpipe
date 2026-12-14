<?php

declare(strict_types=1);

namespace App\Domain;

enum WorkMode: string
{
    case OnSite = 'onsite';
    case Hybrid = 'hybrid';
    case Remote = 'remote';
}
