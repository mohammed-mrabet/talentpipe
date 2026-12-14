<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class JobManagementTest extends ApiTestCase
{
    private const VALID = [
        'title' => 'Développeur NestJS',
        'department' => 'Engineering',
        'location' => 'Toulouse',
        'contractType' => 'STAGE',
        'workMode' => 'hybrid',
        'description' => 'Concevoir des microservices NestJS sécurisés et testés.',
        'requirements' => 'TypeScript, Node.js',
        'hiringManagerId' => 'manager-1',
    ];

    public function testARecruiterCreatesPublishesAndClosesAnOffer(): void
    {
        $job = $this->api('POST', '/api/jobs', self::VALID);
        self::assertSame(201, $this->httpStatus());
        self::assertSame('draft', $job['status']);
        self::assertSame('recruiter', $job['createdBy']);
        self::assertStringStartsWith('developpeur-nestjs-', $job['slug']);

        $this->api('POST', "/api/jobs/{$job['id']}/publish");
        self::assertSame('published', $this->api('GET', "/api/jobs/{$job['id']}")['status']);

        $this->api('POST', "/api/jobs/{$job['id']}/close");
        $this->api('POST', "/api/jobs/{$job['id']}/publish");
        self::assertSame(409, $this->httpStatus());
    }

    public function testInvalidOffersAreRejectedWithFieldErrors(): void
    {
        $body = $this->api('POST', '/api/jobs', ['contractType' => 'FREELANCE'] + self::VALID);
        self::assertSame(422, $this->httpStatus());
        self::assertArrayHasKey('contractType', $body['errors']);

        $this->api('POST', '/api/jobs', array_diff_key(self::VALID, ['title' => 1]));
        self::assertSame(422, $this->httpStatus());
    }

    public function testPatchOnlyChangesTheFieldsSent(): void
    {
        $job = $this->api('POST', '/api/jobs', self::VALID);
        $updated = $this->api('PATCH', "/api/jobs/{$job['id']}", ['location' => 'Remote first']);
        self::assertSame('Remote first', $updated['location']);
        self::assertSame('Développeur NestJS', $updated['title']);

        $this->api('PATCH', "/api/jobs/{$job['id']}", ['location' => str_repeat('x', 81)]);
        self::assertSame(422, $this->httpStatus());
    }

    public function testAHiringManagerCannotCreateOrEditOffers(): void
    {
        $this->api('POST', '/api/jobs', self::VALID, as: 'manager-1');
        self::assertSame(403, $this->httpStatus());

        $job = $this->job(manager: 'manager-1');
        $this->api('PATCH', '/api/jobs/'.$job->getId(), ['title' => 'Hack'], as: 'manager-1');
        self::assertSame(403, $this->httpStatus());
    }

    public function testAHiringManagerOnlySeesTheirOwnOffers(): void
    {
        $mine = $this->job('Mon offre', manager: 'manager-1');
        $theirs = $this->job('Autre équipe', manager: 'manager-2');

        $list = $this->api('GET', '/api/jobs', as: 'manager-1');
        self::assertSame(['Mon offre'], array_column($list['items'], 'title'));

        $this->api('GET', '/api/jobs/'.$mine->getId(), as: 'manager-1');
        self::assertSame(200, $this->httpStatus());
        // Not 403: the existence of other teams' offers is not revealed.
        $this->api('GET', '/api/jobs/'.$theirs->getId(), as: 'manager-1');
        self::assertSame(404, $this->httpStatus());
    }

    public function testUnknownOrMalformedIdsGive404(): void
    {
        $this->api('GET', '/api/jobs/not-a-uuid');
        self::assertSame(404, $this->httpStatus());
        $this->api('GET', '/api/jobs/0192f1a0-0000-7000-8000-000000000000');
        self::assertSame(404, $this->httpStatus());
    }

    public function testMalformedJsonIsAClientError(): void
    {
        $this->client->request('POST', '/api/jobs', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.self::token('recruiter', ['RECRUITER']),
        ], '{"title": ');
        self::assertSame(400, $this->httpStatus());
        self::assertSame('application/problem+json', $this->client->getResponse()->headers->get('Content-Type'));
    }
}
