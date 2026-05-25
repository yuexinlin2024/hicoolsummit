<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Social\FavoriteRepository;

/**
 * 收藏仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Social\FavoriteService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\FavoriteModel} 对齐：按 "user:type:id" 唯一键存 status（1/0），
 * setFavorite 幂等切换（重复收藏 / 取消不增记录），isFavorited 仅在 status=1 时为真。
 */
final class InMemoryFavoriteRepository implements FavoriteRepository
{
    /** @var array<string, int> 唯一键 "user:type:id" -> status（1=已收藏 / 0=已取消）。 */
    private array $rows = array();

    public function setFavorite(int $userId, string $targetType, int $targetId, bool $favorited): bool
    {
        $this->rows[$this->key($userId, $targetType, $targetId)] = $favorited ? 1 : 0;

        return $favorited;
    }

    public function isFavorited(int $userId, string $targetType, int $targetId): bool
    {
        return ($this->rows[$this->key($userId, $targetType, $targetId)] ?? 0) === 1;
    }

    /** 测试辅助：当前已存收藏键数（含已取消的 status=0 记录）。 */
    public function recordCount(): int
    {
        return count($this->rows);
    }

    private function key(int $userId, string $targetType, int $targetId): string
    {
        return $userId . ':' . $targetType . ':' . $targetId;
    }
}
