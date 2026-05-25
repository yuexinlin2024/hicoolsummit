<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\AuthToken;
use App\Common\Auth\Role;
use App\Domain\User\UserTokenIssuer;
use PHPUnit\Framework\TestCase;

final class UserTokenIssuerTest extends TestCase
{
    /** @return array<string, mixed> */
    private function row(): array
    {
        return array(
            'user_id'             => 1001,
            'effective_role_code' => Role::AUDIENCE,
            'role_codes'          => array(Role::AUDIENCE),
        );
    }

    public function testReturnsEmptyTokenWhenSecretEmpty(): void
    {
        // 开发期未配置密钥 → 空 token（与鉴权中间件「无密钥=无登录态」口径一致，不阻塞主链路）
        $this->assertSame('', UserTokenIssuer::issue('', 3600, $this->row()));
    }

    public function testIssuesParsableTokenWithClaims(): void
    {
        $secret = 'unit-test-secret';
        $token = UserTokenIssuer::issue($secret, 3600, $this->row());

        $this->assertNotSame('', $token);

        $claims = (new AuthToken($secret, 3600))->parse($token);
        $this->assertIsArray($claims);
        $this->assertSame(1001, $claims['uid']);
        $this->assertSame(Role::AUDIENCE, $claims['erc']);
        $this->assertSame(array(Role::AUDIENCE), $claims['rcs']);
    }

    public function testFallsBackToDefaultTtlWhenNonPositive(): void
    {
        $secret = 'unit-test-secret';
        // ttl<=0 应回退默认有效期。issue() 内部以 time() 签发，故围绕真实签发时刻取参考点。
        $before = time();
        $token = UserTokenIssuer::issue($secret, 0, $this->row());
        $parser = new AuthToken($secret, AuthToken::DEFAULT_TTL);

        // 签发时刻仍在有效期内
        $this->assertIsArray($parser->parse($token, $before));
        // 超过默认有效期（留 10s 余量覆盖签发期间秒级跳变）后失效，证明回退到了 DEFAULT_TTL
        $this->assertNull($parser->parse($token, $before + AuthToken::DEFAULT_TTL + 10));
    }

    public function testDefaultsMissingFields(): void
    {
        $secret = 'unit-test-secret';
        $token = UserTokenIssuer::issue($secret, 3600, array());

        $claims = (new AuthToken($secret, 3600))->parse($token);
        $this->assertIsArray($claims);
        $this->assertSame(0, $claims['uid']);
        $this->assertSame('', $claims['erc']);
        $this->assertSame(array(), $claims['rcs']);
    }
}
