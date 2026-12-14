<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class PublicJobBoardTest extends ApiTestCase
{
    public function testOnlyPublishedOffersAreListed(): void
    {
        $this->job('Développeur Symfony');
        $this->job('Brouillon secret', published: false);

        $body = $this->api('GET', '/api/public/jobs', as: null);

        self::assertSame(200, $this->httpStatus());
        self::assertSame(1, $body['total']);
        self::assertSame('Développeur Symfony', $body['items'][0]['title']);
        self::assertSame('1', $this->client->getResponse()->headers->get('X-Total-Count'));
        self::assertStringContainsString('max-age=60', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        // Internal fields never appear on the public board.
        self::assertArrayNotHasKey('hiringManagerId', $body['items'][0]);
        self::assertArrayNotHasKey('status', $body['items'][0]);
    }

    public function testSearchTreatsWildcardsLiterally(): void
    {
        $this->job('Développeur Vue.js');
        $this->job('Data Engineer');

        self::assertSame(1, $this->api('GET', '/api/public/jobs?q=vue', as: null)['total']);
        self::assertSame(0, $this->api('GET', '/api/public/jobs?q=%25', as: null)['total']);
        self::assertSame(0, $this->api('GET', "/api/public/jobs?q=' OR 1=1 --", as: null)['total']);
    }

    public function testDetailOfADraftIsNotFound(): void
    {
        $draft = $this->job('Brouillon', published: false);
        $this->api('GET', '/api/public/jobs/'.$draft->getSlug(), as: null);
        self::assertSame(404, $this->httpStatus());

        $live = $this->job('En ligne');
        $body = $this->api('GET', '/api/public/jobs/'.$live->getSlug(), as: null);
        self::assertSame(200, $this->httpStatus());
        self::assertStringContainsString('APIs Symfony', $body['description']);
    }

    public function testPaginationIsBounded(): void
    {
        $body = $this->api('GET', '/api/public/jobs?size=100000&page=-3', as: null);
        self::assertSame(100, $body['size']);
        self::assertSame(1, $body['page']);
    }
}
