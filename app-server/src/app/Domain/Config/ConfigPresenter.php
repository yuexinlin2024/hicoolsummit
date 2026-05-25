<?php

declare(strict_types=1);

namespace App\Domain\Config;

use App\Common\I18n\Lang;

/**
 * 配置域序列化（DB 行 → 前端 admin 管理契约 · US-105）
 *
 * 纯静态。后台管理同时编辑中英文，故【可翻译字段不降维】：name 保留 {zh,en} 对象
 * （与 C 端 {@see \App\Domain\Activity\ActivityPresenter::stage} / agendaCategory 形态一致，
 *  额外含 remark），admin 前端表单据此双向绑定，C 端筛选标签（US-033/079）也可复用该形态。
 *
 *  - {@see stage}          → {id, name{zh,en}, sortOrder, enabled, remark}
 *  - {@see agendaCategory} → {id, name{zh,en}, sortOrder, enabled}
 */
final class ConfigPresenter
{
    /**
     * 分舞台行 → 前端管理契约（含运营备注 remark）。
     *
     * @param array<string, mixed> $row hc_stage 行（name 已解码为数组）
     * @return array{id: string, name: array{zh: string, en: string}, sortOrder: int, enabled: bool, remark: string}
     */
    public static function stage(array $row): array
    {
        return array(
            'id'        => (string) ($row['stage_id'] ?? ''),
            'name'      => Lang::normalize($row['name'] ?? null),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
            'enabled'   => (bool) (int) ($row['enabled'] ?? 0),
            'remark'    => trim((string) ($row['remark'] ?? '')),
        );
    }

    /**
     * 议程分类行 → 前端管理契约（形态同 Stage，无备注）。
     *
     * @param array<string, mixed> $row hc_agenda_category 行（name 已解码为数组）
     * @return array{id: string, name: array{zh: string, en: string}, sortOrder: int, enabled: bool}
     */
    public static function agendaCategory(array $row): array
    {
        return array(
            'id'        => (string) ($row['category_id'] ?? ''),
            'name'      => Lang::normalize($row['name'] ?? null),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
            'enabled'   => (bool) (int) ($row['enabled'] ?? 0),
        );
    }
}
