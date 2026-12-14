<?php

declare(strict_types=1);

namespace App\Command;

use App\Gdpr\CandidateEraser;
use App\Repository\CandidateRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Storage limitation: in France the CNIL recommends keeping the data of
 * unsuccessful candidates for at most 2 years after the last contact.
 * Run daily (cron / Kubernetes CronJob).
 */
#[AsCommand('app:gdpr:purge', 'Anonymise candidates whose applications closed more than N months ago')]
final class GdprPurgeCommand
{
    public function __construct(
        private readonly CandidateRepository $candidates,
        private readonly CandidateEraser $eraser,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Retention period in months')] int $months = 24,
        #[Option('Only list what would be anonymised')] bool $dryRun = false,
    ): int {
        if ($months < 1) {
            $io->error('--months must be at least 1');

            return Command::INVALID;
        }
        $before = $this->clock->now()->modify(sprintf('-%d months', $months));
        $expired = $this->candidates->findExpired($before);
        foreach ($expired as $candidate) {
            if (!$dryRun) {
                $this->eraser->erase($candidate);
            }
        }
        $io->success(sprintf('%d candidate(s) %s.', \count($expired), $dryRun ? 'would be anonymised' : 'anonymised'));

        return Command::SUCCESS;
    }
}
