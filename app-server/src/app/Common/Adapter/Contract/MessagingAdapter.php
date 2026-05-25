<?php

declare(strict_types=1);

namespace App\Common\Adapter\Contract;

use App\Common\Adapter\AdapterResult;

/**
 * 短信 / 邮件适配器契约
 *
 * 兜底规则（未启用 / 未配置）：返回 degraded 结果（视作「已投递到 Mock 通道」），
 * 验证码 / 通知类业务在开发期仍可走本地约定（如固定验证码），不阻塞注册 / 登录主链路。
 */
interface MessagingAdapter
{
    /**
     * 发送短信。
     *
     * @param array<string, mixed> $params 模板参数（验证码等）
     * @return AdapterResult data: {mobile, message_id, ...}
     */
    public function sendSms(string $mobile, string $content, array $params = array()): AdapterResult;

    /**
     * 发送邮件。
     *
     * @return AdapterResult data: {to, message_id, ...}
     */
    public function sendEmail(string $to, string $subject, string $content): AdapterResult;
}
