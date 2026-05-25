<?php

declare(strict_types=1);

namespace App\Common\Adapter;

/**
 * 第三方适配层统一返回值（不可变值对象）
 *
 * 所有适配器方法【一律返回本对象、绝不抛异常】，以保证「不阻塞主链路」（AC#2）：
 *  - ok       ：主链路是否可继续（成功或可降级继续 = true；调用异常 = false）；
 *  - degraded ：是否为降级结果（第三方未启用/未配置 → 返回 Mock 数据时为 true）；
 *  - data     ：业务数据载荷（降级时为 Mock 兜底数据）；
 *  - message  ：人类可读说明（降级原因 / 异常摘要）。
 *
 * 调用方据此决策：ok=true 即可继续（degraded 时知晓数据为兜底）；
 * ok=false 表示调用确实失败，调用方再按业务决定提示或重试，但适配层本身不抛出。
 */
final class AdapterResult
{
    /**
     * @param array<string, mixed> $data
     */
    private function __construct(
        public readonly bool $ok,
        public readonly bool $degraded,
        public readonly array $data,
        public readonly string $message
    ) {
    }

    /**
     * 真实成功（第三方已接入并正常返回）。
     *
     * @param array<string, mixed> $data
     */
    public static function success(array $data = array(), string $message = ''): self
    {
        return new self(true, false, $data, $message);
    }

    /**
     * 降级成功（第三方未启用/未配置，返回 Mock 兜底数据；主链路继续）。
     *
     * @param array<string, mixed> $data
     */
    public static function degraded(string $message, array $data = array()): self
    {
        return new self(true, true, $data, $message);
    }

    /**
     * 调用失败（已记录异常，不抛出；由调用方按业务决定后续）。
     *
     * @param array<string, mixed> $data
     */
    public static function failure(string $message, array $data = array()): self
    {
        return new self(false, false, $data, $message);
    }

    /**
     * 序列化为数组（便于接口出参 / 日志）。
     *
     * @return array{ok: bool, degraded: bool, data: array<string, mixed>, message: string}
     */
    public function toArray(): array
    {
        return array(
            'ok'       => $this->ok,
            'degraded' => $this->degraded,
            'data'     => $this->data,
            'message'  => $this->message,
        );
    }
}
