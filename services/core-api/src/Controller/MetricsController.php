<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Business metrics for Prometheus (text exposition format). Not under /api:
 * the gateway never relays it, only the monitoring network scrapes it.
 */
final class MetricsController
{
    #[Route('/metrics', methods: ['GET'])]
    public function __invoke(Connection $db): Response
    {
        $lines = [
            '# HELP talentpipe_applications Applications by recruitment stage',
            '# TYPE talentpipe_applications gauge',
        ];
        foreach ($db->fetchAllKeyValue('SELECT stage, COUNT(*) FROM application GROUP BY stage') as $stage => $count) {
            $lines[] = sprintf('talentpipe_applications{stage="%s"} %d', preg_replace('/[^a-z_]/', '', (string) $stage), $count);
        }
        $outbox = $db->fetchAssociative(
            'SELECT COUNT(*) FILTER (WHERE published_at IS NULL) AS pending, COUNT(*) FILTER (WHERE published_at IS NULL AND attempts > 0) AS failing FROM outbox_message'
        ) ?: ['pending' => 0, 'failing' => 0];
        $oldest = $db->fetchOne('SELECT MIN(occurred_at) FROM outbox_message WHERE published_at IS NULL');
        $lag = false !== $oldest && null !== $oldest ? max(0, time() - (new \DateTimeImmutable((string) $oldest, new \DateTimeZone('UTC')))->getTimestamp()) : 0;

        array_push($lines,
            '# HELP talentpipe_outbox_pending Domain events not yet published to RabbitMQ',
            '# TYPE talentpipe_outbox_pending gauge',
            sprintf('talentpipe_outbox_pending %d', $outbox['pending']),
            '# HELP talentpipe_outbox_failing Pending events whose publication already failed at least once',
            '# TYPE talentpipe_outbox_failing gauge',
            sprintf('talentpipe_outbox_failing %d', $outbox['failing']),
            '# HELP talentpipe_outbox_lag_seconds Age of the oldest unpublished event',
            '# TYPE talentpipe_outbox_lag_seconds gauge',
            sprintf('talentpipe_outbox_lag_seconds %d', $lag),
            '# HELP talentpipe_jobs_published Job offers currently published',
            '# TYPE talentpipe_jobs_published gauge',
            sprintf('talentpipe_jobs_published %d', $db->fetchOne("SELECT COUNT(*) FROM job_offer WHERE status = 'published'")),
        );

        return new Response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4']);
    }
}
