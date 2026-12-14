<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Candidate;
use App\Http\ApiException;
use App\Repository\ApplicationRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * "Where is my application?" for candidates: reference + e-mail, both required.
 *
 * - Wrong reference and wrong e-mail give the same 404 (no enumeration).
 * - Rate-limited per IP: references cannot be brute-forced.
 * - Candidate-facing wording only: internal stages and reasons stay internal.
 */
final class ApplicationStatusController
{
    /** What the candidate sees for each internal stage. */
    private const PUBLIC_STATUS = [
        'applied' => ['received', 'Candidature reçue'],
        'screening' => ['in_review', 'En cours d’étude'],
        'interview' => ['interview', 'Entretien'],
        'offer' => ['in_review', 'En cours d’étude'],
        'hired' => ['closed', 'Processus terminé'],
        'rejected' => ['closed', 'Processus terminé'],
    ];

    public function __construct(
        private readonly ApplicationRepository $applications,
        #[Autowire(service: 'limiter.status_lookup_per_ip')]
        private readonly RateLimiterFactory $limiter,
    ) {
    }

    #[Route('/api/public/applications/status', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $limit = $this->limiter->create((string) $request->getClientIp())->consume();
        if (!$limit->isAccepted()) {
            throw new ApiException(429, 'Too many requests, please try again later.', [], [
                'Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()),
            ]);
        }
        try {
            $body = $request->toArray();
        } catch (\Throwable) {
            throw new ApiException(400, 'Invalid JSON body.');
        }
        $reference = strtoupper(trim((string) ($body['reference'] ?? '')));
        $email = Candidate::normalizeEmail((string) ($body['email'] ?? ''));
        if (!preg_match('/^[A-F0-9]{10}$/', $reference) || '' === $email) {
            throw new ApiException(404, 'No application matches this reference and e-mail.');
        }

        $application = $this->applications->findOneBy(['reference' => $reference]);
        $candidate = $application?->getCandidate();
        if (null === $application || null === $candidate || $candidate->isAnonymized()
            || !hash_equals($candidate->getEmail(), $email)) {
            throw new ApiException(404, 'No application matches this reference and e-mail.');
        }

        [$status, $label] = self::PUBLIC_STATUS[$application->getStage()];

        return new JsonResponse([
            'reference' => $application->getReference(),
            'jobTitle' => $application->getJob()->getTitle(),
            'submittedAt' => $application->getSubmittedAt()->format(\DATE_ATOM),
            'status' => $status,
            'label' => $label,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
