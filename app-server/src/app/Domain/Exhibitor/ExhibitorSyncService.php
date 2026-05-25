<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\Adapter\Contract\ExhibitorSyncAdapter;

/**
 * 老展商系统一键同步服务（US-107 AC#4）
 *
 * 纯类：注入 {@see ExhibitorSyncAdapter}（经 US-013 适配层，未接入即 Mock 降级空增量）+
 * {@see ExhibitorAdminRepository}（按 source_exhibitor_id upsert）。编排：
 *  1. 经适配器拉取老系统增量（适配器【永不抛异常】，返回 {@see \App\Common\Adapter\AdapterResult}）；
 *  2. 调用失败（ok=false）→ 记 failed 日志、不触碰本地数据；
 *  3. 降级（degraded，未接入）→ 空增量、记 degraded 日志、静默跳过；
 *  4. 成功 → 逐条经 {@see ExhibitorSyncMapper} 归一（空值 / 图片 / 多语言 / 状态转换）后 upsert：
 *     - source_exhibitor_id 命中 → 更新【内容字段】（保留后台运营的审核 / 发布 / 推荐位 / 排序 / 绑定决策）；
 *     - 未命中 → 新建（套用源状态转换）；
 *     - 无法映射（缺源 ID / 缺名称）→ 计入 skipped；
 *     - 单条异常 → 计入 failed，不中断其余、不影响前台已有数据（AC#4）。
 *  5. 记录同步日志（游标 / 各项计数 / 状态 / 摘要），返回汇总供接口出参。
 *
 * 适配器由接口层经 DI()->thirdParty->exhibitorSync() 注入（生产）/ 测试注入返回受控条目的替身，
 * 使本服务无需 DI / 第三方真实接入即可单测全部分支。
 */
final class ExhibitorSyncService
{
    /** 更新时不覆盖的运营决策列（保留后台审核 / 发布；featured/sort_order/bound_user_id 本就不由 mapper 产出）。 */
    private const PRESERVE_ON_UPDATE = ExhibitorSyncMapper::STATUS_KEYS;

    public function __construct(
        private readonly ExhibitorAdminRepository $repository,
        private readonly ExhibitorSyncAdapter $adapter,
    ) {
    }

    /**
     * 执行一次同步，返回汇总（已落同步日志）。
     *
     * @param string|null $cursor 增量游标（null = 全量起点）
     * @return array<string, mixed> 同步日志契约（{@see ExhibitorAdminPresenter::syncLog} 同形）
     */
    public function sync(?string $cursor = null): array
    {
        $result = $this->adapter->pull($cursor);

        // 调用失败：不触碰本地数据，记 failed 日志。
        if (!$result->ok) {
            return $this->finish(array(
                'cursor_from' => $cursor,
                'next_cursor' => null,
                'status'      => 'failed',
                'message'     => $result->message !== '' ? $result->message : '老展商系统同步调用失败',
            ));
        }

        $items      = is_array($result->data['items'] ?? null) ? $result->data['items'] : array();
        $nextCursor = $this->stringOrNull($result->data['next_cursor'] ?? null);

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $failed  = 0;

        foreach ($items as $item) {
            try {
                $attributes = ExhibitorSyncMapper::map($item);
                if ($attributes === null) {
                    $skipped++;
                    continue;
                }

                $existing = $this->repository->findBySourceId((string) $attributes['source_exhibitor_id']);
                if ($existing !== null) {
                    $this->repository->updateExhibitor(
                        (int) ($existing['exhibitor_id'] ?? 0),
                        $this->contentOnly($attributes),
                    );
                    $updated++;
                } else {
                    $this->repository->createExhibitor($attributes);
                    $created++;
                }
            } catch (\Throwable) {
                // 单条失败不中断其余、不影响前台已有数据（AC#4）。
                $failed++;
            }
        }

        $status  = $result->degraded ? 'degraded' : 'success';
        $message = $result->degraded
            ? ($result->message !== '' ? $result->message : '老展商系统未接入，已跳过同步')
            : sprintf('同步完成：新增 %d、更新 %d、跳过 %d、失败 %d', $created, $updated, $skipped, $failed);

        return $this->finish(array(
            'cursor_from'   => $cursor,
            'next_cursor'   => $nextCursor,
            'status'        => $status,
            'total_count'   => count($items),
            'created_count' => $created,
            'updated_count' => $updated,
            'skipped_count' => $skipped,
            'failed_count'  => $failed,
            'message'       => $message,
        ));
    }

    /**
     * 落库同步日志并返回序列化汇总（补齐缺省计数键）。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function finish(array $attributes): array
    {
        $row = array_merge(array(
            'cursor_from'   => null,
            'next_cursor'   => null,
            'status'        => 'success',
            'total_count'   => 0,
            'created_count' => 0,
            'updated_count' => 0,
            'skipped_count' => 0,
            'failed_count'  => 0,
            'message'       => null,
        ), $attributes);

        $id = $this->repository->recordSyncLog($row);
        $row['sync_log_id'] = $id;

        return ExhibitorAdminPresenter::syncLog($row);
    }

    /**
     * 更新时只保留内容字段，剔除源状态键（保留后台运营的审核 / 发布决策）。
     *
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private function contentOnly(array $attributes): array
    {
        foreach (self::PRESERVE_ON_UPDATE as $key) {
            unset($attributes[$key]);
        }

        return $attributes;
    }

    /** trim 后空串 → null。 */
    private function stringOrNull(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text !== '' ? $text : null;
    }
}
