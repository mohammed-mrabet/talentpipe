<?php

declare(strict_types=1);

namespace App\Controller\Staff;

use App\Gdpr\CandidateEraser;
use App\Http\ApiException;
use App\Repository\CandidateRepository;
use App\Security\StaffUser;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/** GDPR requests from candidates, handled by an administrator (DPO workflow). */
#[Route('/api/candidates/{id}')]
#[IsGranted('ROLE_ADMIN')]
final class CandidateController
{
    public function __construct(
        private readonly CandidateRepository $candidates,
        private readonly CandidateEraser $eraser,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/export', methods: ['GET'])]
    public function export(string $id): JsonResponse
    {
        return new JsonResponse($this->eraser->export($this->load($id)));
    }

    #[Route('', methods: ['DELETE'])]
    public function erase(string $id, #[CurrentUser] StaffUser $user): Response
    {
        $candidate = $this->load($id);
        $files = $this->eraser->erase($candidate);
        // The log keeps who erased which record, never the erased data itself.
        $this->logger->notice('GDPR erasure', ['candidate' => $id, 'by' => $user->getUserIdentifier(), 'files' => $files]);

        return new Response(null, 204);
    }

    private function load(string $id): \App\Entity\Candidate
    {
        $c = Uuid::isValid($id) ? $this->candidates->find($id) : null;
        if (null === $c || $c->isAnonymized()) {
            throw new ApiException(404, 'Candidate not found.');
        }

        return $c;
    }
}
