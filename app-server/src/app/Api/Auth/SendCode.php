<?php

declare(strict_types=1);

namespace App\Api\Auth;

use App\Common\BaseApi;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\Util\AccountFormat;
use App\Domain\Auth\VerificationCodeService;

use function PhalApi\DI;

/**
 * 发送验证码接口（含人机滑动验证）
 *
 * service=App.Auth_SendCode.send → \App\Api\Auth\SendCode::send（前端 service：POST /auth/send-code）
 *
 * 主链路（AC）：
 *  1. 发码前经滑动验证适配层校验票据，未通过不发码（Mock 兜底开发期默认放行）；
 *  2. 频率限制（重发间隔 + 窗口次数上限）后生成并存储验证码，超限返回明确错误码 429；
 *  3. 经短信 / 邮件适配层投递（Mock 兜底，开发期可配置固定验证码，不阻塞主链路）。
 *
 * 公开接口（无需登录），返回 {sent: true}。
 */
class SendCode extends BaseApi
{
    /** 验证码内容文案（{code} 占位由 deliver 替换）。 */
    private const SMS_TEMPLATE   = '【HICOOL】您的验证码为 %s，5 分钟内有效，请勿泄露。';
    private const MAIL_SUBJECT   = 'HICOOL 2026 全球创业者峰会 · 验证码';
    private const MAIL_TEMPLATE  = '您的验证码为 %s，5 分钟内有效，请勿泄露。';

    /**
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array(
            'send' => array(
                'channel' => array(
                    'name'    => 'channel',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '发码渠道：mobile | email',
                ),
                'account' => array(
                    'name'    => 'account',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '手机号或邮箱',
                ),
                'scene' => array(
                    'name'    => 'scene',
                    'type'    => 'string',
                    'require' => true,
                    'desc'    => '场景：login | register',
                ),
                'captchaToken' => array(
                    'name'    => 'captchaToken',
                    'type'    => 'string',
                    'default' => '',
                    'desc'    => '人机滑动验证票据（发码前置）',
                ),
            ),
        );
    }

    /**
     * 发送验证码。
     *
     * @return array{sent: bool}
     * @throws BizException 渠道/场景/账号非法（400）、滑动验证未通过（CAPTCHA_FAILED）、频率超限（429）
     */
    public function send(): array
    {
        $channel = $this->normalizeChannel((string) $this->channel);
        $scene   = $this->normalizeScene((string) $this->scene);
        $account = trim((string) $this->account);

        if (!AccountFormat::matches($channel, $account)) {
            throw new BizException(
                $channel === 'email' ? '邮箱格式不正确' : '手机号格式不正确',
                Code::BAD_REQUEST
            );
        }

        // 1) 发码前校验人机滑动验证（走适配层；Mock 兜底开发期默认放行）
        $captcha = DI()->thirdParty->captcha()->verify((string) $this->captchaToken);
        if (!$captcha->ok || empty($captcha->data['passed'])) {
            throw new BizException('请先完成滑动验证', Code::CAPTCHA_FAILED);
        }

        // 2) 频率限制 + 生成并存储验证码
        $service = VerificationCodeService::fromConfig(
            DI()->verificationCodeStore,
            (array) DI()->config->get('app.auth.verification', array())
        );
        $record = $service->issue($channel, $account, $scene);

        // 3) 经短信 / 邮件适配层投递（Mock 兜底，不阻塞主链路）
        $this->deliver($channel, $account, $record->code, $scene);

        return array('sent' => true);
    }

    /** 经短信 / 邮件适配层投递验证码。 */
    private function deliver(string $channel, string $account, string $code, string $scene): void
    {
        $messaging = DI()->thirdParty->messaging();

        if ($channel === 'email') {
            $messaging->sendEmail($account, self::MAIL_SUBJECT, sprintf(self::MAIL_TEMPLATE, $code));

            return;
        }

        $messaging->sendSms(
            $account,
            sprintf(self::SMS_TEMPLATE, $code),
            array('code' => $code, 'scene' => $scene)
        );
    }

    private function normalizeChannel(string $raw): string
    {
        $channel = strtolower(trim($raw));
        if (!in_array($channel, array('mobile', 'email'), true)) {
            throw new BizException('不支持的发码渠道', Code::BAD_REQUEST);
        }

        return $channel;
    }

    private function normalizeScene(string $raw): string
    {
        $scene = strtolower(trim($raw));
        if (!in_array($scene, array('login', 'register'), true)) {
            throw new BizException('不支持的发码场景', Code::BAD_REQUEST);
        }

        return $scene;
    }
}
