<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Domain\Stage;
use App\Entity\Application;
use App\Http\ApiException;
use App\Http\CsvWriter;
use App\Repository\ApplicationRepository;
use App\Security\StaffUser;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Spreadsheet export of applications, for recruiters and administrators. */
final class ExportController
{
    private const STAGE_LABEL = [
        'applied' => 'Nouvelle', 'screening' => 'Présélection', 'interview' => 'Entretien',
        'offer' => 'Offre', 'hired' => 'Embauché', 'rejected' => 'Refusé',
    ];
    private const MAX_ROWS = 5000;

    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/exports/applications.csv', methods: ['GET'])]
    public function __invoke(Request $request, #[CurrentUser] StaffUser $user): Response
    {
        if (!$user->isRecruiterOrAdmin()) {
            throw new ApiException(403, 'Only recruiters and administrators can export applications.');
        }
        $jobId = $request->query->get('jobId');
        $stage = $request->query->get('stage');
        $result = $this->applications->searchForStaff(
            $user,
            \is_string($jobId) ? $jobId : null,
            \is_string($stage) && null !== Stage::tryFrom($stage) ? $stage : null,
            1,
            self::MAX_ROWS,
        );

        $csv = CsvWriter::document(
            ['Référence', 'Candidat', 'E-mail', 'Offre', 'Étape', 'Reçue le', 'Note', 'Pertinence (%)'],
            array_map(static fn (Application $a) => [
                $a->getReference(),
                $a->getCandidate()->getFullName(),
                $a->getCandidate()->getEmail(),
                $a->getJob()->getTitle(),
                self::STAGE_LABEL[$a->getStage()],
                $a->getSubmittedAt()->format('d/m/Y'),
                $a->getRating(),
                $a->getMatchScore(),
            ], $result['items']),
        );
        // Personal data leaving the system: keep a trace of who exported what.
        $this->logger->notice('Applications exported', ['by' => $user->getUserIdentifier(), 'rows' => \count($result['items'])]);

        $response = new Response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            sprintf('candidatures-%s.csv', date('Y-m-d')),
        ));

        return $response;
    }
}
