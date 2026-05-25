<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 交流意向仓储契约（hc_intention · 写入处理池）
 *
 * 抽象交流意向（chat-detail 表单 US-054 提交，非聊天、非会话）的落库，使业务规则
 * （{@see IntentionService} 的目标 / 提交人 / 留言 / 交流目的校验）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\IntentionModel}（NotORM/MySQL），经 DI 单例 `intentionRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryIntentionRepository）。
 *
 * 行数据约定（与 hc_intention 列对齐，沿用 {@see \App\Domain\User\UserRepository} 单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键：target_type / target_id / intention_type /
 *    submitter_user_id / submitter_name / submitter_company / submitter_title / submitter_email /
 *    submitter_mobile / message / purpose / process_status。
 *  - 提交者信息为用户录入【单语言】纯文本（VARCHAR），不做多语言包裹。
 */
interface IntentionRepository
{
    /**
     * 落一条交流意向记录（进后台处理池，process_status=pending）。
     *
     * 接口只负责持久化，业务校验由 {@see IntentionService} 前置完成；调用方仅需确认未抛出。
     *
     * @param array<string, mixed> $attributes 以 hc_intention 列名为键的待写入字段
     * @return array<string, mixed> 持久化后的行（best-effort；调用方不依赖自增 id）
     */
    public function create(array $attributes): array;
}
