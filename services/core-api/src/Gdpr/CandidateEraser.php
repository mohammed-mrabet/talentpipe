<?php

declare(strict_types=1);

namespace App\Gdpr;

use App\Entity\Candidate;
use App\Repository\ApplicationRepository;
use App\Storage\CvStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * GDPR art. 17 (right to erasure) and storage limitation (art. 5-1-e).
 * Personal data is removed; anonymous statistics (stages, dates) are kept.
 */
class CandidateEraser
{
    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly CvStorage $storage,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function erase(Candidate $candidate): int
    {
        $now = $this->clock->now();
        $files = [];
        foreach ($this->applications->findByCandidate($candidate) as $application) {
            if (null !== $key = $application->getCv()?->storageKey) {
                $files[] = $key;
            }
            $application->erasePersonalData($now);
        }
        $candidate->anonymize($now);
        $this->em->flush();
        // Files are deleted only once the database no longer points to them.
        foreach ($files as $key) {
            $this->storage->delete($key);
        }

        return \count($files);
    }

    /**
     * GDPR art. 15 / 20: everything we hold about a candidate, machine-readable.
     *
     * @return array<string, mixed>
     */
    public function export(Candidate $candidate): array
    {
        return [
            'candidate' => [
                'fullName' => $candidate->getFullName(),
                'email' => $candidate->getEmail(),
                'phone' => $candidate->getPhone(),
                'createdAt' => $candidate->getCreatedAt()->format(\DATE_ATOM),
            ],
            'applications' => array_map(static fn ($a) => [
                'reference' => $a->getReference(),
                'job' => $a->getJob()->getTitle(),
                'stage' => $a->getStage(),
                'submittedAt' => $a->getSubmittedAt()->format(\DATE_ATOM),
                'consentAt' => $a->getConsentAt()->format(\DATE_ATOM),
                'coverLetter' => $a->getCoverLetter(),
                'cvFileName' => $a->getCv()?->originalName,
            ], $this->applications->findByCandidate($candidate)),
        ];
    }
}
