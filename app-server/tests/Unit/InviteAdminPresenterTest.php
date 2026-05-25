<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Invite\InviteAdminPresenter;
use PHPUnit\Framework\TestCase;

/**
 * US-110 邀请域后台序列化单测（员工关联 / 邀请记录 / 导出列；始终输出键）。
 */
final class InviteAdminPresenterTest extends TestCase
{
    public function testStaffRelationAlwaysOutputsKeysAndTypes(): void
    {
        $api = InviteAdminPresenter::staffRelation(array(
            'id'         => 7,
            'staff_name' => '林越',
            'department' => '市场部',
            'staff_no'   => 'E001',
            'mobile'     => '13800138000',
            'user_id'    => 5001,
            'status'     => 1,
            'remark'     => '备注',
            'created_at' => '2026-05-20 09:00:00',
            'updated_at' => '2026-05-21 09:00:00',
        ));

        $this->assertSame('7', $api['id']);
        $this->assertSame('林越', $api['staffName']);
        $this->assertSame('市场部', $api['department']);
        $this->assertSame('E001', $api['staffNo']);
        $this->assertSame('13800138000', $api['mobile']);
        $this->assertSame('5001', $api['userId']);
        $this->assertSame(1, $api['status']);
        $this->assertSame('备注', $api['remark']);
    }

    public function testStaffRelationEmptyOptionalsBecomeEmptyStringsNotMissing(): void
    {
        $api = InviteAdminPresenter::staffRelation(array(
            'id'         => 1,
            'staff_name' => '林越',
            'mobile'     => '13800138000',
            'status'     => 1,
            // department/staff_no/user_id/remark 缺失。
        ));

        // 后台编辑契约：可选字段始终输出键（空串 / 0），便于表单双向绑定。
        $this->assertArrayHasKey('department', $api);
        $this->assertSame('', $api['department']);
        $this->assertArrayHasKey('staffNo', $api);
        $this->assertSame('', $api['staffNo']);
        $this->assertArrayHasKey('userId', $api);
        $this->assertSame('', $api['userId']);
        $this->assertArrayHasKey('remark', $api);
        $this->assertSame('', $api['remark']);
    }

    public function testInviteRecordSerializationAlwaysOutputsKeys(): void
    {
        $api = InviteAdminPresenter::inviteRecord(array(
            'id'                => 12,
            'invite_code'       => 'abc123',
            'inviter_user_id'   => 100,
            'is_internal_staff' => 1,
            'staff_name'        => '林越',
            'staff_department'  => '市场部',
            'page_type'         => 'home',
            'lang'              => 'en',
            'target_page'       => '/home',
            'visit_status'      => 'registered',
            'success_at'        => '2026-05-20 10:00:00',
            'created_at'        => '2026-05-20 09:00:00',
        ));

        $this->assertSame('12', $api['id']);
        $this->assertSame('abc123', $api['inviteCode']);
        $this->assertSame('100', $api['inviterUserId']);
        $this->assertTrue($api['isInternalStaff']);
        $this->assertSame('林越', $api['staffName']);
        $this->assertSame('市场部', $api['department']);
        $this->assertSame('home', $api['pageType']);
        $this->assertSame('en', $api['lang']);
        $this->assertSame('registered', $api['status']);
        $this->assertSame('2026-05-20 10:00:00', $api['succeededAt']);
    }

    public function testInviteRecordDefaultsAndUnknownStatusFallback(): void
    {
        $api = InviteAdminPresenter::inviteRecord(array(
            'id'              => 1,
            'inviter_user_id' => 0,
            // lang 缺失 → 兜底 zh；visit_status 非法 → 兜底 not_visited；非内部员工归因字段空。
            'visit_status'    => 'weird',
        ));

        $this->assertSame('zh', $api['lang']);
        $this->assertSame('not_visited', $api['status']);
        $this->assertFalse($api['isInternalStaff']);
        $this->assertSame('', $api['inviterUserId']);
        $this->assertSame('', $api['staffName']);
        $this->assertSame('', $api['succeededAt']);
    }

    public function testInviteRecordListSkipsNonArray(): void
    {
        $list = InviteAdminPresenter::inviteRecordList(array(
            array('id' => 1, 'invite_code' => 'a'),
            'not-an-array',
            array('id' => 2, 'invite_code' => 'b'),
        ));

        $this->assertCount(2, $list);
        $this->assertSame('1', $list[0]['id']);
        $this->assertSame('2', $list[1]['id']);
    }

    public function testExportColumnsCoverAttributionFieldsWithBilingualLabels(): void
    {
        $columns = InviteAdminPresenter::exportColumns();

        $keys = array_map(static fn (array $c): string => $c['key'], $columns);
        // 覆盖 Open Questions §6 字段范围核心列。
        foreach (array('inviteCode', 'inviterUserId', 'isInternalStaff', 'staffName', 'department', 'pageType', 'lang', 'status', 'createdAt', 'succeededAt') as $expected) {
            $this->assertContains($expected, $keys);
        }
        // 每列含 {zh,en} 标签。
        foreach ($columns as $column) {
            $this->assertArrayHasKey('zh', $column['label']);
            $this->assertArrayHasKey('en', $column['label']);
            $this->assertNotSame('', $column['label']['zh']);
        }
    }
}
