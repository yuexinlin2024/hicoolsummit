<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\AuthToken;
use PHPUnit\Framework\TestCase;

final class AuthTokenTest extends TestCase
{
    private const SECRET = 'unit-test-secret-key';

    public function testIssueThenParseRoundTrip(): void
    {
        $token = new AuthToken(self::SECRET, 3600);
        $issuedAt = 1_700_000_000;

        $jwt = $token->issue(array('uid' => 42, 'erc' => 'audience'), $issuedAt);
        $claims = $token->parse($jwt, $issuedAt + 10);

        $this->assertIsArray($claims);
        $this->assertSame(42, $claims['uid']);
        $this->assertSame('audience', $claims['erc']);
        $this->assertSame($issuedAt, $claims['iat']);
        $this->assertSame($issuedAt + 3600, $claims['exp']);
    }

    public function testEmptySecretRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AuthToken('');
    }

    public function testTamperedPayloadFailsVerification(): void
    {
        $token = new AuthToken(self::SECRET);
        $jwt = $token->issue(array('uid' => 1));

        [$body, $sig] = explode('.', $jwt, 2);
        $forged = $body . 'x.' . $sig;

        $this->assertNull($token->parse($forged));
    }

    public function testTokenSignedWithOtherSecretRejected(): void
    {
        $issuer = new AuthToken(self::SECRET);
        $jwt = $issuer->issue(array('uid' => 1));

        $verifier = new AuthToken('a-different-secret');

        $this->assertNull($verifier->parse($jwt));
    }

    public function testExpiredTokenRejected(): void
    {
        $token = new AuthToken(self::SECRET, 100);
        $issuedAt = 1_700_000_000;
        $jwt = $token->issue(array('uid' => 7), $issuedAt);

        // 校验时间晚于 exp（issuedAt + 100）
        $this->assertNull($token->parse($jwt, $issuedAt + 101));
        // 边界内仍有效
        $this->assertIsArray($token->parse($jwt, $issuedAt + 100));
    }

    /**
     * @dataProvider malformedTokenProvider
     */
    public function testMalformedTokensRejected(string $malformed): void
    {
        $token = new AuthToken(self::SECRET);

        $this->assertNull($token->parse($malformed));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformedTokenProvider(): array
    {
        return array(
            'empty'         => array(''),
            'no dot'        => array('abcdef'),
            'too many dots' => array('a.b.c'),
            'empty body'    => array('.signature'),
            'empty sig'     => array('body.'),
        );
    }

    public function testZeroTtlFallsBackToDefault(): void
    {
        $token = new AuthToken(self::SECRET, 0);
        $issuedAt = 1_700_000_000;
        $jwt = $token->issue(array('uid' => 1), $issuedAt);
        $claims = $token->parse($jwt, $issuedAt);

        $this->assertIsArray($claims);
        $this->assertSame($issuedAt + AuthToken::DEFAULT_TTL, $claims['exp']);
    }
}
