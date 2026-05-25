<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\BaseApi;
use App\Common\Exception\BizException;
use App\Domain\User\AccountService;

use function PhalApi\DI;

/**
 * 语言偏好设置接口
 *
 * service=App.Auth_Language.set → \App\Api\Auth\Language::set（前端 service：POST /auth/language）
 *
 * 主链路（AC#2）：设置语言偏好（zh / en）并持久化至 hc_user.lang（业务规则下沉 {@see AccountService}）；
 * 返回 {lang} 与前端契约一致。支持语言集合取自 config app.i18n.supported（默认 zh/en），非法语言 → 400。
 *
 * 受限接口（loginRequired()=true）：未携带有效登录态由 {@see BaseApi::userCheck()} 抛 401。
 */
class Language extends BaseApi
{
    protected function loginRequired(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array(
            'set' => array(
                'lang' => array(
                    'name'    => 'lang',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '语言偏好：zh | en',
                ),
            ),
        );
    }

    /**
     * 设置并持久化语言偏好。
     *
     * @return array{lang: string}
     * @throws BizException 语言非法（400）、未登录 / 账号不存在（401）
     */
    public function set(): array
    {
        $supported = (array) DI()->config->get('app.i18n.supported', array('zh', 'en'));
        $service = new AccountService(DI()->userRepository, $supported);

        $row = $service->setLanguage($this->currentUserId(), (string) $this->lang);

        return array('lang' => (string) ($row['lang'] ?? 'zh'));
    }
}
