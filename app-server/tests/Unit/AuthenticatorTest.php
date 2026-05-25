<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\AuthToken;
use App\Common\Auth\Authenticator;
use App\Common\Auth\Identity;
use PHPUnit\Framework\TestCase;

final class AuthenticatorTest extends TestCase
{
    private const SECRET = 'authenticator-test-secret';

    private function makeAuthenticator(): Authenticator
    {
        return new Authenticator(new AuthToken(self::SECRET, 3600));
    }

    public function testFromTokenResolvesIdentity(): void
    {
        $token = new AuthToken(self::SECRET, 3600);
        $issuedAt = 1_700_000_000;
        $jwt = $token->issue(array('uid' => 11, 'erc' => 'audience'), $issuedAt);

        $identity = $this->makeAuthenticator()->fromToken($jwt, $issuedAt + 5);

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(11, $identity->userId);
        $this->assertSame('audience', $identity->effectiveRoleCode);
    }

    public function testFromTokenStripsBearerPrefix(): void
    {
        $token = new AuthToken(self::SECRET, 3600);
        $issuedAt = 1_700_000_000;
        $jwt = $token->issue(array('uid' => 12), $issuedAt);

        $identity = $this->makeAuthenticator()->fromToken('Bearer ' . $jwt, $issuedAt + 5);

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(12, $identity->userId);
    }

    /**
     * @dataProvider emptyOrInvalidTokenProvider
     */
    public function testFromTokenReturnsNullForMissingOrInvalid(?string $raw): void
    {
        $this->assertNull($this->makeAuthenticator()->fromToken($raw));
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function emptyOrInvalidTokenProvider(): array
    {
        return array(
            'null'        => array(null),
            'empty'       => array(''),
            'bearer only' => array('Bearer '),
            'garbage'     => array('not-a-real-token'),
        );
    }

    public function testFromSessionResolvesIdentity(): void
    {
        $identity = $this->makeAuthenticator()->fromSession(array(
            'user_id'             => 21,
            'effective_role_code' => 'staff',
            'role_codes'          => array('staff'),
        ));

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(21, $identity->userId);
        $this->assertSame('staff', $identity->effectiveRoleCode);
        $this->assertSame(array('staff'), $identity->roleCodes);
    }

    public function testFromSessionWithoutUserIdReturnsNull(): void
    {
        $this->assertNull($this->makeAuthenticator()->fromSession(array('foo' => 'bar')));
    }

    public function testFromSessionDefaultsRoleToGuest(): void
    {
        $identity = $this->makeAuthenticator()->fromSession(array('user_id' => 22));

        $this->assertInstanceOf(Identity::class, $identity);
        $this->assertSame(Identity::GUEST_ROLE, $identity->effectiveRoleCode);
    }

    /**
     * @dataProvider bearerProvider
     */
    public function testNormalizeBearer(?string $input, string $expected): void
    {
        $this->assertSame($expected, Authenticator::normalizeBearer($input));
    }

    /**
     * @return array<string, array{0: ?string, 1: string}>
     */
    public static function bearerProvider(): array
    {
        return array(
            'null'            => array(null, ''),
            'plain token'     => array('abc.def', 'abc.def'),
            'bearer prefix'   => array('Bearer abc.def', 'abc.def'),
            'lowercase bearer'=> array('bearer abc.def', 'abc.def'),
            'extra spaces'    => array('  Bearer   abc.def  ', 'abc.def'),
        );
    }
}
