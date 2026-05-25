<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 票务域仓储契约（hc_ticket_type / hc_ticket_instance / hc_user_ticket_relation）
 *
 * 与活动 / 用户域仓储同口径：契约层只承诺「能否查到」与「行形态」，怎么连库由实现
 * （{@see \App\Model\TicketModel}）负责，业务层（{@see \App\Domain\Activity\SignupService}）以内存替身可单测。
 *
 * 本契约承载：购票校验（US-032）、票种配置读取与第三方票种映射兜底（US-038）、
 * 我的门票多票列表（US-039）、集章记录 / 礼品兑换核验发放（US-040）；
 * 均在同一仓储扩方法，不另起接口（票务域 hc_stamp_record / hc_gift_redeem 同属本仓储）。
 */
interface TicketRepository
{
    /**
     * 当前用户是否【已购票】（持有至少一张绑定中的门票实例）。
     *
     * 口径：hc_user_ticket_relation 存在 user_id=$userId 且 bind_status='bound' 的记录即视为已购票
     * （报名链路 §3.3 / US-033：未购票引导购票、已购票直接报名）。非正 id 一律 false。
     *
     * @param int $userId 当前用户 id（<=0 视为游客，返回 false）
     */
    public function hasBoundTicket(int $userId): bool;

    /**
     * 已启用票种列表（US-038 票种配置；购票页 US-037 / 我的门票 US-041 消费）。
     *
     * 口径：hc_ticket_type 中 enabled=1，按 sort_order、ticket_type_id 升序；可翻译列
     * （name/description/benefit）与主题色列（theme_colors）在实现边界解码为 PHP 数组，
     * 上层（{@see TicketTypePresenter}）始终拿到数组形态。
     *
     * @return array<int, array<string, mixed>> 票种行（JSON 列已解码）
     */
    public function listEnabledTicketTypes(): array;

    /**
     * 按第三方票种编码查票种（US-038 第三方映射兜底）。
     *
     * 命中返回票种行（JSON 列已解码）；未映射返回 null（调用方走默认票面并记录异常映射）。
     * 不限定 enabled（同步来源可能含停用票种，映射判定仅看编码是否存在）。
     *
     * @param string $supplierCode 第三方/供应商票种编码（hc_ticket_type.supplier_ticket_code）
     * @return array<string, mixed>|null 命中票种行，未映射为 null
     */
    public function findTicketTypeBySupplierCode(string $supplierCode): ?array;

    /**
     * 当前用户名下【全部门票实例】（US-039「我的门票」多票模型）。
     *
     * 口径：取 hc_user_ticket_relation 中 user_id=$userId 且 bind_status='bound' 的全部持票关系，
     * 关联 hc_ticket_instance（逐张实例，不以票种去重）与 hc_ticket_type（票面/权益/名称来源）。
     * 每行 = 门票实例列（ticket_no/holder_name/qr_code/start_at/end_at/status …）+ 嵌套 `ticket_type`
     * （关联票种行，JSON 列 name/description/benefit/theme_colors 已解码为 PHP 数组）。
     * 票种缺失（脏数据）时 `ticket_type` 为空数组（上层 presenter 降级输出，不崩）。
     * 排序（进行中/有效优先、再按开始时间）由上层 {@see MyTicketService} 负责，本契约不约束返回顺序。
     * 非正 id 一律返回空数组。
     *
     * @param int $userId 当前用户 id（<=0 视为游客，返回空数组）
     * @return array<int, array<string, mixed>> 门票实例行（含嵌套 ticket_type，JSON 列已解码）
     */
    public function listUserTickets(int $userId): array;

    // ───────────────────────── 集章 / 礼品（US-040） ─────────────────────────

