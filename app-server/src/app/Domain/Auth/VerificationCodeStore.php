<?php

declare(strict_types=1);

namespace App\Domain\Auth;

/**
 * 验证码存储契约
 *
 * 抽象「验证码记录读写 + 发送频率统计」，使 {@see VerificationCodeService} 与具体存储解耦、可测。
 *
 * 实现说明：
 *  - {@see ArrayVerificationCodeStore}：进程内内存实现，供单元测试与（配合开发期固定验证码的）开发环境使用。
 *  - 生产需跨请求持久化（PHP 无共享内存）：应另接 DB / 缓存（如 Redis）实现本契约后在 DI 替换；
 *    开发期则依赖 app.auth.verification.fixed_code 固定验证码旁路，无需持久化即可走通发码→校验链路。
 *
 * 键约定：验证码记录按 (channel, account, scene) 唯一；发送频率日志按 (channel, account) 统计（跨场景）。
 */
interface VerificationCodeStore
{
    /** 保存（覆盖）一条验证码记录。 */
    public function save(VerificationCode $record): void;

    /** 按 渠道 + 账号 + 场景 读取验证码记录，不存在返回 null。 */
    public function find(string $channel, string $account, string $scene): ?VerificationCode;

    /** 删除验证码记录（校验成功 / 过期时一次性消费）。 */
    public function delete(string $channel, string $account, string $scene): void;

    /** 记录一次发送时间戳（用于窗口频率统计，与是否消费无关）。 */
    public function recordSend(string $channel, string $account, int $at): void;

    /** 统计 since（含）之后的发送次数。 */
    public function countSendsSince(string $channel, string $account, int $since): int;
}
