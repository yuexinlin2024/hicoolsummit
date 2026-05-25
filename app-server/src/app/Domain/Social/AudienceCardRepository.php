<?php

declare(strict_types=1);

namespace App\Domain\Social;

/**
 * 名片配置仓储契约（hc_audience_card · 一账号一名片）
 *
 * 抽象「名片可见性 / 联系开关」控制位的读写，使业务规则（{@see \App\Domain\User\ProfileService}
 * 的嘉宾「公开我的名片」开关等）与具体存储解耦、可测：
 *  - 生产实现 {@see \App\Model\AudienceCardModel}（NotORM/MySQL），经 DI 单例 `audienceCardRepository` 注入；
 *  - 测试用进程内 in-memory 实现（tests/Support/InMemoryAudienceCardRepository）。
 *
 * 行数据约定（与 hc_audience_card 列对齐，沿用 {@see \App\Domain\User\UserRepository} 单一形态口径）：
 *  - 关联数组以【数据库列名（snake_case）】为键：card_id / user_id / identity_tags / card_status /
 *    publish_status / public_email / allow_message / allow_contact / card_visibility_scope /
 *    created_at / updated_at。
 *  - 数组型列（identity_tags）在契约层一律为 PHP 数组（JSON 编解码只在 Model 边界完成）。
 *  - publish_status 在 DB 为 TINYINT（1=公开 / 0=不公开），契约层读出仍为该整数（由消费方按需归一为 bool）。
 *
 * US-104 消费 publish_status 读写；US-048 起复用本契约读取名片交换状态（hc_card_exchange_request）
 * 与联系方式授权（hc_contact_access）等控制位，供名片读取派生嘉宾交换态与「同意后」完整联系方式。
 */
interface AudienceCardRepository
{
    /**
     * 按用户 id 查找名片配置行。
     *
     * @param int $userId 名片归属用户 id（hc_user.user_id）
     * @return array<string, mixed>|null 命中返回完整行（identity_tags 已解码为数组），未命中返回 null
     */
    public function findByUserId(int $userId): ?array;

    /**
     * 设置「公开我的名片」发布开关并持久化（upsert：无名片行则创建，已存在则更新）。
     *
     * 仅写入 publish_status，其余控制位保持表默认 / 既有值不变；返回写入后的完整名片行。
     *
     * @param int  $userId  名片归属用户 id（hc_user.user_id）
     * @param bool $publish true=公开 / false=不公开
     * @return array<string, mixed> upsert 后的完整名片行
     */
    public function setPublishStatus(int $userId, bool $publish): array;

    /**
     * 申请人 → 目标嘉宾的【最新】名片交换状态（hc_card_exchange_request）。
     *
     * 按发起时间倒序取最近一条申请的 status（pending/agreed/rejected/withdrawn），供嘉宾名片读取
     * 派生交换态（US-048）；无任何记录返回 null（前端归一为 none 态）。
     *
     * @param int $applicantUserId 申请人（当前查看者）用户 id
     * @param int $targetUserId    目标嘉宾用户 id
     * @return string|null 最近一条申请状态；无记录返回 null
     */
    public function latestExchangeStatus(int $applicantUserId, int $targetUserId): ?string;

    /**
     * 查看者是否已获有效授权查看目标嘉宾的完整联系方式（hc_contact_access，status=active）。
     *
     * 名片交换「同意」后生成长期授权（US-050 写入），名片读取据此决定是否下发完整联系方式（US-048）。
     *
     * @param int $speakerUserId 被查看联系方式的嘉宾用户 id
     * @param int $viewerUserId  获授权的查看者用户 id
     * @return bool 存在有效授权返回 true
     */
    public function hasActiveContactAccess(int $speakerUserId, int $viewerUserId): bool;

    /**
     * 按主键查找一条名片交换申请（hc_card_exchange_request）。
     *
     * 供嘉宾处理（同意/拒绝）时按 request_id 定位申请并校验归属（US-050）。
     *
     * @param int $requestId 申请主键 request_id
     * @return array<string, mixed>|null 命中返回完整行（含 applicant_user_id/target_user_id/status），未命中返回 null
     */
    public function findExchangeRequest(int $requestId): ?array;

    /**
     * 申请人 → 目标嘉宾的【最近一条】名片交换申请完整行（按发起时间、主键倒序）。
     *
     * 供发起（判重/再次发起）与撤回（定位待处理申请）使用；同对允许撤回/拒绝后再次发起，
     * 故取最近一条而非唯一约束（US-050）。{@see latestExchangeStatus} 即取本行 status。
     *
     * @param int $applicantUserId 申请人用户 id
     * @param int $targetUserId    目标嘉宾用户 id
     * @return array<string, mixed>|null 命中返回完整行，无记录返回 null
     */
    public function findLatestExchangeRequest(int $applicantUserId, int $targetUserId): ?array;

    /**
     * 创建一条待处理（pending）名片交换申请并返回持久化后的完整行（含生成的 request_id）。
     *
     * @param int         $applicantUserId 申请人用户 id
     * @param int         $targetUserId    目标嘉宾用户 id
     * @param string|null $applyMessage    申请留言（可空）
     * @return array<string, mixed> 完整行（status=pending）
     */
    public function createExchangeRequest(int $applicantUserId, int $targetUserId, ?string $applyMessage): array;

    /**
     * 更新一条名片交换申请的状态并回写处理时间/处理人，返回更新后的完整行。
     *
     * 用于撤回（withdrawn，处理人=申请人）/同意（agreed）/拒绝（rejected，处理人=目标嘉宾）。
     *
     * @param int      $requestId   申请主键 request_id
     * @param string   $status      新状态：agreed | rejected | withdrawn
     * @param int|null $processedBy 处理人用户 id（可空）
     * @return array<string, mixed> 更新后的完整行
     */
    public function updateExchangeStatus(int $requestId, string $status, ?int $processedBy): array;

    /**
     * 生成/激活联系方式长期授权（hc_contact_access，upsert：uniq(speaker,viewer)）。
     *
     * 名片交换「同意」后调用：speaker=被申请嘉宾，viewer=申请人；已存在（含已撤销）则置回 active
     * 并更新来源申请 id。授权后名片读取（US-048）即下发嘉宾完整联系方式。
     *
     * @param int $speakerUserId 被查看联系方式的嘉宾用户 id
     * @param int $viewerUserId  获授权的查看者（申请人）用户 id
     * @param int $requestId     授权来源的名片交换申请 id
     * @return array<string, mixed> upsert 后的授权行（status=active）
     */
    public function grantContactAccess(int $speakerUserId, int $viewerUserId, int $requestId): array;
}
