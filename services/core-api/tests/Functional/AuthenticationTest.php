<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Firebase\JWT\JWT;

final class AuthenticationTest extends ApiTestCase
{
    private function callWith(?string $authorization): int
    {
        $server = null === $authorization ? [] : ['HTTP_AUTHORIZATION' => $authorization];
        $this->client->request('GET', '/api/jobs', [], [], $server);

        return $this->httpStatus();
    }

    public function testAValidTokenIsAccepted(): void
    {
        self::assertSame(200, $this->callWith('Bearer '.self::token('u1', ['RECRUITER'])));
    }

    public function testMissingOrMalformedTokensAreRejected(): void
    {
        self::assertSame(401, $this->callWith(null));
        self::assertSame(401, $this->callWith('Basic dXNlcjpwYXNz'));
        self::assertSame(401, $this->callWith('Bearer not.a.jwt'));
        self::assertSame('Bearer', $this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    public function testExpiredTokensAreRejected(): void
    {
        self::assertSame(401, $this->callWith('Bearer '.self::token('u1', ['RECRUITER'], ['exp' => time() - 60])));
    }

    public function testTokensForAnotherIssuerOrAudienceAreRejected(): void
    {
        self::assertSame(401, $this->callWith('Bearer '.self::token('u1', ['RECRUITER'], ['iss' => 'evil'])));
        self::assertSame(401, $this->callWith('Bearer '.self::token('u1', ['RECRUITER'], ['aud' => 'other-app'])));
    }

    public function testTokensSignedWithAnotherKeyOrAlgorithmAreRejected(): void
    {
        $claims = ['sub' => 'u1', 'roles' => ['ADMIN'], 'iss' => 'talentpipe-gateway', 'aud' => 'talentpipe', 'exp' => time() + 600];
        $otherKey = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($otherKey, $pem);
        self::assertSame(401, $this->callWith('Bearer '.JWT::encode($claims, $pem, 'RS256')));

        // Classic attack: HS256 signed with the PUBLIC key as the HMAC secret.
        $public = (string) file_get_contents(__DIR__.'/../../var/test-keys/public.pem');
        self::assertSame(401, $this->callWith('Bearer '.JWT::encode($claims, $public, 'HS256')));

        // "alg": "none"
        $none = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=').'.'
            .rtrim(strtr(base64_encode((string) json_encode($claims)), '+/', '-_'), '=').'.';
        self::assertSame(401, $this->callWith('Bearer '.$none));
    }

    public function testAUserWithoutAKnownRoleIsForbidden(): void
    {
        self::assertSame(403, $this->callWith('Bearer '.self::token('u1', ['SUPERUSER'])));
    }

    public function testSecurityHeadersArePresent(): void
    {
        $this->callWith('Bearer '.self::token('u1', ['RECRUITER']));
        $h = $this->client->getResponse()->headers;
        self::assertSame('nosniff', $h->get('X-Content-Type-Options'));
        self::assertSame('DENY', $h->get('X-Frame-Options'));
        self::assertStringContainsString("default-src 'none'", (string) $h->get('Content-Security-Policy'));
    }
}
