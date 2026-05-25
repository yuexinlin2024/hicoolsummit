<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Util\AccountFormat;
use PHPUnit\Framework\TestCase;

final class AccountFormatTest extends TestCase
{
    public function testIsMobileAcceptsPlainAndInternational(): void
    {
        $this->assertTrue(AccountFormat::isMobile('13800138000'));
        $this->assertTrue(AccountFormat::isMobile('+8613800138000'));
        $this->assertTrue(AccountFormat::isMobile(' 13800138000 ')); // 去空白
    }

    public function testIsMobileRejectsBadInput(): void
    {
        $this->assertFalse(AccountFormat::isMobile(''));
        $this->assertFalse(AccountFormat::isMobile('12345'));            // 过短
        $this->assertFalse(AccountFormat::isMobile('1380013800013800')); // 过长
        $this->assertFalse(AccountFormat::isMobile('138-0013-8000'));    // 含非法字符
        $this->assertFalse(AccountFormat::isMobile('demo@hicool.com'));
    }

    public function testIsEmail(): void
    {
        $this->assertTrue(AccountFormat::isEmail('demo@hicool.com'));
        $this->assertTrue(AccountFormat::isEmail(' demo@hicool.com '));
        $this->assertFalse(AccountFormat::isEmail('demo@'));
        $this->assertFalse(AccountFormat::isEmail('demo'));
        $this->assertFalse(AccountFormat::isEmail(''));
    }

    public function testMatchesByChannel(): void
    {
        $this->assertTrue(AccountFormat::matches('mobile', '13800138000'));
        $this->assertTrue(AccountFormat::matches('email', 'demo@hicool.com'));
        $this->assertTrue(AccountFormat::matches('EMAIL', 'demo@hicool.com')); // 大小写不敏感

        // 渠道与账号不匹配
        $this->assertFalse(AccountFormat::matches('mobile', 'demo@hicool.com'));
        $this->assertFalse(AccountFormat::matches('email', '13800138000'));
        // 未知渠道一律 false
        $this->assertFalse(AccountFormat::matches('wechat', '13800138000'));
    }
}
