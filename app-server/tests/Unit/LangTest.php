<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\I18n\Lang;
use PHPUnit\Framework\TestCase;

final class LangTest extends TestCase
{
    public function testMakeBuildsStructure(): void
    {
        $this->assertSame(array('zh' => '你好', 'en' => 'Hello'), Lang::make('你好', 'Hello'));
        $this->assertSame(array('zh' => '仅中文', 'en' => ''), Lang::make('仅中文'));
    }

    public function testPickReturnsRequestedLanguage(): void
    {
        $field = Lang::make('你好', 'Hello');

        $this->assertSame('你好', Lang::pick($field, 'zh'));
        $this->assertSame('Hello', Lang::pick($field, 'en'));
    }

    public function testPickFallsBackToZhWhenTargetEmpty(): void
    {
        $field = Lang::make('只有中文');

        $this->assertSame('只有中文', Lang::pick($field, 'en'));
    }

    public function testPickFallsBackToAnyNonEmptyWhenZhMissing(): void
    {
        $field = array('zh' => '', 'en' => 'English only');

        $this->assertSame('English only', Lang::pick($field, 'zh'));
    }

    public function testPickFromJsonString(): void
    {
        $json = json_encode(array('zh' => '中文', 'en' => 'EN'), JSON_UNESCAPED_UNICODE);

        $this->assertSame('中文', Lang::pick($json, 'zh'));
        $this->assertSame('EN', Lang::pick($json, 'en'));
    }

    public function testPickFromScalarTreatsAsZh(): void
    {
        $this->assertSame('纯文本', Lang::pick('纯文本', 'en'));
    }

    public function testPickFromNullReturnsEmptyString(): void
    {
        $this->assertSame('', Lang::pick(null, 'zh'));
    }

    public function testNormalizeVariants(): void
    {
        $this->assertSame(array('zh' => 'a', 'en' => 'b'), Lang::normalize(array('zh' => 'a', 'en' => 'b')));
        $this->assertSame(array('zh' => 's', 'en' => ''), Lang::normalize('s'));
        $this->assertSame(array('zh' => '', 'en' => ''), Lang::normalize(null));
        $this->assertSame(array('zh' => '1', 'en' => ''), Lang::normalize(1));
    }

    public function testNormalizeJsonString(): void
    {
        $json = json_encode(array('zh' => '甲', 'en' => 'A'), JSON_UNESCAPED_UNICODE);

        $this->assertSame(array('zh' => '甲', 'en' => 'A'), Lang::normalize($json));
    }

    public function testNormalizePlainStringIsNotMisreadAsJson(): void
    {
        // 不以 { 开头的普通字符串应整体作为 zh，而非尝试 JSON 解码
        $this->assertSame(array('zh' => 'hello world', 'en' => ''), Lang::normalize('hello world'));
    }

    public function testSerializeRowReducesSelectedFields(): void
    {
        $row = array(
            'id'    => 1,
            'name'  => Lang::make('峰会', 'Summit'),
            'intro' => Lang::make('简介', 'Intro'),
            'count' => 10,
        );

        $serialized = Lang::serializeRow($row, array('name', 'intro', 'missing'), 'en');

        $this->assertSame(1, $serialized['id']);
        $this->assertSame('Summit', $serialized['name']);
        $this->assertSame('Intro', $serialized['intro']);
        $this->assertSame(10, $serialized['count']);
        $this->assertArrayNotHasKey('missing', $serialized);
    }

    public function testDefaultLangIsZh(): void
    {
        $this->assertSame('中文', Lang::pick(Lang::make('中文', 'EN')));
    }
}
