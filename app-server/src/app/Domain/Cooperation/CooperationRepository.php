<?php

declare(strict_types=1);

namespace App\Domain\Cooperation;

/**
 * 合作域仓储契约（hc_cooperation_application 写 / hc_cooperation_entry_config 读 · US-064）
 *
 * 抽象合作页四类申请（成为展商 / 项目路演 / 新产品 / 赞助商 US-066/067）的统一提交落库，
 * 以及合作入口页（cooperation.html US-065）4 入口配置的只读读取，使业务规则
 * （{@see CooperationService} 的类型校验 / payload 归一 / 联系字段提取）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\CooperationModel}（NotORM/MySQL），经 DI 单例 `cooperationRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryCooperationRepository）。
 *
 * 行数据约定（与 hc_cooperation_application / hc_cooperation_entry_config 列对齐，沿用
 * {@see \App\Domain\Social\IntentionRepository} 单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键；
 *  - 多语言列（入口配置 title/subtitle/help_text、申请 content_payload）在【契约层一律 PHP 数组】，
 *    JSON 编解码只在 Model 边界完成（同 UserModel/ExhibitorModel）；
 *  - 提交者联系信息（contact_*）为用户录入【单语言】纯文本（VARCHAR），不做多语言包裹。
 */
interface CooperationRepository
{
    /**
     * 读取合作入口页可见配置（visible=1，按 sort_order 升序）。
     *
     * 可见性过滤与排序为查询关注点，由仓储承担（同 ExhibitorRepository::listVisible 口径）；
     * 上层 {@see CooperationService} 只负责序列化为前端契约。
     *
     * @return array<int, array<string, mixed>> hc_cooperation_entry_config 行（JSON 列已解码为数组）
     */
    public function listVisibleEntries(): array;

    /**
     * 落一条合作申请记录（进后台处理池，audit_status=pending）。
     *
     * 接口只负责持久化，业务校验由 {@see CooperationService} 前置完成；同一用户可多次提交
     * （无业务唯一键、不去重，对应 AC#3），调用方仅需确认未抛出。
     *
     * @param array<string, mixed> $attributes 以 hc_cooperation_application 列名为键的待写入字段
     * @return array<string, mixed> 持久化后的行（best-effort；调用方不依赖自增 id）
     */
    public function createApplication(array $attributes): array;
}
