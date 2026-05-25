<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Domain\User\UserPresenter;
use PHPUnit\Framework\TestCase;

final class UserPresenterTest extends TestCase
{
    public function testToApiMapsColumnsToCamelCaseContract(): void
    {
        $row = array(
            'user_id'             => 1001,
            'mobile'              => '13800138000',
            'email'               => 'zhang.san@hc-cup.com',
            'real_name'           => '林越',
            'avatar_url'          => 'https://cdn/x.png',
            'organization'        => '海创汇科技',
            'position'            => '创始人',
            'bio'                 => '专注早期硬科技投资。',
            'role_codes'          => array('audience', 'guest'),
            'effective_role_code' => 'guest',
            'role_source'         => 'admin',
            'identity_tags'       => array('entrepreneur'),
            'lang'                => 'zh',
        );

        $user = UserPresenter::toApi($row);

        $this->assertSame('1001', $user['userId']);
        $this->assertSame('林越', $user['name']);
        $this->assertSame('海创汇科技', $user['company']);
        $this->assertSame('创始人', $user['title']);
        $this->assertSame('https://cdn/x.png', $user['avatar']);
        $this->assertSame(array('audience', 'guest'), $user['roleCodes']);
        $this->assertSame('guest', $user['effectiveRoleCode']);
        $this->assertSame('admin', $user['roleSource']);
        $this->assertSame(array('entrepreneur'), $user['identityTags']);
        $this->assertSame('zh', $user['lang']);
    }

    public function testToApiMasksMobileAndEmail(): void
    {
        $user = UserPresenter::toApi(array(
            'user_id' => 7,
            'mobile'  => '13800138000',
            'email'   => 'zhang.san@hc-cup.com',
        ));

        $this->assertSame('138****8000', $user['mobile']);
        $this->assertStringContainsString('***', $user['email']);
        $this->assertStringStartsWith('z', $user['email']);
        $this->assertStringEndsWith('@hc-cup.com', $user['email']);
        $this->assertStringNotContainsString('zhang.san', $user['email']);
    }

    public function testToApiDefaultsForFreshAudience(): void
    {
        // 注册后的最小行：邮箱注册、无资料、无角色来源。
        $user = UserPresenter::toApi(array(
            'user_id'             => 1002,
            'mobile'              => null,
            'email'               => 'demo@hicool.com',
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
            'role_source'         => null,
            'identity_tags'       => array(),
        ));

        $this->assertSame('', $user['mobile']);
        $this->assertSame('', $user['name']);
        $this->assertSame('', $user['company']);
        $this->assertSame('', $user['roleSource']);
        $this->assertSame(array(Role::AUDIENCE), $user['roleCodes']);
        $this->assertSame(array(), $user['identityTags']);
        $this->assertSame('zh', $user['lang']);
    }

    public function testToApiOmitsCardPublicByDefault(): void
    {
        // 默认（不传 cardPublic）：注册/登录/当前用户接口不携带 cardPublic 字段。
        $user = UserPresenter::toApi(array('user_id' => 1));

        $this->assertArrayNotHasKey('cardPublic', $user);
    }

    public function testToApiEmitsCardPublicWhenProvided(): void
    {
        // 资料接口对嘉宾携带 cardPublic（US-104）。
        $published = UserPresenter::toApi(array('user_id' => 1), true);
        $hidden = UserPresenter::toApi(array('user_id' => 1), false);

        $this->assertTrue($published['cardPublic']);
        $this->assertFalse($hidden['cardPublic']);
    }

    public function testToApiTolueratesJsonStringArrayColumns(): void
    {
        // 防御：若拿到未解码的裸行（JSON 字符串列），仍归一为数组。
        $user = UserPresenter::toApi(array(
            'user_id'       => 3,
            'role_codes'    => '["audience","exhibitor"]',
            'identity_tags' => '["media"]',
        ));

        $this->assertSame(array('audience', 'exhibitor'), $user['roleCodes']);
        $this->assertSame(array('media'), $user['identityTags']);
    }
}
