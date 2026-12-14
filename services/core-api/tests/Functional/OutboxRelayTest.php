<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Outbox\OutboxRelay;
use App\Outbox\Publisher;

final class InMemoryPublisher implements Publisher
{
    /** @var list<array{key: string, body: array<string, mixed>, id: string}> */
    public array $sent = [];
    public int $failAfter = \PHP_INT_MAX;

    public function publish(string $routingKey, string $body, string $messageId): void
    {
        if (\count($this->sent) >= $this->failAfter) {
            throw new \RuntimeException('broker down');
        }
        $this->sent[] = ['key' => $routingKey, 'body' => json_decode($body, true), 'id' => $messageId];
    }
}

final class OutboxRelayTest extends ApiTestCase
{
    private InMemoryPublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publisher = new InMemoryPublisher();
        static::getContainer()->set(Publisher::class, $this->publisher);
    }

    private function relay(): array
    {
        return static::getContainer()->get(OutboxRelay::class)->relayBatch();
    }

    private function threeEvents(): void
    {
        $app = $this->application($this->job());
        foreach (['screen', 'invite', 'reject'] as $t) {
            $v = $this->api('GET', '/api/applications/'.$app->getId())['version'];
            $this->api('POST', '/api/applications/'.$app->getId().'/transitions', ['transition' => $t, 'expectedVersion' => $v, 'reason' => 'x']);
        }
    }

    public function testEventsArePublishedInOrderWithTheDocumentedEnvelope(): void
    {
        $this->threeEvents();
        self::assertSame(['published' => 3, 'failed' => 0], $this->relay());
        self::assertSame(['published' => 0, 'failed' => 0], $this->relay(), 'nothing is published twice');

        self::assertSame(array_fill(0, 3, 'application.stage_changed'), array_column($this->publisher->sent, 'key'));
        $first = $this->publisher->sent[0];
        self::assertSame($first['id'], $first['body']['eventId']);
        self::assertSame(1, $first['body']['version']);
        self::assertSame(['screening', 'interview', 'rejected'], array_map(fn ($m) => $m['body']['payload']['to'], $this->publisher->sent));
        // Exactly the fields the notifications service validates (docs/EVENTS.md).
        self::assertSame(
            ['applicationId', 'jobId', 'jobTitle', 'candidateName', 'candidateEmail', 'hiringManagerId', 'from', 'to', 'changedBy'],
            array_keys($first['body']['payload']),
        );
    }

    public function testABrokerFailureKeepsTheEventForTheNextRun(): void
    {
        $this->threeEvents();
        $this->publisher->failAfter = 1;
        self::assertSame(['published' => 1, 'failed' => 1], $this->relay());

        $pending = array_values(array_filter($this->outbox(), fn ($m) => null === $m->getPublishedAt()));
        self::assertCount(2, $pending);
        self::assertSame(1, $pending[0]->getAttempts());
        self::assertSame('broker down', $pending[0]->getLastError());

        $this->publisher->failAfter = \PHP_INT_MAX;
        self::assertSame(['published' => 2, 'failed' => 0], $this->relay());
        self::assertCount(3, $this->publisher->sent);
    }
}
