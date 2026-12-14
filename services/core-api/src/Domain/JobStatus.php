<?php

declare(strict_types=1);

namespace App\Domain;

enum JobStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Closed = 'closed';
}
