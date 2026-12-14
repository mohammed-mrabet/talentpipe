<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Domain\ContractType;
use App\Domain\WorkMode;
use App\Entity\Application;
use App\Entity\Candidate;
use App\Entity\JobOffer;
use App\Entity\OutboxMessage;
use App\Entity\StoredFile;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Firebase\JWT\JWT;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Filesystem\Filesystem;

abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    public const NOW = '2027-02-01 10:00:00';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        static::mockTime(new \DateTimeImmutable(self::NOW));
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta);
        $tool->createSchema($meta);
        (new Filesystem())->remove(static::getContainer()->getParameter('kernel.project_dir').'/var/test-storage');
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    /** @param list<string> $roles */
    protected static function token(string $sub, array $roles, array $override = []): string
    {
        $now = time();
        $claims = $override + [
            'sub' => $sub,
            'email' => $sub.'@talentpipe.test',
            'roles' => $roles,
            'iss' => 'talentpipe-gateway',
            'aud' => 'talentpipe',
            'iat' => $now,
            'exp' => $now + 900,
        ];

        return JWT::encode($claims, (string) file_get_contents(__DIR__.'/../../var/test-keys/private.pem'), 'RS256');
    }

    /**
     * @param list<string>|null $roles
     *
     * @return array<string, mixed>|list<mixed>|null
     */
    protected function api(string $method, string $uri, ?array $body = null, ?string $as = 'recruiter', ?array $roles = null): ?array
    {
        $roles ??= match ($as) {
            'admin' => ['ADMIN'],
            'recruiter' => ['RECRUITER'],
            default => ['HIRING_MANAGER'],
        };
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (null !== $as) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.self::token($as, $roles);
        }
        $this->client->request($method, $uri, [], [], $headers, null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
        $content = $this->client->getResponse()->getContent();

        return '' === $content || false === $content ? null : json_decode($content, true);
    }

    protected function httpStatus(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    protected function job(string $title = 'Développeur Symfony', bool $published = true, ?string $manager = 'manager-1'): JobOffer
    {
        $job = new JobOffer(
            $title, 'Engineering', 'Toulouse', ContractType::Internship, WorkMode::Hybrid,
            'Développer des APIs Symfony robustes et sécurisées pour nos clients.', 'PHP 8, Symfony, SQL',
            $manager, 'recruiter', new \DateTimeImmutable(self::NOW),
        );
        if ($published) {
            $job->publish(new \DateTimeImmutable(self::NOW));
        }
        $this->em->persist($job);
        $this->em->flush();

        return $job;
    }

    protected function application(JobOffer $job, string $email = 'sara@example.com'): Application
    {
        $now = new \DateTimeImmutable(self::NOW);
        $candidate = new Candidate('Sara El Amrani', $email, null, $now);
        $application = new Application($job, $candidate, new StoredFile(), 'Motivée', $now, $now);
        $this->em->persist($candidate);
        $this->em->persist($application);
        $this->em->flush();

        return $application;
    }

    /** @return list<OutboxMessage> */
    protected function outbox(): array
    {
        $this->em->clear();

        return $this->em->getRepository(OutboxMessage::class)->findBy([], ['occurredAt' => 'ASC', 'id' => 'ASC']);
    }

    protected static function pdf(string $extra = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cv').'.pdf';
        file_put_contents($path, "%PDF-1.7\n1 0 obj << /Type /Catalog >> endobj\n".$extra."\ntrailer << /Root 1 0 R >>\n%%EOF\n");

        return $path;
    }
}
