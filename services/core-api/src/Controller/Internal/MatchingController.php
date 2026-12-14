<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Dto\MatchInput;
use App\Entity\Application;
use App\Http\ApiException;
use App\Repository\ApplicationRepository;
use App\Storage\CvStorage;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Endpoints for the matching service (machine account, internal network only).
 * It receives the minimum it needs: the offer text and the CV file. No name,
 * e-mail or phone number: the score must not depend on who the candidate is.
 */
#[Route('/api/internal/applications/{id}')]
final class MatchingController
{
    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly CvStorage $storage,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/job', methods: ['GET'])]
    public function job(string $id): JsonResponse
    {
        $job = $this->load($id)->getJob();

        return new JsonResponse([
            'title' => $job->getTitle(),
            'description' => $job->getDescription(),
            'requirements' => $job->getRequirements(),
        ]);
    }

    #[Route('/cv', methods: ['GET'])]
    public function cv(string $id): BinaryFileResponse
    {
        $cv = $this->load($id)->getCv();
        if (null === $cv || null === $cv->storageKey || !$this->storage->exists($cv->storageKey)) {
            throw new ApiException(404, 'No CV for this application.');
        }
        $response = new BinaryFileResponse($this->storage->path($cv->storageKey));
        $response->headers->set('Content-Type', 'application/pdf');

        return $response;
    }

    #[Route('/match', methods: ['PUT'])]
    public function record(string $id, #[MapRequestPayload] MatchInput $in): Response
    {
        $application = $this->load($id);
        $this->applications->saveMatch($application, $in->score, [
            'matchedSkills' => $in->matchedSkills,
            'missingSkills' => $in->missingSkills,
            'extraSkills' => $in->extraSkills,
            'summary' => $in->summary,
            'modelVersion' => $in->modelVersion,
        ], $this->clock->now());

        return new Response(null, 204);
    }

    private function load(string $id): Application
    {
        $application = Uuid::isValid($id) ? $this->applications->find($id) : null;
        if (null === $application || $application->getCandidate()->isAnonymized()) {
            throw new ApiException(404, 'Application not found.');
        }

        return $application;
    }
}
