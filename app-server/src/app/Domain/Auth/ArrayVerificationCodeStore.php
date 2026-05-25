<?php

declare(strict_types=1);

namespace App\Domain\Auth;

/**
 * 验证码存储 · 进程内内存实现
 *
 * 供单元测试与开发环境使用。PHP 请求间无共享内存，跨请求持久化需另接 DB / 缓存实现
 * {@see VerificationCodeStore}；开发期依赖固定验证码旁路即可走通链路（见接口注释）。
 */
final class ArrayVerificationCodeStore implements VerificationCodeStore
{
    /** @var array<string, VerificationCode> 验证码记录：codeKey -> 记录 */
    private array $codes = array();

    /** @var array<string, int[]> 发送时间日志：sendKey -> 时间戳列表 */
    private array $sends = array();

    public function save(VerificationCode $record): void
    {
        $this->codes[$this->codeKey($record->channel, $record->account, $record->scene)] = $record;
    }

    public function find(string $channel, string $account, string $scene): ?VerificationCode
    {
        return $this->codes[$this->codeKey($channel, $account, $scene)] ?? null;
    }

    public function delete(string $channel, string $account, string $scene): void
    {
        unset($this->codes[$this->codeKey($channel, $account, $scene)]);
    }

    public function recordSend(string $channel, string $account, int $at): void
    {
        $this->sends[$this->sendKey($channel, $account)][] = $at;
    }

    public function countSendsSince(string $channel, string $account, int $since): int
    {
        $log = $this->sends[$this->sendKey($channel, $account)] ?? array();

        return count(array_filter($log, static fn (int $t): bool => $t >= $since));
    }

    private function codeKey(string $channel, string $account, string $scene): string
    {
        return $scene . ':' . $channel . ':' . $account;
    }

    private function sendKey(string $channel, string $account): string
    {
        return $channel . ':' . $account;
    }
}