    /**
     * 当前用户的展台集章记录（US-040 集章进度 / 礼品核验「打卡记录」）。
     *
     * 口径：hc_stamp_record 中 user_id=$userId 的全部记录，按 stamped_at 升序；
     * booth_name（JSON {zh,en}）在实现边界解码为 PHP 数组，上层始终拿数组形态。
     * 每行含 booth_id / booth_name（数组）/ stamped_at。非正 id 返回空数组。
     *
     * @param int $userId 当前用户 id（<=0 → 空数组）
     * @return array<int, array<string, mixed>> 集章记录行（booth_name 已解码）
     */
    public function listStampRecords(int $userId): array;

    /**
     * 展台打卡（每个展台仅可打卡一次，US-040）。
     *
     * 口径：hc_stamp_record 唯一键 (user_id, booth_id)。已存在同 (user_id, booth_id) 记录则不重复写入、
     * 返回 false（幂等）；新写入返回 true。booth_name 为名称快照（{zh,en}，实现边界编码为 JSON）。
     *
     * @param int                          $userId    当前用户 id（<=0 → false）
     * @param string                       $boothId   展台标识（空串 → false）
     * @param array{zh: string, en: string} $boothName 展台名称快照
     * @return bool 新打卡成功为 true；已打卡过（每展台仅一次）为 false
     */
    public function addStampRecord(int $userId, string $boothId, array $boothName): bool;

    /**
     * 当前用户的礼品兑换记录（US-040；一用户一条，hc_gift_redeem.user_id UNIQUE）。
     *
     * 命中返回兑换行（redeem_id/redeem_code/redeem_qr/collected_count/total_count/delivered/delivered_at …）；
     * 未生成返回 null。非正 id 返回 null。
     *
     * @param int $userId 当前用户 id（<=0 → null）
     * @return array<string, mixed>|null
     */
    public function findGiftRedeem(int $userId): ?array;

    /**
     * 生成礼品兑换记录（集齐时调用，US-040「集齐生成兑换码+二维码」）。
     *
     * 写入 hc_gift_redeem（status=generated、delivered=0）并回查返回完整行（含自增 redeem_id 与默认时间戳）。
     * 调用方应先 {@see findGiftRedeem} 确认未生成（user_id UNIQUE 防重复）。
     *
     * @param int    $userId     用户 id
     * @param string $redeemCode 兑换码（唯一，供核验扫描/输入查询）
     * @param string $redeemQr   兑换码二维码内容（约定 = 兑换码）
     * @param int    $collected  生成时已集章数快照
     * @param int    $total      生成时应集章总数快照
     * @return array<string, mixed> 兑换行（已回查）
     */
    public function createGiftRedeem(int $userId, string $redeemCode, string $redeemQr, int $collected, int $total): array;

    /**
     * 按兑换码查兑换记录（US-040 礼品核验：工作人员扫描/输入兑换码查询）。
     *
     * 命中返回兑换行；无效兑换码（空 / 查无）返回 null（调用方提示「兑换码无效」）。
     *
     * @param string $redeemCode 兑换码
     * @return array<string, mixed>|null
     */
    public function findGiftRedeemByCode(string $redeemCode): ?array;

    /**
     * 标记礼品已发放（US-040「确认发放记录时间与状态」+ 防重复发放）。
     *
     * 口径：仅当 redeem_id 命中【且 delivered=0】才置 delivered=1 / status=delivered / 记录发放时间与工作人员；
     * 已发放（或 redeem_id 非法）返回 false（DB 层防重，与服务层校验双保险）。
     *
     * @param int $redeemId    兑换记录主键（<=0 → false）
     * @param int $staffUserId 发放工作人员 user_id（<=0 记为 null）
     * @return bool 本次成功置为已发放为 true；已发放 / 非法为 false
     */
    public function markGiftDelivered(int $redeemId, int $staffUserId): bool;

    /**
     * 用户展示信息（US-040 礼品核验返回「用户」姓名 + 身份徽标来源）。
     *
     * 口径：hc_user 中 user_id=$userId 一行，至少含 real_name / effective_role_code（供徽标映射）。
     * 不存在 / 非正 id 返回 null。
     *
     * @param int $userId 用户 id（<=0 → null）
     * @return array<string, mixed>|null
     */
    public function findUserBrief(int $userId): ?array;
}
