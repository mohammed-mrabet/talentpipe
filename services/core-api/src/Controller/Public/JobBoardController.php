<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Http\ApiException;
use App\Http\Pagination;
use App\Http\Presenter;
use App\Repository\JobOfferRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/public/jobs')]
final class JobBoardController
{
    public function __construct(private readonly JobOfferRepository $jobs)
    {
    }

    #[Route('', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        [$page, $size] = Pagination::fromRequest($request, 12);
        $q = mb_substr(trim((string) $request->query->get('q', '')), 0, 100);
        $result = $this->jobs->searchPublished(
            $q,
            $request->query->get('location') ? (string) $request->query->get('location') : null,
            $request->query->get('contract') ? (string) $request->query->get('contract') : null,
            $page,
            $size,
        );
        $response = Pagination::response(
            array_map(static fn ($j) => Presenter::publicJob($j), $result['items']),
            $result['total'],
            $page,
            $size,
        );
        // Public and identical for everyone: cacheable by the CDN / Next.js for a minute.
        $response->setPublic()->setMaxAge(60);

        return $response;
    }

    #[Route('/{slug}', methods: ['GET'], requirements: ['slug' => '[a-z0-9-]{1,160}'])]
    public function show(string $slug): JsonResponse
    {
        $job = $this->jobs->findOneBy(['slug' => $slug]);
        if (null === $job || !$job->isOpenForApplications()) {
            throw new ApiException(404, 'This offer does not exist or is no longer open.');
        }
        $response = new JsonResponse(Presenter::publicJob($job, true));
        $response->setPublic()->setMaxAge(60);

        return $response;
    }
}
