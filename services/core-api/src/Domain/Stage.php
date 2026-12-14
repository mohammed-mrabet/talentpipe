<?php

declare(strict_types=1);

namespace App\Domain;

/** Places of the "application" state machine (config/packages/workflow.yaml). */
enum Stage: string
{
    case Applied = 'applied';
    case Screening = 'screening';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';

    public function isFinal(): bool
    {
        return $this === self::Hired || $this === self::Rejected;
    }
}
