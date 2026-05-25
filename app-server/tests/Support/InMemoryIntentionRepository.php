<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\IntentionRepository;

/**
 * 交流意向仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Social\IntentionService} 的业务分支。
 * create() 追加写入属性到内部列表并补一个递增 intention_id，返回写入行的拷贝；
 * all() / last() 暴露已写记录供断言「记录了正确的目标 / 提交人 / 留言 / 交流目的字段」。
 */
final class InMemoryIntentionRepository implements IntentionRepository
{
    /** @var array<int, array<string, mixed>> 已写入的交流意向行（按写入顺序）。 */
    private array $rows = array();

    private int $autoId = 700;

    public function create(array $attributes): array
    {
        $row = array_merge(array('intention_id' => ++$this->autoId), $attributes);
        $this->rows[] = $row;

        return $row;
    }

    /**
     * 测试辅助：全部已写记录。
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->rows;
    }

    /** 测试辅助：最近一条写入记录（无则 null）。 */
    public function last(): ?array
    {
        if ($this->rows === array()) {
            return null;
        }

        return $this->rows[count($this->rows) - 1];
    }

    /** 测试辅助：已写记录数。 */
    public function count(): int
    {
        return count($this->rows);
    }
}
