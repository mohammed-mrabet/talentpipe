<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class MetricsTest extends ApiTestCase
{
    public function testBusinessMetricsAreExposedForPrometheus(): void
    {
        $app = $this->application($this->job());
        $v = $this->api('GET', '/api/applications/'.$app->getId())['version'];
        $this->api('POST', '/api/applications/'.$app->getId().'/transitions', ['transition' => 'screen', 'expectedVersion' => $v]);

        $this->client->request('GET', '/metrics');
        $body = (string) $this->client->getResponse()->getContent();
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('talentpipe_applications{stage="screening"} 1', $body);
        self::assertStringContainsString('talentpipe_outbox_pending 1', $body);
        self::assertStringContainsString('talentpipe_jobs_published 1', $body);
        self::assertMatchesRegularExpression('/talentpipe_outbox_lag_seconds \d+/', $body);
    }
}
