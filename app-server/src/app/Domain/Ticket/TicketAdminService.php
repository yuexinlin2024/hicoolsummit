<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 票务域【后台管理】服务（票种配置 CRUD + 供应商映射 / 异常映射 · US-106 / admin US-087）
 *
 * 业务规则下沉的纯类（与存储解耦经 {@see TicketAdminRepository}，便于以内存替身单测）。覆盖：
 *  - listTicketTypes()                ：全量票种（含停用），序列化为后台配置契约（{@see TicketAdminPresenter}）。
 *  - saveTicketType()                 ：create（空 id）/ update（非空 id，存在性校验）；名称(zh) 必填、
 *    供应商内部标识必填、默认角色映射合法性校验；说明 / 权益 {zh,en}、票面主色 / 渐变 / 文字色 / 角标色、价格、排序、启用。
 *  - toggleTicketType()               ：启停开关（票种无硬删除，仅停用——门票实例关联票种）。
 *  - listSupplierMaps()               ：全部供应商映射记录（含异常）。
 *  - listSupplierExceptions()         ：异常映射记录查询（AC#2，供 US-087 查看待补映射）。
 *  - saveSupplierMap()                ：写入 / 更新「供应商内部标识 ↔ 票种」映射（映射目标票种存在性校验）。
 *  - recordSupplierException()        ：记录一次异常映射（同步链路遇未映射码调用，US-038 兜底来源）。
 *
 * 写操作的【后台运营 / 管理者角色鉴权】是接口层关注点（{@see \App\Api\Admin\Ticket} 经 AdminAccessGuard 校验），
 * 本服务只承载校验 / 落库的业务规则，保持纯类可测。错误一律 {@see BizException} 携明确错误码
 * （必填项为空 422 / 默认角色非法 422 / 资源不存在 404），由 PhalApi::response() 自动捕获。
 */
final class TicketAdminService
{
    public function __construct(
        private readonly TicketAdminRepository $repository,
    ) {
    }

    // ───────────────────────── 票种 ─────────────────────────

    /**
     * 全部票种（含停用，已序列化为后台配置契约）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listTicketTypes(): array
    {
        $list = array();
        foreach ($this->repository->listTicketTypes() as $row) {
            $list[] = TicketAdminPresenter::ticketType($row);
        }

        return $list;
    }

    /**
     * 保存票种（create / update）。
     *
     * @param string               $ticketTypeId 票种 id（空 → 新增）
     * @param array<string, mixed> $input        见 {@see buildAttributes}
     * @return array{id: string}
     * @throws BizException 名称(zh) 为空 / 供应商内部标识为空 / 默认角色非法（422）；指定 id 不存在（404）
     */
    public function saveTicketType(string $ticketTypeId, array $input): array
    {
        $attributes = $this->buildAttributes($input);

        $id = $this->parseId($ticketTypeId);
        if ($id === null) {
            $id = $this->repository->createTicketType($attributes);
        } else {
            $this->requireTicketType($id);
            $this->repository->updateTicketType($id, $attributes);
        }

        return array('id' => (string) $id);
    }

    /**
     * 票种启停（票种无硬删除，仅停用）。
     *
     * @return array{enabled: bool}
     * @throws BizException 票种不存在（404）
     */
    public function toggleTicketType(string $ticketTypeId, bool $enabled): array
    {
        $id = $this->parseId($ticketTypeId);
        if ($id === null) {
            $this->denyMissingTicketType();
        }
        $this->requireTicketType($id);
        $this->repository->updateTicketType($id, array('enabled' => $enabled ? 1 : 0));

        return array('enabled' => $enabled);
    }

    // ───────────────────────── 供应商映射 / 异常映射 ─────────────────────────

    /**
     * 全部供应商映射记录（含已映射 + 异常，已序列化）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSupplierMaps(): array
    {
        $list = array();
        foreach ($this->repository->listSupplierMaps() as $row) {
            $list[] = TicketAdminPresenter::supplierMap($row);
        }

        return $list;
    }

    /**
     * 异常映射记录查询（AC#2，供 US-087 查看待补映射 / US-038 兜底定位）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSupplierExceptions(): array
    {
        $list = array();
        foreach ($this->repository->listSupplierExceptions() as $row) {
            $list[] = TicketAdminPresenter::supplierMap($row);
        }

        return $list;
    }

    /**
     * 写入 / 更新「供应商内部标识 ↔ 票种」映射（upsert）。
     *
     * @param string $supplierCode 供应商内部标识
     * @param string $ticketTypeId 映射目标票种 id
     * @param string $remark       运营备注（可空）
     * @return array{id: string}
     * @throws BizException 供应商标识为空 / 未选择映射票种（422）；目标票种不存在（404）
     */
    public function saveSupplierMap(string $supplierCode, string $ticketTypeId, string $remark = ''): array
    {
        $code = trim($supplierCode);
        if ($code === '') {
            throw new BizException('请填写供应商内部标识', Code::BIZ_ERROR);
        }

        $typeId = $this->parseId($ticketTypeId);
        if ($typeId === null) {
            throw new BizException('请选择映射的票种', Code::BIZ_ERROR);
        }
        $this->requireTicketType($typeId);

        $trimmedRemark = trim($remark);
        $mapId         = $this->repository->saveSupplierMap($code, $typeId, $trimmedRemark === '' ? null : $trimmedRemark);

        return array('id' => (string) $mapId);
    }

