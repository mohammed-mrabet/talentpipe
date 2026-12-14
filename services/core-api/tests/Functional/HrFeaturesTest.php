<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;
use App\Http\CsvWriter;

final class HrFeaturesTest extends ApiTestCase
{
    private function lookup(string $reference, string $email, string $ip = '10.1.1.1'): ?array
    {
        $this->client->request('POST', '/api/public/applications/status', [], [], ['CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => $ip],
            json_encode(['reference' => $reference, 'email' => $email]));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function move(Application $a, string $t, string $as = 'recruiter'): void
    {
        $v = $this->api('GET', '/api/applications/'.$a->getId(), as: 'admin')['version'];
        $this->api('POST', '/api/applications/'.$a->getId().'/transitions', ['transition' => $t, 'expectedVersion' => $v, 'reason' => 'Motif interne confidentiel'], as: $as);
    }

    public function testACandidateFollowsTheirApplicationWithCandidateFacingWording(): void
    {
        $app = $this->application($this->job('Développeur Symfony'));
        $status = $this->lookup($app->getReference(), ' SARA@example.com ');
        self::assertSame(200, $this->httpStatus());
        self::assertSame(['received', 'Candidature reçue', 'Développeur Symfony'], [$status['status'], $status['label'], $status['jobTitle']]);

        $this->move($app, 'reject');
        $status = $this->lookup(strtolower($app->getReference()), 'sara@example.com');
        self::assertSame('closed', $status['status']);
        // Internal stage names and reasons never reach the candidate.
        self::assertStringNotContainsString('reject', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('confidentiel', (string) $this->client->getResponse()->getContent());
    }

    public function testWrongReferenceOrEmailGiveTheSameAnswer(): void
    {
        $app = $this->application($this->job());
        $wrongEmail = $this->lookup($app->getReference(), 'other@example.com');
        $wrongRef = $this->lookup('ABCDEF1234', 'sara@example.com');
        self::assertSame(404, $this->httpStatus());
        self::assertSame($wrongEmail, $wrongRef);
        $this->lookup("' OR 1=1 --", 'sara@example.com');
        self::assertSame(404, $this->httpStatus());
    }

    public function testStatusLookupsAreRateLimited(): void
    {
        for ($i = 0; $i < 21; ++$i) {
            $this->lookup('ABCDEF1234', 'x@example.com', '10.9.9.9');
        }
        self::assertSame(429, $this->httpStatus());
    }

    public function testTheCalendarShowsInterviewsInThePeriodForAllowedUsers(): void
    {
        $mine = $this->application($this->job('Mon offre', manager: 'manager-1'), 'a@example.com');
        $other = $this->application($this->job('Autre', manager: 'manager-2'), 'b@example.com');
        foreach ([[$mine, '2027-02-03T09:00:00+00:00'], [$other, '2027-02-04T14:00:00+00:00']] as [$a, $at]) {
            $this->move($a, 'screen');
            $this->move($a, 'invite');
            $this->api('POST', '/api/applications/'.$a->getId().'/interviews', ['scheduledAt' => $at, 'durationMinutes' => 45, 'location' => 'Visio', 'interviewerId' => 'recruiter']);
        }

        $week = $this->api('GET', '/api/interviews?from=2027-02-01T00:00:00Z&to=2027-02-08T00:00:00Z');
        self::assertSame(['Mon offre', 'Autre'], array_column($week, 'jobTitle'));
        self::assertSame('2027-02-03T09:45:00+00:00', $week[0]['endsAt']);

        $managerView = $this->api('GET', '/api/interviews?from=2027-02-01T00:00:00Z&to=2027-02-08T00:00:00Z', as: 'manager-1');
        self::assertSame(['Mon offre'], array_column($managerView, 'jobTitle'));

        $this->api('GET', '/api/interviews?from=2027-01-01T00:00:00Z&to=2027-12-31T00:00:00Z');
        self::assertSame(422, $this->httpStatus());
        $this->api('GET', '/api/interviews?from=nope&to=2027-02-08');
        self::assertSame(422, $this->httpStatus());
    }

    public function testTheExportIsExcelReadyAndNeutralisesFormulas(): void
    {
        $job = $this->job('Développeur Symfony');
        $app = $this->application($job, 'evil@example.com');
        $this->em->getConnection()->executeStatement("UPDATE candidate SET full_name = '=HYPERLINK(\"http://evil.example\",\"Cliquez\")'");
        $this->em->clear();

        $this->client->request('GET', '/api/exports/applications.csv', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.self::token('recruiter', ['RECRUITER'])]);
        $response = $this->client->getResponse();
        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertStringStartsWith('attachment; filename=candidatures-', (string) $response->headers->get('Content-Disposition'));
        $csv = (string) $response->getContent();
        self::assertStringStartsWith("\u{FEFF}\"Référence\";\"Candidat\"", $csv);
        self::assertStringContainsString("\"'=HYPERLINK(\"\"http://evil.example\"\",\"\"Cliquez\"\")\"", $csv);
        self::assertStringContainsString($app->getReference(), $csv);

        $this->client->request('GET', '/api/exports/applications.csv', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.self::token('manager-1', ['HIRING_MANAGER'])]);
        self::assertSame(403, $this->client->getResponse()->getStatusCode());
    }

    public function testCsvCellEscaping(): void
    {
        self::assertSame('"\'+33 6 12"', CsvWriter::cell('+33 6 12'));
        self::assertSame('"\'@SUM(A1)"', CsvWriter::cell('@SUM(A1)'));
        self::assertSame('"Dupont ""Jo"""', CsvWriter::cell('Dupont "Jo"'));
        self::assertSame('"42"', CsvWriter::cell(42));
        self::assertSame('""', CsvWriter::cell(null));
    }
}
