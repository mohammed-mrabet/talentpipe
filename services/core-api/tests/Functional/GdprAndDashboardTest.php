<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;
use App\Entity\Candidate;
use App\Storage\CvStorage;
use Symfony\Bundle\FrameworkBundle\Console\Application as Console;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class GdprAndDashboardTest extends ApiTestCase
{
    private function applyWithCv(string $email = 'sara@example.com'): Application
    {
        $job = $this->job('Offre '.$email);
        $this->client->request('POST', '/api/public/jobs/'.$job->getId().'/applications',
            ['fullName' => 'Sara El Amrani', 'email' => $email, 'phone' => '+33 6 12 34 56 78', 'consent' => '1', 'coverLetter' => 'Lettre personnelle'],
            ['cv' => new UploadedFile(self::pdf(), 'cv.pdf', 'application/pdf', null, true)]);
        self::assertSame(201, $this->httpStatus());
        $this->em->clear();

        $candidate = $this->em->getRepository(Candidate::class)->findOneBy(['email' => $email]);

        return $this->em->getRepository(Application::class)->findOneBy(['candidate' => $candidate]);
    }

    public function testAnAdminExportsThenErasesACandidate(): void
    {
        $app = $this->applyWithCv();
        $candidateId = (string) $app->getCandidate()->getId();
        $cvPath = static::getContainer()->get(CvStorage::class)->path((string) $app->getCv()->storageKey);

        $this->api('GET', "/api/candidates/$candidateId/export", as: 'recruiter');
        self::assertSame(403, $this->httpStatus());

        $export = $this->api('GET', "/api/candidates/$candidateId/export", as: 'admin');
        self::assertSame('sara@example.com', $export['candidate']['email']);
        self::assertSame('Lettre personnelle', $export['applications'][0]['coverLetter']);

        $this->api('DELETE', "/api/candidates/$candidateId", as: 'admin');
        self::assertSame(204, $this->httpStatus());
        self::assertFileDoesNotExist($cvPath);

        $this->em->clear();
        $candidate = $this->em->find(Candidate::class, $candidateId);
        self::assertSame('Candidat anonymisé', $candidate->getFullName());
        self::assertNull($candidate->getPhone());
        $application = $this->em->getRepository(Application::class)->findOneBy([]);
        self::assertNull($application->getCoverLetter());
        self::assertNull($application->getCv());
        // Statistics survive the erasure.
        self::assertSame('applied', $application->getStage());

        $this->api('GET', "/api/candidates/$candidateId/export", as: 'admin');
        self::assertSame(404, $this->httpStatus());
    }

    public function testThePurgeAnonymisesOnlyCandidatesPastTheRetentionPeriod(): void
    {
        $old = $this->applyWithCv('old@example.com');
        $recent = $this->applyWithCv('recent@example.com');
        foreach ([$old, $recent] as $app) {
            $v = $this->api('GET', '/api/applications/'.$app->getId())['version'];
            $this->api('POST', '/api/applications/'.$app->getId().'/transitions', ['transition' => 'reject', 'reason' => 'Poste pourvu', 'expectedVersion' => $v]);
        }
        // The first rejection dates back 26 months, beyond the 24-month retention period.
        $this->em->createQuery('UPDATE App\Entity\Application a SET a.closedAt = :d WHERE a.id = :id')
            ->setParameter('d', new \DateTimeImmutable('2024-12-01 10:00:00'))
            ->setParameter('id', $old->getId(), 'uuid')
            ->execute();

        $console = new Console(static::$kernel);
        $tester = new CommandTester($console->find('app:gdpr:purge'));
        $tester->execute(['--dry-run' => true]);
        self::assertStringContainsString('1 candidate(s) would be anonymised', $tester->getDisplay());
        $tester->execute([]);
        self::assertStringContainsString('1 candidate(s) anonymised', $tester->getDisplay());

        $this->em->clear();
        self::assertTrue($this->em->find(Candidate::class, $old->getCandidate()->getId())->isAnonymized());
        self::assertFalse($this->em->find(Candidate::class, $recent->getCandidate()->getId())->isAnonymized());
    }

    public function testTheDashboardComputesFunnelMetrics(): void
    {
        $job = $this->job(manager: 'manager-1');
        $apps = [];
        foreach (['a', 'b', 'c', 'd'] as $n) {
            $apps[$n] = $this->application($job, "$n@example.com");
        }
        $go = function (Application $a, array $steps, string $as = 'admin'): void {
            foreach ($steps as $t) {
                $v = $this->api('GET', '/api/applications/'.$a->getId(), as: 'admin')['version'];
                $this->api('POST', '/api/applications/'.$a->getId().'/transitions', ['transition' => $t, 'expectedVersion' => $v, 'reason' => 'x'], as: $as);
            }
        };
        static::mockTime('+10 days');
        $go($apps['a'], ['screen', 'invite', 'make_offer', 'hire']);
        $go($apps['b'], ['reject']);
        $go($apps['c'], ['screen']);

        $stats = $this->api('GET', '/api/dashboard');
        self::assertSame(4, $stats['totalApplications']);
        self::assertSame(['applied' => 1, 'screening' => 1, 'interview' => 0, 'offer' => 0, 'hired' => 1, 'rejected' => 1], $stats['byStage']);
        self::assertSame(2, $stats['inProgress']);
        self::assertSame(0.5, $stats['hireRate']);
        self::assertEquals(10.0, $stats['averageDaysToHire90d']);
        self::assertSame(4, $stats['topJobs'][0]['applications']);

        self::assertSame(0, $this->api('GET', '/api/dashboard', as: 'manager-2')['totalApplications']);
    }
}
