<?php

declare(strict_types=1);

namespace App\Command;

use App\Domain\ContractType;
use App\Domain\WorkMode;
use App\Entity\Application;
use App\Entity\Candidate;
use App\Entity\Interview;
use App\Entity\JobOffer;
use App\Entity\StoredFile;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Fictitious demo data (no real person). Refuses to run in production. */
#[AsCommand('app:demo:seed', 'Load fictitious demo offers and applications')]
final class DemoSeedCommand
{
    private const JOBS = [
        ['Développeur·se PHP / Symfony', 'Engineering', ContractType::Cdi, WorkMode::Hybrid, 'PHP 8, Symfony, Doctrine, PostgreSQL, tests PHPUnit, Git, API REST.'],
        ['Développeur·se Full Stack NestJS / Vue.js', 'Engineering', ContractType::Cdi, WorkMode::Hybrid, 'TypeScript, NestJS, Vue.js 3, Pinia, PostgreSQL, tests Jest, Docker.'],
        ['Stage PFE – Développement microservices', 'Engineering', ContractType::Internship, WorkMode::OnSite, 'Bases en PHP ou TypeScript, API REST, Docker, Git ; curiosité pour les microservices et RabbitMQ.'],
        ['Ingénieur·e DevOps (Jenkins, Docker)', 'Platform', ContractType::Cdi, WorkMode::Remote, 'Docker, Kubernetes, Jenkins, Terraform, Linux, Prometheus/Grafana.'],
        ['Chargé·e de recrutement IT', 'People', ContractType::Cdd, WorkMode::OnSite, 'Connaissance des métiers du numérique, sens du contact, anglais.'],
    ];
    private const NAMES = ['Inès Martin', 'Yanis Benali', 'Chloé Durand', 'Omar Haddad', 'Léa Moreau', 'Hugo Petit', 'Nadia Rami', 'Lucas Bernard', 'Sofia Lopez', 'Adam Leroy', 'Emma Garcia', 'Rayan Faure'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Hiring manager user id')] string $manager = 'demo-manager'): int
    {
        // A real production deployment never sets TALENTPIPE_DEMO; the Docker Compose demo stack does.
        $demoStack = '1' === (string) ($_SERVER['TALENTPIPE_DEMO'] ?? getenv('TALENTPIPE_DEMO'));
        if ('prod' === ($_SERVER['APP_ENV'] ?? 'dev') && !$demoStack) {
            $io->error('Demo data is not allowed in production (set TALENTPIPE_DEMO=1 on a demo stack).');

            return Command::FAILURE;
        }
        if ($this->em->getRepository(JobOffer::class)->count([]) > 0) {
            $io->warning('The database already contains offers: nothing done.');

            return Command::SUCCESS;
        }
        $now = $this->clock->now();
        $stages = ['applied', 'applied', 'screening', 'interview', 'offer', 'hired', 'rejected'];
        $n = 0;
        foreach (self::JOBS as $i => [$title, $dept, $contract, $mode, $requirements]) {
            $job = new JobOffer($title, $dept, 'Toulouse', $contract, $mode,
                "Rejoignez une équipe produit qui construit des services web robustes, sécurisés et testés. Vous participerez à la conception, au développement et à la mise en production.",
                $requirements,
                $manager, 'demo-recruiter', $now->modify(sprintf('-%d days', 30 - $i)));
            $job->publish($now->modify(sprintf('-%d days', 28 - $i)));
            $this->em->persist($job);
            foreach (array_slice(self::NAMES, $i * 2, 6) as $k => $name) {
                $email = strtolower(str_replace(' ', '.', iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: 'demo'))."+$i@example.com";
                $candidate = new Candidate($name, $email, null, $now);
                $submitted = $now->modify(sprintf('-%d days', 20 - $k * 3));
                $app = new Application($job, $candidate, new StoredFile(), 'Candidature de démonstration.', $submitted, $submitted);
                $stage = $stages[($i + $k) % \count($stages)];
                $app->setStage($stage, ['now' => $submitted->modify('+7 days')]);
                $this->em->persist($candidate);
                $this->em->persist($app);
                if ('interview' === $stage) {
                    // Spread demo interviews over the coming working days, 9h-16h (UTC).
                    $day = $now->setTime(9 + ($n % 4) * 2, 0)->modify(sprintf('+%d weekdays', 1 + $n % 4));
                    $this->em->persist(new Interview($app, $day, 45, 'Visioconférence', $manager, 'demo-recruiter'));
                }
                ++$n;
            }
        }
        $this->em->flush();
        $io->success(sprintf('%d offers and %d applications created (fictitious data).', \count(self::JOBS), $n));

        return Command::SUCCESS;
    }
}
