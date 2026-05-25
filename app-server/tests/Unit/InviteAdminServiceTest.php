<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Invite\InviteAdminService;
use App\Tests\Support\InMemoryInviteAdminRepository;
use PHPUnit\Framework\TestCase;

/**
 * US-110 邀请域后台运营服务单测（内部员工账号关联写 + 邀请记录全量查询 / 导出）。
 */
final class InviteAdminServiceTest extends TestCase
{
    private InMemoryInviteAdminRepository $repo;

    private InviteAdminService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryInviteAdminRepository();
        $this->service = new InviteAdminService($this->repo);
    }

    // ───────────────────────── 员工关联：列表 / 筛选 ─────────────────────────

    public function testListStaffRelationsSerializedAndAscendingById(): void
    {
        $this->repo->seedRelation(array('id' => 2, 'staff_name' => '王经理', 'mobile' => '13900139000', 'status' => 1));
        $this->repo->seedRelation(array('id' => 1, 'staff_name' => '林越', 'mobile' => '13800138000', 'status' => 1));

        $list = $this->service->listStaffRelations();

        $this->assertCount(2, $list);
        $this->assertSame('1', $list[0]['id']);
        $this->assertSame('2', $list[1]['id']);
        $this->assertSame('林越', $list[0]['staffName']);
    }

    public function testListStaffRelationsIncludesDisabledAndFiltersByStatus(): void
    {
        $this->repo->seedRelation(array('staff_name' => '在职', 'mobile' => '13800000001', 'status' => 1));
        $this->repo->seedRelation(array('staff_name' => '禁用', 'mobile' => '13800000002', 'status' => 0));

        // 不过滤时含禁用项。
        $this->assertCount(2, $this->service->listStaffRelations());
        // 仅禁用。
        $disabled = $this->service->listStaffRelations(array('status' => '0'));
        $this->assertCount(1, $disabled);
        $this->assertSame('禁用', $disabled[0]['staffName']);
    }

    public function testListStaffRelationsFilterByNameDepartmentMobileSubstring(): void
    {
        $this->repo->seedRelation(array('staff_name' => '林越', 'department' => '市场部', 'mobile' => '13800138000', 'status' => 1));
        $this->repo->seedRelation(array('staff_name' => '王经理', 'department' => '商务部', 'mobile' => '13900139000', 'status' => 1));

        $this->assertCount(1, $this->service->listStaffRelations(array('name' => '林')));
        $this->assertCount(1, $this->service->listStaffRelations(array('department' => '市场')));
        $this->assertCount(1, $this->service->listStaffRelations(array('mobile' => '1380')));
    }

    // ───────────────────────── 员工关联：保存（新增） ─────────────────────────

    public function testSaveStaffRelationCreatesNew(): void
    {
        $result = $this->service->saveStaffRelation('', array(
            'staffName'  => '林越',
            'department' => '市场部',
            'staffNo'    => 'E001',
            'mobile'     => '13800138000',
            'status'     => '1',
            'remark'     => '负责华南区',
        ));

        $this->assertSame('1', $result['id']);
        $this->assertSame(1, $this->repo->relationCount());
        $row = $this->repo->relation(1);
        $this->assertSame('林越', $row['staff_name']);
        $this->assertSame('13800138000', $row['mobile']);
        $this->assertSame(1, $row['status']);
        $this->assertNull($row['user_id']);
    }

    public function testSaveStaffRelationWritesBackUserId(): void
    {
        $this->service->saveStaffRelation('', array(
            'staffName' => '林越',
            'mobile'    => '13800138000',
            'userId'    => '5001',
        ));

        $this->assertSame(5001, $this->repo->relation(1)['user_id']);
    }

    public function testSaveStaffRelationRequiresStaffName(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);

        $this->service->saveStaffRelation('', array('mobile' => '13800138000'));
    }

    public function testSaveStaffRelationRequiresMobile(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);

        $this->service->saveStaffRelation('', array('staffName' => '林越'));
    }

    public function testSaveStaffRelationRejectsInvalidMobileFormat(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);

        $this->service->saveStaffRelation('', array('staffName' => '林越', 'mobile' => 'abc'));
    }

    public function testSaveStaffRelationRejectsDuplicateMobile(): void
    {
        $this->repo->seedRelation(array('staff_name' => '已存在', 'mobile' => '13800138000', 'status' => 1));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);

        $this->service->saveStaffRelation('', array('staffName' => '林越', 'mobile' => '13800138000'));
    }

    public function testSaveStaffRelationRejectsDuplicateUserId(): void
    {
        $this->repo->seedRelation(array('staff_name' => '已存在', 'mobile' => '13800138001', 'user_id' => 5001, 'status' => 1));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);

        $this->service->saveStaffRelation('', array('staffName' => '林越', 'mobile' => '13800138000', 'userId' => '5001'));
    }

    // ───────────────────────── 员工关联：保存（更新） ─────────────────────────

    public function testSaveStaffRelationUpdatesExisting(): void
    {
        $this->repo->seedRelation(array('id' => 7, 'staff_name' => '旧名', 'mobile' => '13800138000', 'status' => 1));

        $result = $this->service->saveStaffRelation('7', array(
            'staffName' => '新名',
            'mobile'    => '13800138000',
            'status'    => '0',
        ));

        $this->assertSame('7', $result['id']);
        $this->assertSame(1, $this->repo->relationCount());
        $row = $this->repo->relation(7);
        $this->assertSame('新名', $row['staff_name']);
        $this->assertSame(0, $row['status']);
    }

    public function testSaveStaffRelationUpdateAllowsSameMobileAndUserIdForSelf(): void
    {
        $this->repo->seedRelation(array('id' => 7, 'staff_name' => '林越', 'mobile' => '13800138000', 'user_id' => 5001, 'status' => 1));

        // 更新自身（手机号 / user_id 不变）不应触发唯一冲突。
        $result = $this->service->saveStaffRelation('7', array(
            'staffName' => '林越改',
            'mobile'    => '13800138000',
            'userId'    => '5001',
        ));

        $this->assertSame('7', $result['id']);
        $this->assertSame('林越改', $this->repo->relation(7)['staff_name']);
    }

    public function testSaveStaffRelationUpdateNonExistentThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service->saveStaffRelation('999', array('staffName' => '林越', 'mobile' => '13800138000'));
    }

    // ───────────────────────── 员工关联：详情 ─────────────────────────

    public function testGetStaffRelationReturnsDetail(): void
    {
        $this->repo->seedRelation(array('id' => 3, 'staff_name' => '林越', 'mobile' => '13800138000', 'status' => 1));

        $detail = $this->service->getStaffRelation('3');

        $this->assertSame('3', $detail['id']);
        $this->assertSame('林越', $detail['staffName']);
    }

    public function testGetStaffRelationNotFoundThrows(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service->getStaffRelation('404');
    }

    public function testGetStaffRelationInvalidIdThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service->getStaffRelation('abc');
    }

    // ───────────────────────── 邀请记录：全量查询 / 筛选 ─────────────────────────

    public function testListInviteRecordsAcrossUsersDescendingByTime(): void
    {
        $this->seedRecord(1, array('inviter_user_id' => 100, 'created_at' => '2026-05-20 09:00:00'));
        $this->seedRecord(2, array('inviter_user_id' => 200, 'created_at' => '2026-05-22 09:00:00'));

        $list = $this->service->listInviteRecords();

        // 跨用户全量、按发起时间倒序。
        $this->assertCount(2, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame('1', $list[1]['id']);
    }

    public function testListInviteRecordsFilterByInviterAndIsInternalStaff(): void
    {
        $this->seedRecord(1, array('inviter_user_id' => 100, 'is_internal_staff' => 1));
        $this->seedRecord(2, array('inviter_user_id' => 200, 'is_internal_staff' => 0));
        $this->seedRecord(3, array('inviter_user_id' => 100, 'is_internal_staff' => 0));

        $this->assertCount(2, $this->service->listInviteRecords(array('inviterUserId' => '100')));
        $this->assertCount(1, $this->service->listInviteRecords(array('isInternalStaff' => '1')));
        // 三态布尔：'0' 显式过滤未注册为内部员工。
        $this->assertCount(2, $this->service->listInviteRecords(array('isInternalStaff' => '0')));
    }

    public function testListInviteRecordsFilterByStaffNameDepartmentPageTypeLangStatus(): void
    {
        $this->seedRecord(1, array(
            'staff_name'       => '林越',
            'staff_department' => '市场部',
            'page_type'        => 'home',
            'lang'             => 'zh',
            'visit_status'     => 'registered',
        ));
        $this->seedRecord(2, array(
            'staff_name'       => '王经理',
            'staff_department' => '商务部',
            'page_type'        => 'ticket',
            'lang'             => 'en',
            'visit_status'     => 'visited',
        ));

        $this->assertCount(1, $this->service->listInviteRecords(array('staffName' => '林')));
        $this->assertCount(1, $this->service->listInviteRecords(array('department' => '市场')));
        $this->assertCount(1, $this->service->listInviteRecords(array('pageType' => 'home')));
        $this->assertCount(1, $this->service->listInviteRecords(array('lang' => 'en')));
        $this->assertCount(1, $this->service->listInviteRecords(array('visitStatus' => 'registered')));
    }

    public function testListInviteRecordsFilterByCreatedDateRange(): void
    {
        $this->seedRecord(1, array('created_at' => '2026-05-19 23:00:00'));
        $this->seedRecord(2, array('created_at' => '2026-05-20 12:00:00'));
        $this->seedRecord(3, array('created_at' => '2026-05-21 08:00:00'));

        // dateTo 仅日期 → 含当日 23:59:59。
        $list = $this->service->listInviteRecords(array('dateFrom' => '2026-05-20', 'dateTo' => '2026-05-20'));

        $this->assertCount(1, $list);
        $this->assertSame('2', $list[0]['id']);
    }

    public function testListInviteRecordsFilterBySuccessDateRangeExcludesUnsuccessful(): void
    {
        $this->seedRecord(1, array('visit_status' => 'registered', 'success_at' => '2026-05-20 10:00:00'));
        $this->seedRecord(2, array('visit_status' => 'visited', 'success_at' => null));

        // 仅有成功时间的记录命中成功时间筛选。
        $list = $this->service->listInviteRecords(array('successFrom' => '2026-05-20', 'successTo' => '2026-05-20'));

        $this->assertCount(1, $list);
        $this->assertSame('1', $list[0]['id']);
    }

    // ───────────────────────── 邀请记录：导出 ─────────────────────────

    public function testExportInviteRecordsReturnsColumnsRowsAndTotal(): void
    {
        $this->seedRecord(1, array('inviter_user_id' => 100, 'created_at' => '2026-05-22 09:00:00', 'invite_code' => 'abc'));

        $export = $this->service->exportInviteRecords();

        $this->assertArrayHasKey('columns', $export);
        $this->assertArrayHasKey('rows', $export);
        $this->assertSame(1, $export['total']);
        $this->assertNotEmpty($export['columns']);
        // 列定义含 key + {zh,en} 标签。
        $this->assertArrayHasKey('key', $export['columns'][0]);
        $this->assertArrayHasKey('zh', $export['columns'][0]['label']);
        // 行为序列化后的 camelCase 记录。
        $this->assertSame('abc', $export['rows'][0]['inviteCode']);
    }

    public function testExportInviteRecordsHonorsFilters(): void
    {
        $this->seedRecord(1, array('inviter_user_id' => 100));
        $this->seedRecord(2, array('inviter_user_id' => 200));

        $export = $this->service->exportInviteRecords(array('inviterUserId' => '100'));

        $this->assertSame(1, $export['total']);
        $this->assertCount(1, $export['rows']);
    }

    /**
     * 注入一条邀请记录行（补默认列，便于断言）。
     *
     * @param array<string, mixed> $overrides
     */
    private function seedRecord(int $id, array $overrides): void
    {
        $this->repo->seedRecord(array_merge(array(
            'id'                => $id,
            'invite_code'       => 'code-' . $id,
            'inviter_user_id'   => 100,
            'is_internal_staff' => 0,
            'staff_name'        => null,
            'staff_department'  => null,
            'page_type'         => 'home',
            'lang'              => 'zh',
            'target_page'       => '/home',
            'visit_status'      => 'not_visited',
            'success_at'        => null,
            'created_at'        => '2026-05-20 09:00:00',
        ), $overrides));
    }
}
