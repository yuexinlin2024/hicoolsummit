<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Util\Mask;
use PHPUnit\Framework\TestCase;

final class MaskTest extends TestCase
{
    public function testMobileStandardChinaNumber(): void
    {
        $this->assertSame('138****8000', Mask::mobile('13800138000'));
    }

    public function testMobileStripsSeparatorsBeforeMasking(): void
    {
        $this->assertSame('138****8000', Mask::mobile('138-0013-8000'));
    }

    public function testMobileKeepsPlusPrefix(): void
    {
        $masked = Mask::mobile('+8613800138000');

        $this->assertStringStartsWith('+', $masked);
        $this->assertStringEndsWith('8000', $masked);
        $this->assertStringContainsString('*', $masked);
    }

    public function testMobileShortNumber(): void
    {
        // 6 位：保留首 1 + 末 2，中间掩盖
        $this->assertSame('1***56', Mask::mobile('123456'));
    }

    public function testMobileVeryShortNumber(): void
    {
        // <=4 位：仅保留末位
        $this->assertSame('***4', Mask::mobile('1234'));
    }

    public function testMobileEmptyReturnsEmpty(): void
    {
        $this->assertSame('', Mask::mobile(''));
        $this->assertSame('', Mask::mobile(null));
    }

    public function testEmailStandard(): void
    {
        $this->assertSame('z********@hc-cup.com', Mask::email('zhang.san@hc-cup.com'));
    }

    public function testEmailSingleCharLocal(): void
    {
        $this->assertSame('a***@x.com', Mask::email('a@x.com'));
    }

    public function testEmailEmptyReturnsEmpty(): void
    {
        $this->assertSame('', Mask::email(''));
        $this->assertSame('', Mask::email(null));
    }

    public function testEmailInvalidIsFullyMasked(): void
    {
        $this->assertSame('***', Mask::email('not-an-email'));
        $this->assertSame('***', Mask::email('@nolocal.com'));
    }

    public function testEmailMaskLengthMatchesLocalPart(): void
    {
        // 本地名 "ab" -> 首字符 + 1 个 *
        $this->assertSame('a*@x.com', Mask::email('ab@x.com'));
    }
}
