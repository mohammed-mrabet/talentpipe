<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;

final class RecruitmentWorkflowTest extends ApiTestCase
{
    private function move(Application|string $app, string $transition, string $as = 'recruiter', ?string $reason = null, ?int $version = null): ?array
    {
        $id = $app instanceof Application ? (string) $app->getId() : $app;
        $version ??= $this->api('GET', "/api/applications/$id", as: 'admin')['version'];

        return $this->api('POST', "/api/applications/$id/transitions", ['transition' => $transition, 'expectedVersion' => $version, 'reason' => $reason], as: $as);
    }

    public function testTheFullHiringPathWithTheRightPeopleAtEachStep(): void
    {
        $app = $this->application($this->job(manager: 'manager-1'));

        self::assertSame('screening', $this->move($app, 'screen')['stage']);
        self::assertSame('interview', $this->move($app, 'invite')['stage']);
        // The offer and the hire are the hiring manager's decision, not the recruiter's.
        $this->move($app, 'make_offer');
        self::assertSame(403, $this->httpStatus());
        self::assertSame('offer', $this->move($app, 'make_offer', 'manager-1')['stage']);
        self::assertSame('hired', $this->move($app, 'hire', 'manager-1')['stage']);

        $history = $this->api('GET', '/api/applications/'.$app->getId().'/history');
        self::assertSame(['screen', 'invite', 'make_offer', 'hire'], array_column($history, 'transition'));
        self::assertSame(['recruiter', 'recruiter', 'manager-1', 'manager-1'], array_column($history, 'actorId'));

        $events = array_map(fn ($m) => $m->getType().':'.($m->getPayload()['to'] ?? ''), $this->outbox());
        self::assertSame([
            'application.stage_changed:screening',
            'application.stage_changed:interview',
            'application.stage_changed:offer',
            'application.stage_changed:hired',
        ], $events);
    }

    public function testImpossibleTransitionsAreRefused(): void
    {
        $app = $this->application($this->job());
        $this->move($app, 'hire', 'admin');
        self::assertSame(409, $this->httpStatus());
        $this->move($app, 'teleport');
        self::assertSame(422, $this->httpStatus());
    }

    public function testAStaleVersionIsRefused(): void
    {
        $app = $this->application($this->job());
        $v = $this->api('GET', '/api/applications/'.$app->getId())['version'];
        $this->move($app, 'screen', version: $v);
        // A second recruiter still has the old version on screen.
        $this->move($app, 'reject', reason: 'Profil', version: $v);
        self::assertSame(409, $this->httpStatus());
    }

    public function testRejectingRequiresAReasonAndRecordsIt(): void
    {
        $app = $this->application($this->job());
        $this->move($app, 'reject');
        self::assertSame(422, $this->httpStatus());

        $this->move($app, 'reject', reason: 'Expérience insuffisante');
        $history = $this->api('GET', '/api/applications/'.$app->getId().'/history');
        self::assertSame('applied', $history[0]['from']);
        self::assertSame('Expérience insuffisante', $history[0]['reason']);
        self::assertSame('rejected', $this->outbox()[0]->getPayload()['to']);
    }

    public function testTheOwningManagerCanRejectButNotScreen(): void
    {
        $app = $this->application($this->job(manager: 'manager-1'));
        $this->move($app, 'screen', 'manager-1');
        self::assertSame(403, $this->httpStatus());
        self::assertSame('rejected', $this->move($app, 'reject', 'manager-1', 'Pas le bon profil')['stage']);
    }

    public function testAllowedTransitionsDependOnTheUser(): void
    {
        $app = $this->application($this->job(manager: 'manager-1'));
        $id = (string) $app->getId();
        self::assertSame(['screen', 'reject'], $this->api('GET', "/api/applications/$id")['allowedTransitions']);
        self::assertSame(['reject'], $this->api('GET', "/api/applications/$id", as: 'manager-1')['allowedTransitions']);
    }

    public function testManagersCannotSeeOtherTeamsCandidates(): void
    {
        $other = $this->application($this->job(manager: 'manager-2'));
        $this->api('GET', '/api/applications/'.$other->getId(), as: 'manager-1');
        self::assertSame(404, $this->httpStatus());
        self::assertSame(0, $this->api('GET', '/api/applications', as: 'manager-1')['total']);
        self::assertSame(1, $this->api('GET', '/api/applications', as: 'manager-2')['total']);
    }

    public function testListsDoNotExposeContactDetailsButTheDetailViewDoes(): void
    {
        $app = $this->application($this->job());
        $list = $this->api('GET', '/api/applications');
        self::assertArrayNotHasKey('email', $list['items'][0]['candidate']);
        $detail = $this->api('GET', '/api/applications/'.$app->getId());
        self::assertSame('sara@example.com', $detail['candidate']['email']);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testFilteringByStageAndRating(): void
    {
        $job = $this->job();
        $a = $this->application($job, 'a@example.com');
        $this->application($job, 'b@example.com');
        $this->move($a, 'screen');

        self::assertSame(1, $this->api('GET', '/api/applications?stage=screening')['total']);
        self::assertSame(2, $this->api('GET', '/api/applications?jobId='.$job->getId())['total']);

        self::assertSame(4, $this->api('PUT', '/api/applications/'.$a->getId().'/rating', ['rating' => 4])['rating']);
        $this->api('PUT', '/api/applications/'.$a->getId().'/rating', ['rating' => 9]);
        self::assertSame(422, $this->httpStatus());
    }
}
