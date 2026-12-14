<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\ContractType;
use App\Domain\WorkMode;
use App\Entity\Application;
use App\Entity\Candidate;
use App\Entity\JobOffer;
use App\Entity\StoredFile;
use App\Security\StaffUser;
use App\Storage\CvStorage;
use App\Workflow\TransitionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DomainRulesTest extends TestCase
{
    private static function application(?string $manager = 'm1'): Application
    {
        $now = new \DateTimeImmutable();
        $job = new JobOffer('Dev', 'IT', 'Toulouse', ContractType::Cdi, WorkMode::OnSite, str_repeat('x', 30), 'y', $manager, 'r', $now);

        return new Application($job, new Candidate('A', 'a@b.co', null, $now), new StoredFile(), null, $now, $now);
    }

    /** @return iterable<array{list<string>, string, string, bool}> */
    public static function matrix(): iterable
    {
        // roles, user id, transition, allowed?
        yield [['RECRUITER'], 'r1', 'screen', true];
        yield [['RECRUITER'], 'r1', 'invite', true];
        yield [['RECRUITER'], 'r1', 'reject', true];
        yield [['RECRUITER'], 'r1', 'make_offer', false];
        yield [['RECRUITER'], 'r1', 'hire', false];
        yield [['HIRING_MANAGER'], 'm1', 'make_offer', true];
        yield [['HIRING_MANAGER'], 'm1', 'hire', true];
        yield [['HIRING_MANAGER'], 'm1', 'reject', true];
        yield [['HIRING_MANAGER'], 'm1', 'screen', false];
        yield [['HIRING_MANAGER'], 'm2', 'hire', false];
        yield [['HIRING_MANAGER'], 'm2', 'reject', false];
        yield [['ADMIN'], 'a1', 'hire', true];
        yield [['RECRUITER'], 'r1', 'unknown', false];
    }

    /** @param list<string> $roles */
    #[DataProvider('matrix')]
    public function testTransitionPolicy(array $roles, string $id, string $transition, bool $allowed): void
    {
        self::assertSame($allowed, TransitionPolicy::allows(new StaffUser($id, '', $roles), self::application(), $transition));
    }

    public function testSlugsAreAsciiAndUrlSafe(): void
    {
        self::assertSame('developpeur-full-stack-vue-js', JobOffer::slugify('Développeur Full-Stack (Vue.js) !'));
        self::assertSame('offre', JobOffer::slugify('!!!'));
    }

    public function testOnlyEditableFieldsCanBeUpdated(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::application()->getJob()->update(['status' => 'published'], new \DateTimeImmutable()); // @phpstan-ignore argument.type
    }

    public function testDisplayNamesNeverContainPaths(): void
    {
        self::assertSame('passwd', CvStorage::safeDisplayName('../../etc/passwd'));
        self::assertSame('cv.pdf', CvStorage::safeDisplayName('..'));
        self::assertSame('Mon_CV_.pdf', CvStorage::safeDisplayName('Mon<CV>.pdf'));
        self::assertSame('evil.pdf', CvStorage::safeDisplayName('C:\\Windows\\evil.pdf'));
    }

    public function testStorageKeysAreValidatedBeforeTouchingTheDisk(): void
    {
        $storage = new CvStorage('/tmp/x');
        $this->expectException(\InvalidArgumentException::class);
        $storage->path('../../etc/passwd');
    }

    public function testRatingsAndAnonymisation(): void
    {
        $a = self::application();
        $a->rate(5, new \DateTimeImmutable());
        self::assertSame(5, $a->getRating());

        $c = $a->getCandidate();
        $c->anonymize(new \DateTimeImmutable());
        self::assertStringEndsWith('@invalid.local', $c->getEmail());
        self::assertTrue($c->isAnonymized());

        $this->expectException(\InvalidArgumentException::class);
        $a->rate(0, new \DateTimeImmutable());
    }

    public function testManagerOnlyScope(): void
    {
        self::assertTrue((new StaffUser('m', '', ['HIRING_MANAGER']))->isManagerOnly());
        self::assertFalse((new StaffUser('m', '', ['HIRING_MANAGER', 'RECRUITER']))->isManagerOnly());
        self::assertSame(['ROLE_NONE'], (new StaffUser('x', '', ['ROOT']))->getRoles());
    }
}
