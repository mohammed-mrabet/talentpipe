<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MatchingApiTest extends ApiTestCase
{
    private function service(string $method, string $uri, ?array $body = null): ?array
    {
        return $this->api($method, $uri, $body, as: 'svc:matching', roles: ['SERVICE_MATCHING']);
    }

    private function applyWithCv(string $email = 'sara@example.com'): Application
    {
        $job = $this->job('Offre '.$email);
        $this->client->request('POST', '/api/public/jobs/'.$job->getId().'/applications',
            ['fullName' => 'Sara', 'email' => $email, 'consent' => '1'],
            ['cv' => new UploadedFile(self::pdf(), 'cv.pdf', 'application/pdf', null, true)]);
        $this->em->clear();

        return $this->em->getRepository(Application::class)->findOneBy([], ['submittedAt' => 'DESC']);
    }

    private const MATCH = [
        'score' => 82,
        'matchedSkills' => ['PHP', 'Symfony'],
        'missingSkills' => ['Kubernetes'],
        'extraSkills' => ['Git'],
        'summary' => '2/3 compétences trouvées',
        'modelVersion' => 'skills-tf-1.0',
    ];

    public function testTheServiceReadsOnlyWhatItNeeds(): void
    {
        $app = $this->applyWithCv();
        $job = $this->service('GET', '/api/internal/applications/'.$app->getId().'/job');
        self::assertSame(200, $this->httpStatus());
        self::assertSame(['title', 'description', 'requirements'], array_keys($job));

        $this->client->request('GET', '/api/internal/applications/'.$app->getId().'/cv', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.self::token('svc:matching', ['SERVICE_MATCHING']),
        ]);
        self::assertSame(200, $this->httpStatus());
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testRolesAreStrictlySeparated(): void
    {
        $app = $this->applyWithCv();
        // A recruiter cannot use the machine endpoints...
        $this->api('PUT', '/api/internal/applications/'.$app->getId().'/match', self::MATCH);
        self::assertSame(403, $this->httpStatus());
        // ...and the machine account cannot browse candidates.
        $this->service('GET', '/api/applications');
        self::assertSame(403, $this->httpStatus());
        $this->service('GET', '/api/applications/'.$app->getId());
        self::assertSame(403, $this->httpStatus());
    }

    public function testAScoreIsStoredWithItsExplanationWithoutMovingTheCandidate(): void
    {
        $app = $this->applyWithCv();
        $before = $this->api('GET', '/api/applications/'.$app->getId());

        $this->service('PUT', '/api/internal/applications/'.$app->getId().'/match', self::MATCH);
        self::assertSame(204, $this->httpStatus());

        $after = $this->api('GET', '/api/applications/'.$app->getId());
        self::assertSame(82, $after['match']['score']);
        self::assertSame(['Kubernetes'], $after['match']['missingSkills']);
        self::assertSame('skills-tf-1.0', $after['match']['modelVersion']);
        // An annotation is not a decision: stage and version are untouched.
        self::assertSame($before['stage'], $after['stage']);
        self::assertSame($before['version'], $after['version']);
    }

    public function testInvalidScoresAreRejected(): void
    {
        $app = $this->applyWithCv();
        $this->service('PUT', '/api/internal/applications/'.$app->getId().'/match', ['score' => 140] + self::MATCH);
        self::assertSame(422, $this->httpStatus());
        $this->service('PUT', '/api/internal/applications/'.$app->getId().'/match', ['modelVersion' => '<script>'] + self::MATCH);
        self::assertSame(422, $this->httpStatus());
    }

    public function testApplicationsCanBeSortedByRelevance(): void
    {
        $job = $this->job();
        $low = $this->application($job, 'low@example.com');
        $high = $this->application($job, 'high@example.com');
        $this->application($job, 'unscored@example.com');
        $this->service('PUT', '/api/internal/applications/'.$low->getId().'/match', ['score' => 35] + self::MATCH);
        $this->service('PUT', '/api/internal/applications/'.$high->getId().'/match', ['score' => 91] + self::MATCH);

        $items = $this->api('GET', '/api/applications?sort=match')['items'];
        self::assertSame([91, 35, null], array_map(fn ($i) => $i['match']['score'] ?? null, $items));
    }

    public function testErasedCandidatesAreInvisibleToTheServiceAndLoseTheirAnalysis(): void
    {
        $app = $this->applyWithCv();
        $this->service('PUT', '/api/internal/applications/'.$app->getId().'/match', self::MATCH);
        $this->api('DELETE', '/api/candidates/'.$app->getCandidate()->getId(), as: 'admin');

        $this->service('GET', '/api/internal/applications/'.$app->getId().'/job');
        self::assertSame(404, $this->httpStatus());
        $this->em->clear();
        self::assertNull($this->em->find(Application::class, $app->getId())->getMatchDetails());
    }
}
