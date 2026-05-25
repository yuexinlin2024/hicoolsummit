<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Invite\InviteRepository;

/**
 * 邀请域仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Invite\InviteService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\InviteModel} 对齐：snake_case 列名，createInviteRecord 分配自增 id
 * 并补默认时间戳后返回完整行；员工关联仅命中 status=1 的有效关联（与生产 where status=1 一致）。
 */
final class InMemoryInviteRepository implements InviteRepository
{
    /** @var array<int, array<string, mixed>> 预置的员工关联行（含 status / user_id / mobile / staff_name / department）。 */
    private array $staffRelations = array();

    /** @var array<int, array<string, mixed>> 已创建的邀请记录行（供断言）。 */
    private array $inviteRecords = array();

    private int $autoId = 7000;

    /**
     * 测试辅助：预置一条员工关联（默认 status=1 有效）。
     *
     * @param array<string, mixed> $relation
     */
    public function seedStaffRelation(array $relation): void
    {
        $this->staffRelations[] = array_merge(
            array('status' => 1, 'user_id' => null, 'mobile' => null, 'staff_name' => null, 'department' => null),
            $relation
        );
    }

    /** 测试辅助：已创建的邀请记录（按创建顺序）。 @return array<int, array<string, mixed>> */
    public function inviteRecords(): array
    {
        return $this->inviteRecords;
    }

    /**
     * 测试辅助：预置一条邀请记录行（补默认列），便于断言列表序列化 / 本人筛选 / 倒序。
     *
     * @param array<string, mixed> $record 覆盖列（至少给 inviter_user_id / created_at）
     */
    public function seedInviteRecord(array $record): void
    {
        $this->inviteRecords[] = array_merge(
            array(
                'id'                => ++$this->autoId,
                'invite_code'       => 'seed-' . $this->autoId,
                'inviter_user_id'   => 0,
                'is_internal_staff' => 0,
                'staff_name'        => null,
                'staff_department'  => null,
                'page_type'         => 'h5',
                'lang'              => 'zh',
                'target_page'       => '/pages/index/index',
                'visit_status'      => 'not_visited',
                'success_at'        => null,
                'remark'            => null,
                'created_at'        => '2026-05-24 12:00:00',
                'updated_at'        => '2026-05-24 12:00:00',
            ),
            $record
        );
    }

    public function findActiveStaffRelation(int $userId, ?string $mobile): ?array
    {
        if ($userId > 0) {
            foreach ($this->staffRelations as $relation) {
                if ((int) ($relation['status'] ?? 0) === 1 && (int) ($relation['user_id'] ?? 0) === $userId) {
                    return $relation;
                }
            }
        }

        if ($mobile !== null && $mobile !== '') {
            foreach ($this->staffRelations as $relation) {
                if ((int) ($relation['status'] ?? 0) === 1 && (string) ($relation['mobile'] ?? '') === $mobile) {
                    return $relation;
                }
            }
        }

        return null;
    }

    public function createInviteRecord(array $attributes): array
    {
        $row = array_merge(
            $attributes,
            array(
                'id'         => ++$this->autoId,
                'success_at' => null,
                'created_at' => '2026-05-24 12:00:00',
                'updated_at' => '2026-05-24 12:00:00',
            )
        );

        $this->inviteRecords[] = $row;

        return $row;
    }

    public function listInviteRecords(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $rows = array();
        foreach ($this->inviteRecords as $row) {
            if ((int) ($row['inviter_user_id'] ?? 0) === $userId) {
                $rows[] = $row;
            }
        }

        // 发起时间倒序（同刻按 id 倒序）——与生产 InviteModel 的 order('created_at DESC')->order('id DESC') 一致。
        usort($rows, static function (array $a, array $b): int {
            $byTime = strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));

            return $byTime !== 0 ? $byTime : (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
        });

        return $rows;
    }
}
