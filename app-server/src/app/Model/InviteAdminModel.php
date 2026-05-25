<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Invite\InviteAdminRepository;

use function PhalApi\DI;

/**
 * 邀请域【后台运营】数据访问（NotORM / MySQL · US-110）
 *
 * {@see InviteAdminRepository} 的生产实现（与 C 端读写仓储 {@see InviteModel} 读 / 写同一批表、职责不同，
 * 各自独立 Model + DI 闭包，互不耦合，沿用 US-106 TicketAdminModel / US-108 CooperationAdminModel 拆法）：
 *  - `DI()->notorm->staff_account_relation`：内部员工账号关联【全量 + 筛选】读、创建 / 更新写；
 *  - `DI()->notorm->invite_record`         ：邀请记录【跨用户全量 + 多维筛选】读。
 *
 * 本域两表均无 JSON 列（员工姓名 / 部门 / 工号为单语言纯文本 VARCHAR，lang 为标量），故无边界编解码。
 * createStaffRelation 插入后按 mobile 唯一键回查取生成的自增 id（规避驱动 insert 返回值差异，
 * 同 {@see InviteModel::createInviteRecord} 按 invite_code 回查口径）。
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * DB 行为不写单元测试（靠 php -l + 运行时 smoke）。
 */
final class InviteAdminModel implements InviteAdminRepository
{
    // ───────────────────────── 内部员工账号关联 ─────────────────────────

    public function listStaffRelations(array $filters): array
    {
        $result = DI()->notorm->staff_account_relation;

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $result = $result->where('staff_name LIKE ?', '%' . $name . '%');
        }
        $department = trim((string) ($filters['department'] ?? ''));
        if ($department !== '') {
            $result = $result->where('department LIKE ?', '%' . $department . '%');
        }
        $mobile = trim((string) ($filters['mobile'] ?? ''));
        if ($mobile !== '') {
            $result = $result->where('mobile LIKE ?', '%' . $mobile . '%');
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $result = $result->where('status', (int) $status);
        }

        $result = $result->order('id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function findStaffRelation(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = DI()->notorm->staff_account_relation->where('id', $id)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function findStaffRelationByMobile(string $mobile): ?array
    {
        $value = trim($mobile);
        if ($value === '') {
            return null;
        }

        $row = DI()->notorm->staff_account_relation->where('mobile', $value)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function findStaffRelationByUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = DI()->notorm->staff_account_relation->where('user_id', $userId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return iterator_to_array($row);
    }

    public function createStaffRelation(array $attributes): int
    {
        DI()->notorm->staff_account_relation->insert($attributes);

        $mobile = trim((string) ($attributes['mobile'] ?? ''));
        if ($mobile !== '') {
            $row = DI()->notorm->staff_account_relation->where('mobile', $mobile)->fetch();
            if ($row !== false && $row !== null) {
                return (int) ($row['id'] ?? 0);
            }
        }

        return 0;
    }

    public function updateStaffRelation(int $id, array $attributes): void
    {
        if ($id <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->staff_account_relation->where('id', $id)->update($attributes);
    }

    // ───────────────────────── 邀请记录全量 ─────────────────────────

    public function listAllInviteRecords(array $filters): array
    {
        $result = DI()->notorm->invite_record;

        $inviter = (int) ($filters['inviterUserId'] ?? 0);
        if ($inviter > 0) {
            $result = $result->where('inviter_user_id', $inviter);
        }
        $isInternal = trim((string) ($filters['isInternalStaff'] ?? ''));
        if ($isInternal !== '') {
            $result = $result->where('is_internal_staff', (int) $isInternal);
        }
        $staffName = trim((string) ($filters['staffName'] ?? ''));
        if ($staffName !== '') {
            $result = $result->where('staff_name LIKE ?', '%' . $staffName . '%');
        }
        $department = trim((string) ($filters['department'] ?? ''));
        if ($department !== '') {
            $result = $result->where('staff_department LIKE ?', '%' . $department . '%');
        }
        $pageType = trim((string) ($filters['pageType'] ?? ''));
        if ($pageType !== '') {
            $result = $result->where('page_type', $pageType);
        }
        $lang = trim((string) ($filters['lang'] ?? ''));
        if ($lang !== '') {
            $result = $result->where('lang', $lang);
        }
        $visitStatus = trim((string) ($filters['visitStatus'] ?? ''));
        if ($visitStatus !== '') {
            $result = $result->where('visit_status', $visitStatus);
        }
        $dateFrom = trim((string) ($filters['dateFrom'] ?? ''));
        if ($dateFrom !== '') {
            $result = $result->where('created_at >= ?', $dateFrom);
        }
        $dateTo = trim((string) ($filters['dateTo'] ?? ''));
        if ($dateTo !== '') {
            $result = $result->where('created_at <= ?', $this->endOfDay($dateTo));
        }
        $successFrom = trim((string) ($filters['successFrom'] ?? ''));
        if ($successFrom !== '') {
            $result = $result->where('success_at >= ?', $successFrom);
        }
        $successTo = trim((string) ($filters['successTo'] ?? ''));
        if ($successTo !== '') {
            $result = $result->where('success_at <= ?', $this->endOfDay($successTo));
        }

        $result = $result->order('created_at DESC')->order('id DESC');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    /**
     * 时间上界归一：仅日期（YYYY-MM-DD，10 字符）→ 补 ' 23:59:59' 含当日全时刻，否则原样。
     */
    private function endOfDay(string $value): string
    {
        return strlen($value) === 10 ? $value . ' 23:59:59' : $value;
    }
}
