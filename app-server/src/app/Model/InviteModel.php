<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Invite\InviteRepository;

use function PhalApi\DI;

/**
 * 邀请域数据访问（NotORM / MySQL · hc_staff_account_relation 读 + hc_invite_record 写）
 *
 * {@see InviteRepository} 的生产实现，沿用 {@see UserModel} / {@see AudienceCardModel} 既有范式：
 *  - 经 `DI()->notorm->staff_account_relation` / `DI()->notorm->invite_record` 访问表
 *    （表前缀由 config/dbs.php 注入，默认 hc_）；
 *  - createInviteRecord 插入后按生成的唯一 invite_code 回查完整行（拿自增 id 与数据库默认时间戳，
 *    规避驱动 insert 返回值差异 / dbs key 配置与本表 PK 不一致的坑）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class InviteModel implements InviteRepository
{
    public function findActiveStaffRelation(int $userId, ?string $mobile): ?array
    {
        if ($userId > 0) {
            $row = DI()->notorm->staff_account_relation
                ->where('status', 1)
                ->where('user_id', $userId)
                ->fetch();
            if ($row !== false && $row !== null) {
                return iterator_to_array($row);
            }
        }

        if ($mobile !== null && $mobile !== '') {
            $row = DI()->notorm->staff_account_relation
                ->where('status', 1)
                ->where('mobile', $mobile)
                ->fetch();
            if ($row !== false && $row !== null) {
                return iterator_to_array($row);
            }
        }

        return null;
    }

    public function createInviteRecord(array $attributes): array
    {
        DI()->notorm->invite_record->insert($attributes);

        $code = (string) ($attributes['invite_code'] ?? '');
        if ($code !== '') {
            $row = DI()->notorm->invite_record->where('invite_code', $code)->fetch();
            if ($row !== false && $row !== null) {
                return iterator_to_array($row);
            }
        }

        // 回查兜底（理论上不达；插入成功即应可按 invite_code 查回）。
        return $attributes;
    }

    public function listInviteRecords(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        // 发起时间倒序（同刻按 id 倒序）——NotORM order() 逐次追加排序键。
        $result = DI()->notorm->invite_record
            ->where('inviter_user_id', $userId)
            ->order('created_at DESC')
            ->order('id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }
}