    /**
     * 记录一次异常映射（同步链路遇到无法映射的供应商码时调用，US-038 兜底来源）。
     *
     * 供 US-013 票务同步链路在「供应商码 → 票种」映射失败时调用，使 admin US-087 可查看待补映射。
     * 空供应商码忽略（不写入）。
     */
    public function recordSupplierException(string $supplierCode): void
    {
        $code = trim($supplierCode);
        if ($code === '') {
            return;
        }
        $this->repository->recordSupplierException($code);
    }

    // ───────────────────────── 内部工具 ─────────────────────────

    /**
     * 由后台表单入参构造票种列属性（snake_case；多语言列为 PHP {zh,en} 数组）。
     *
     * 入参键：nameZh / nameEn（名称，zh 必填）、code（编码）、supplierTicketCode（供应商内部标识，必填）、
     *   descriptionZh / descriptionEn（说明）、benefitZh / benefitEn（权益）、defaultRoleCode（默认角色映射，
     *   非空须为合法业务角色）、themePrimary / themeGradientFrom / themeGradientTo / themeTextColor / themeBadgeColor（票面色）、
     *   price（价格，空 / ≤0 → 免费 null）、sortOrder、enabled。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws BizException 名称(zh) 为空 / 供应商内部标识为空 / 默认角色非法（422）
     */
    private function buildAttributes(array $input): array
    {
        $nameZh = trim((string) ($input['nameZh'] ?? ''));
        if ($nameZh === '') {
            throw new BizException('请填写票种名称', Code::BIZ_ERROR);
        }

        $supplierCode = trim((string) ($input['supplierTicketCode'] ?? ''));
        if ($supplierCode === '') {
            throw new BizException('请填写供应商内部标识', Code::BIZ_ERROR);
        }

        $roleCode = trim((string) ($input['defaultRoleCode'] ?? ''));
        if ($roleCode !== '' && !Role::isBusinessRole($roleCode)) {
            throw new BizException('默认角色映射非法', Code::BIZ_ERROR);
        }

        return array(
            'code'                 => trim((string) ($input['code'] ?? '')),
            'supplier_ticket_code' => $supplierCode,
            'default_role_code'    => $roleCode !== '' ? $roleCode : null,
            'name'                 => Lang::make($nameZh, trim((string) ($input['nameEn'] ?? ''))),
            'description'          => Lang::make(trim((string) ($input['descriptionZh'] ?? '')), trim((string) ($input['descriptionEn'] ?? ''))),
            'benefit'              => Lang::make(trim((string) ($input['benefitZh'] ?? '')), trim((string) ($input['benefitEn'] ?? ''))),
            'theme_colors'         => $this->buildThemeColors($input),
            'price'                => $this->parsePrice($input['price'] ?? null),
            'sort_order'           => (int) ($input['sortOrder'] ?? 0),
            'enabled'              => $this->boolInt($input['enabled'] ?? true),
        );
    }

    /**
     * 由票面色入参构造主题色配置（仅写入非空字段，保持 {@see TicketThemeResolver} 解析口径干净）。
     *
     * 渐变 [from,to] 仅当起止两端均非空才写入；角标色 badgeColor 为后台超集字段（C 端 resolver 忽略，无回归）。
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function buildThemeColors(array $input): array
    {
        $colors = array();

        $primary = trim((string) ($input['themePrimary'] ?? ''));
        if ($primary !== '') {
            $colors['primary'] = $primary;
        }

        $from = trim((string) ($input['themeGradientFrom'] ?? ''));
        $to   = trim((string) ($input['themeGradientTo'] ?? ''));
        if ($from !== '' && $to !== '') {
            $colors['gradient'] = array($from, $to);
        }

        $textColor = trim((string) ($input['themeTextColor'] ?? ''));
        if ($textColor !== '') {
            $colors['textColor'] = $textColor;
        }

        $badgeColor = trim((string) ($input['themeBadgeColor'] ?? ''));
        if ($badgeColor !== '') {
            $colors['badgeColor'] = $badgeColor;
        }

        return $colors;
    }

    /**
     * 价格归一：空 / 非数值 / ≤0 → null（免费票，DB 存 NULL）；否则四舍五入两位的 float。
     *
     * @param mixed $price
     */
    private function parsePrice(mixed $price): ?float
    {
        if ($price === null || $price === '' || !is_numeric($price)) {
            return null;
        }
        $value = round((float) $price, 2);

        return $value > 0.0 ? $value : null;
    }

    /**
     * 校验票种存在，不存在抛 404。
     *
     * @throws BizException
     */
    private function requireTicketType(int $ticketTypeId): void
    {
        if ($this->repository->findTicketType($ticketTypeId) === null) {
            $this->denyMissingTicketType();
        }
    }

    /**
     * @throws BizException 票种不存在（404）
     */
    private function denyMissingTicketType(): never
    {
        throw new BizException('票种不存在', Code::NOT_FOUND);
    }

    /**
     * 解析 id 字符串为正整数；空 / 非纯数字 / 非正 → null（新增模式 / 非法）。
     */
    private function parseId(string $id): ?int
    {
        $trimmed = trim($id);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }

    /** 真值归一为 1/0（接受 bool / 'true' / 1 / '1' 等）。 */
    private function boolInt(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }
}
