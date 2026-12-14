<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class InterviewAndCvTest extends ApiTestCase
{
    private function toInterviewStage(Application $app): void
    {
        foreach (['screen', 'invite'] as $t) {
            $v = $this->api('GET', '/api/applications/'.$app->getId())['version'];
            $this->api('POST', '/api/applications/'.$app->getId().'/transitions', ['transition' => $t, 'expectedVersion' => $v]);
        }
    }

    private function schedule(Application $app, string $at, int $minutes = 60, string $interviewer = 'manager-1', string $as = 'recruiter'): ?array
    {
        return $this->api('POST', '/api/applications/'.$app->getId().'/interviews', [
            'scheduledAt' => $at, 'durationMinutes' => $minutes, 'location' => 'Toulouse, salle Garonne', 'interviewerId' => $interviewer,
        ], as: $as);
    }

    public function testSchedulingAnInterviewPublishesAnEvent(): void
    {
        $app = $this->application($this->job());
        $this->schedule($app, '2027-02-03T14:00:00+01:00');
        self::assertSame(409, $this->httpStatus(), 'only at the interview stage');

        $this->toInterviewStage($app);
        $interview = $this->schedule($app, '2027-02-03T14:00:00+01:00', 45);
        self::assertSame(201, $this->httpStatus());
        self::assertSame(45, $interview['durationMinutes']);

        $last = $this->outbox()[2];
        self::assertSame('interview.scheduled', $last->getType());
        self::assertSame(45, $last->getPayload()['durationMinutes']);
    }

    public function testDoubleBookingAnInterviewerIsRefused(): void
    {
        $job = $this->job();
        $a = $this->application($job, 'a@example.com');
        $b = $this->application($job, 'b@example.com');
        $this->toInterviewStage($a);
        $this->toInterviewStage($b);

        $this->schedule($a, '2027-02-03T14:00:00+01:00', 60);
        $this->schedule($b, '2027-02-03T14:30:00+01:00', 30);
        self::assertSame(409, $this->httpStatus());
        // Back-to-back is fine.
        $this->schedule($b, '2027-02-03T15:00:00+01:00', 30);
        self::assertSame(201, $this->httpStatus());
    }

    public function testInterviewsCannotBeInThePastOrMalformed(): void
    {
        $app = $this->application($this->job());
        $this->toInterviewStage($app);
        $this->schedule($app, '2027-01-01T10:00:00+01:00');
        self::assertSame(422, $this->httpStatus());
        $this->schedule($app, 'next tuesday');
        self::assertSame(422, $this->httpStatus());
        $this->schedule($app, '2027-02-03T14:00:00+01:00', 600);
        self::assertSame(422, $this->httpStatus());
    }

    public function testOnlyTheInterviewerOrARecruiterRecordsFeedback(): void
    {
        $app = $this->application($this->job(manager: 'manager-1'));
        $this->toInterviewStage($app);
        $id = $this->schedule($app, '2027-02-03T14:00:00+01:00', interviewer: 'manager-1')['id'];

        $this->api('PUT', "/api/interviews/$id/feedback", ['score' => 4, 'feedback' => 'Solide'], as: 'manager-2');
        self::assertSame(404, $this->httpStatus());

        $saved = $this->api('PUT', "/api/interviews/$id/feedback", ['score' => 4, 'feedback' => 'Solide en Symfony'], as: 'manager-1');
        self::assertSame(4, $saved['score']);
    }

    public function testTheCvIsDownloadedAsAnAttachmentByAuthorisedStaffOnly(): void
    {
        $job = $this->job(manager: 'manager-1');
        $this->client->request('POST', '/api/public/jobs/'.$job->getId().'/applications',
            ['fullName' => 'Sara', 'email' => 'sara@example.com', 'consent' => '1'],
            ['cv' => new UploadedFile(self::pdf(), 'Mon CV.pdf', 'application/pdf', null, true)]);
        $app = $this->em->getRepository(Application::class)->findOneBy([]);

        $this->client->request('GET', '/api/applications/'.$app->getId().'/cv', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.self::token('manager-1', ['HIRING_MANAGER'])]);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/pdf', $response->headers->get('Content-Type'));
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $this->client->request('GET', '/api/applications/'.$app->getId().'/cv', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.self::token('manager-2', ['HIRING_MANAGER'])]);
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }
}
