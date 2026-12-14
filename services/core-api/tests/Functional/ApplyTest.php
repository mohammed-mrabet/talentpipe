<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Application;
use App\Entity\JobOffer;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ApplyTest extends ApiTestCase
{
    private function apply(JobOffer $job, array $fields = [], ?string $pdfPath = null, string $fileName = 'CV Sara.pdf', string $ip = '10.0.0.1'): ?array
    {
        $fields += ['fullName' => 'Sara El Amrani', 'email' => 'sara@example.com', 'consent' => '1', 'coverLetter' => 'Bonjour'];
        $files = [];
        if (false !== $pdfPath) {
            $files['cv'] = new UploadedFile($pdfPath ?? self::pdf(), $fileName, 'application/pdf', null, true);
        }
        $this->client->request('POST', '/api/public/jobs/'.$job->getId().'/applications', $fields, $files, ['REMOTE_ADDR' => $ip]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    public function testAValidApplicationIsStoredWithItsEventInTheSameTransaction(): void
    {
        $job = $this->job();
        $body = $this->apply($job);

        self::assertSame(201, $this->httpStatus());
        self::assertMatchesRegularExpression('/^[A-F0-9]{10}$/', $body['reference']);

        $events = $this->outbox();
        self::assertCount(1, $events);
        self::assertSame('application.submitted', $events[0]->getType());
        self::assertSame('sara@example.com', $events[0]->getPayload()['candidateEmail']);

        /** @var Application $app */
        $app = $this->em->getRepository(Application::class)->findOneBy([]);
        $cv = $app->getCv();
        self::assertNotNull($cv);
        self::assertSame('CV Sara.pdf', $cv->originalName);
        $path = static::getContainer()->get(\App\Storage\CvStorage::class)->path((string) $cv->storageKey);
        self::assertFileExists($path);
        self::assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
        self::assertSame(hash_file('sha256', $path), $cv->sha256);
    }

    public function testTheClientFileNameIsNeverUsedAsAPath(): void
    {
        $job = $this->job();
        $this->apply($job, fileName: '../../../etc/passwd.pdf');
        self::assertSame(201, $this->httpStatus());
        $app = $this->em->getRepository(Application::class)->findOneBy([]);
        self::assertSame('passwd.pdf', $app->getCv()->originalName);
        self::assertMatchesRegularExpression('#^[a-f0-9]{2}/[a-f0-9]{48}\.pdf$#', $app->getCv()->storageKey);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedFiles(): iterable
    {
        yield 'text renamed to .pdf' => ["not a pdf at all\n"];
        yield 'pdf with javascript' => ['%PDF-1.7 << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> %%EOF'];
        yield 'pdf with hex-escaped javascript' => ['%PDF-1.7 << /S /J#61vaScript >> %%EOF'];
        yield 'pdf launching a program' => ['%PDF-1.7 << /Launch << /F (calc.exe) >> >> %%EOF'];
        yield 'truncated pdf' => ['%PDF-1.7 1 0 obj'];
    }

    /** @dataProvider refusedFiles */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedFiles')]
    public function testDangerousOrFakeFilesAreRefused(string $content): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $content);
        $job = $this->job();

        $body = $this->apply($job, pdfPath: $path);

        self::assertSame(422, $this->httpStatus());
        self::assertArrayHasKey('cv', $body['errors']);
        self::assertSame(0, $this->em->getRepository(Application::class)->count([]));
    }

    public function testConsentAndValidFieldsAreRequired(): void
    {
        $job = $this->job();
        $body = $this->apply($job, ['consent' => '0', 'email' => 'not-an-email', 'fullName' => '<script>']);

        self::assertSame(422, $this->httpStatus());
        self::assertSame('application/problem+json', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertArrayHasKey('consent', $body['errors']);
        self::assertArrayHasKey('email', $body['errors']);
        self::assertArrayHasKey('fullName', $body['errors']);
    }

    public function testApplyingTwiceToTheSameOfferIsRefused(): void
    {
        $job = $this->job();
        $this->apply($job);
        $this->apply($job, ['email' => 'SARA@example.com ']);
        self::assertSame(409, $this->httpStatus());
    }

    public function testClosedOrDraftOffersDoNotAcceptApplications(): void
    {
        $draft = $this->job('Brouillon', published: false);
        $this->apply($draft);
        self::assertSame(404, $this->httpStatus());
    }

    public function testTheHoneypotSilentlyDropsBots(): void
    {
        $job = $this->job();
        $this->apply($job, ['website' => 'http://spam.example']);
        self::assertSame(201, $this->httpStatus());
        self::assertSame(0, $this->em->getRepository(Application::class)->count([]));
    }

    public function testApplicationsAreRateLimitedPerEmail(): void
    {
        for ($i = 1; $i <= 4; ++$i) {
            $this->apply($this->job('Offre '.$i), ip: '10.0.0.'.$i);
        }
        self::assertSame(429, $this->httpStatus());
        self::assertNotNull($this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testApplicationsAreRateLimitedPerIp(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            $this->apply($this->job('Offre '.$i), ['email' => "c$i@example.com"]);
        }
        self::assertSame(429, $this->httpStatus());
    }
}
