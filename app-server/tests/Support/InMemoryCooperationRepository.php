<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Cooperation\CooperationRepository;

/**
 * 合作域仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Cooperation\CooperationService} 的业务分支：
 *  - seedEntry() 注入入口配置行；listVisibleEntries() 复刻生产「visible=1 + sort_order 升序」过滤排序口径，
 *    使 service 单测的可见过滤/排序行为与生产一致（DB 过滤靠真实库 smoke 验）；
 *  - createApplication() 追加写入属性并补一个递增 application_id，返回写入行的拷贝；
 *  - applications() / lastApplication() / applicationCount() 暴露已写记录供断言。
 */
final class InMemoryCooperationRepository implements CooperationRepository
{
    /** @var array<int, array<string, mixed>> 已注入的入口配置行（按注入顺序）。 */
    private array $entries = array();

    /** @var array<int, array<string, mixed>> 已写入的合作申请行（按写入顺序）。 */
    private array $applications = array();

    private int $autoId = 900;

    public function listVisibleEntries(): array
    {
        $visible = array_values(array_filter(
            $this->entries,
            static fn (array $row): bool => (int) ($row['visible'] ?? 0) === 1,
        ));

        usort(
            $visible,
            static function (array $a, array $b): int {
                return ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0))
                    ?: ((int) ($a['entry_id'] ?? 0)) <=> ((int) ($b['entry_id'] ?? 0));
            },
        );

        return $visible;
    }

    public function createApplication(array $attributes): array
    {
        $row = array_merge(array('application_id' => ++$this->autoId), $attributes);
        $this->applications[] = $row;

        return $row;
    }

    /**
     * 测试辅助：注入一条入口配置行。
     *
     * @param array<string, mixed> $row
     */
    public function seedEntry(array $row): void
    {
        if (!array_key_exists('entry_id', $row)) {
            $row['entry_id'] = ++$this->autoId;
        }
        $this->entries[] = $row;
    }

    /**
     * 测试辅助：全部已写合作申请记录。
     *
     * @return array<int, array<string, mixed>>
     */
    public function applications(): array
    {
        return $this->applications;
    }

    /** 测试辅助：最近一条合作申请记录（无则 null）。 */
    public function lastApplication(): ?array
    {
        if ($this->applications === array()) {
            return null;
        }

        return $this->applications[count($this->applications) - 1];
    }

    /** 测试辅助：已写合作申请记录数。 */
    public function applicationCount(): int
    {
        return count($this->applications);
    }
}
