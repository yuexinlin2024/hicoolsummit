<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 票务域【后台管理】仓储契约（hc_ticket_type 配置写 + hc_ticket_supplier_map 供应商映射 · US-106）
 *
 * 与 C 端读仓储 {@see TicketRepository}（{@see \App\Model\TicketModel}）分工（沿用 US-105 配置域
 * ConfigRepository vs ActivityRepository 的「读同表、不同职责」拆法）：
 *  - TicketRepository（C 端读）只读【已启用】票种（listEnabledTicketTypes，按 enabled=1 过滤），
 *    供购票页 US-037 / 我的门票 US-041 / 票面映射兜底 US-038；
 *  - TicketAdminRepository（后台写）提供【全量】票种列表（含停用，供运营管理）与增改 / 启停，
 *    以及供应商内部标识 ↔ 票种的映射注册与【异常映射记录】查询，供 admin 票种配置（US-087）。
 *  两者读 / 写同一张 hc_ticket_type、职责不同，各自独立 Model + DI 闭包，互不耦合。
 *
 * 行形态约定（与活动 / 配置域对称）：契约层只承诺关联数组、列名 snake_case、JSON 列
 * （name/description/benefit/theme_colors）已解码为 PHP 数组；写入「行属性」时可翻译字段以
 * 【PHP 数组】传入、其余标量原样，JSON 编解码只在实现（{@see \App\Model\TicketAdminModel}）边界完成。
 * 业务 / 服务层永远只摆弄 PHP 数组，便于以内存替身单测。
 *
 * ⚠️ 票种【无硬删除】：门票实例（hc_ticket_instance）关联票种，删除会破坏已售门票；故仅提供启停
 *    （enabled 0/1），与后台菜单 {@see \App\Domain\Admin\AdminMenu::TICKET} 仅含 view/save（无 delete）一致。
 */
interface TicketAdminRepository
{
    // ───────────────────────── 票种（hc_ticket_type） ─────────────────────────

    /**
     * 全部票种（含停用，按 sort_order、ticket_type_id 升序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 票种行（JSON 列 name/description/benefit/theme_colors 已解码）
     */
    public function listTicketTypes(): array;

    /**
     * 单个票种行（供更新 / 启停前存在性校验、供应商映射目标校验）。
     *
     * @param int $ticketTypeId 票种 id（非正值视作不存在）
     * @return array<string, mixed>|null 命中返回票种行（JSON 列已解码），否则 null
     */
    public function findTicketType(int $ticketTypeId): ?array;

    /**
     * 新增票种，返回新 ticket_type_id。
     *
     * @param array<string, mixed> $attributes 列属性（snake_case；name/description/benefit/theme_colors 为 PHP 数组）
     * @return int 新票种 id
     */
    public function createTicketType(array $attributes): int;

    /**
     * 更新票种（仅覆盖 $attributes 提供的列）。非正 id 不操作。
     *
     * @param int                  $ticketTypeId 票种 id
     * @param array<string, mixed> $attributes   列属性（snake_case；JSON 列为 PHP 数组）
     */
    public function updateTicketType(int $ticketTypeId, array $attributes): void;

    // ───────────────────────── 供应商映射 / 异常映射（hc_ticket_supplier_map） ─────────────────────────

    /**
     * 全部供应商映射记录（含已映射 + 异常，按状态 / 命中次数 / 主键排序）——后台管理列表。
     *
     * @return array<int, array<string, mixed>> 映射行
     */
    public function listSupplierMaps(): array;

    /**
     * 仅【异常映射记录】（status=exception，按 hit_count 降序、last_seen_at 降序、map_id 升序）——
     * 供 admin US-087 查看待补映射的供应商码、US-038 兜底链路定位异常来源。
     *
     * @return array<int, array<string, mixed>> 异常映射行
     */
    public function listSupplierExceptions(): array;

    /**
     * 按供应商内部标识查映射记录（供 upsert 前判断存在性、供应商码归属查询）。
     *
     * @param string $supplierCode 供应商内部标识（空串视作不存在）
     * @return array<string, mixed>|null 命中映射行，否则 null
     */
    public function findSupplierMapByCode(string $supplierCode): ?array;

    /**
     * 写入 / 更新一条【已映射】记录（供应商内部标识 ↔ 票种；按 supplier_ticket_code upsert）。
     *
     * 已存在同码 → 更新 ticket_type_id / status=mapped / remark；不存在 → 新增。返回 map_id。
     *
     * @param string      $supplierCode 供应商内部标识（非空，调用方已校验）
     * @param int         $ticketTypeId 映射目标票种 id（>0，调用方已校验票种存在）
     * @param string|null $remark       运营备注（null / 空 → 不写备注）
     * @return int 映射记录主键 map_id
     */
    public function saveSupplierMap(string $supplierCode, int $ticketTypeId, ?string $remark): int;

    /**
     * 记录一次【异常映射】（同步链路遇到无法映射到任何票种的供应商码时调用，US-038 兜底来源）。
     *
     * 按 supplier_ticket_code upsert：不存在 → 新增（status=exception，ticket_type_id=NULL，hit_count=1）；
     * 已存在 → hit_count 自增、刷新 last_seen_at（不改写既有 status / 映射，避免把已映射记录降级）。
     * 非空校验由调用方完成；空串不写入。
     *
     * @param string $supplierCode 供应商内部标识
     */
    public function recordSupplierException(string $supplierCode): void;
}
