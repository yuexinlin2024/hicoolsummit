<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Cooperation\CooperationAdminService;
use App\Tests\Support\InMemoryCooperationAdminRepository;
use PHPUnit\Framework\TestCase;

/**
 * US-108 合作域后台运营服务单测（处理池筛选 / 审核 / 分配 / 跟进 / 入口配置写）。
 */
final class CooperationAdminServiceTest extends TestCase
{
    private InMemoryCooperationAdminRepository $repo;

    private CooperationAdminService $service;

    /** 注入的确定性时钟游标（每次取用前自增，使联系时间严格递增可断言「首次保留 / 最近刷新」）。 */
    private int $clock = 1_700_000_000;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryCooperationAdminRepository();
        $this->service = new CooperationAdminService($this->repo, function (): int {
            return $this->clock += 10;
        });
    }

    // ───────────────────────── 列表 / 筛选 ─────────────────────────

    public function testListApplicationsSerializedAndDescendingByTime(): void
    {
        $this->seedApplication(1, array('created_at' => '2026-05-20 09:00:00'));
        $this->seedApplication(2, array('created_at' => '2026-05-22 09:00:00'));

        $list = $this->service->listApplications();

        $this->assertCount(2, $list);
        // 按提交时间倒序：申请 2（较晚）在前。
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame('1', $list[1]['id']);
        $this->assertSame('pending', $list[0]['status']);
    }

    public function testListApplicationsFilterByType(): void
    {
        $this->seedApplication(1, array('application_type' => 'become_exhibitor'));
        $this->seedApplication(2, array('application_type' => 'sponsor'));

        $list = $this->service->listApplications(array('applicationType' => 'sponsor'));

        $this->assertCount(1, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame('sponsor', $list[0]['applicationType']);
    }

    public function testListApplicationsFilterByStatusAndAssignee(): void
    {
        $this->seedApplication(1, array('audit_status' => 'following', 'assignee_user_id' => 77));
        $this->seedApplication(2, array('audit_status' => 'pending', 'assignee_user_id' => 88));
        $this->seedApplication(3, array('audit_status' => 'following', 'assignee_user_id' => 88));

        $byStatus = $this->service->listApplications(array('status' => 'following'));
        $this->assertCount(2, $byStatus);

        $byAssignee = $this->service->listApplications(array('assigneeUserId' => '88'));
        $this->assertCount(2, $byAssignee);

        $both = $this->service->listApplications(array('status' => 'following', 'assigneeUserId' => '88'));
        $this->assertCount(1, $both);
        $this->assertSame('3', $both[0]['id']);
    }

    public function testListApplicationsFilterByNameMobileCompanyCaseInsensitiveSubstring(): void
    {
        $this->seedApplication(1, array(
            'contact_name'    => '林越',
            'contact_mobile'  => '13800138000',
            'contact_company' => 'Acme Tech',
        ));
        $this->seedApplication(2, array(
            'contact_name'    => '王经理',
            'contact_mobile'  => '13900139000',
            'contact_company' => '某科技集团',
        ));

        $this->assertCount(1, $this->service->listApplications(array('name' => '林')));
        $this->assertCount(1, $this->service->listApplications(array('mobile' => '1380')));
        // 大小写不敏感子串。
        $byCompany = $this->service->listApplications(array('company' => 'acme'));
        $this->assertCount(1, $byCompany);
        $this->assertSame('1', $byCompany[0]['id']);
    }

    public function testListApplicationsFilterByDateRange(): void
    {
        $this->seedApplication(1, array('created_at' => '2026-05-19 23:00:00'));
        $this->seedApplication(2, array('created_at' => '2026-05-20 12:00:00'));
        $this->seedApplication(3, array('created_at' => '2026-05-21 08:00:00'));

        // dateTo 仅日期 → 含当日 23:59:59（申请 2 当天 12:00 应被纳入）。
        $list = $this->service->listApplications(array('dateFrom' => '2026-05-20', 'dateTo' => '2026-05-20'));

        $this->assertCount(1, $list);
        $this->assertSame('2', $list[0]['id']);
    }

    // ───────────────────────── 详情（含时间线） ─────────────────────────

    public function testGetApplicationReturnsDetailWithFollowLogs(): void
    {
        $this->seedApplication(5, array('content_payload' => array('company' => '某集团', 'message' => '希望合作')));
        $this->service->assign('5', '77', 9);
        $this->service->follow('5', '已电话联系', true, 9);

        $detail = $this->service->getApplication('5');

        $this->assertSame('5', $detail['id']);
        $this->assertSame(array('company' => '某集团', 'message' => '希望合作'), $detail['contentPayload']);
        $this->assertArrayHasKey('followLogs', $detail);
        $this->assertCount(2, $detail['followLogs']);
        // 时间线按发生顺序：先分配、后跟进。
        $this->assertSame('assign', $detail['followLogs'][0]['action']);
        $this->assertSame('contact', $detail['followLogs'][1]['action']);
        $this->assertSame('已电话联系', $detail['followLogs'][1]['remark']);
    }

    public function testGetApplicationMissingThrowsNotFound(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        $this->service->getApplication('999');
    }

    // ───────────────────────── 审核状态写 ─────────────────────────

    public function testAuditFollowMovesToFollowingAndLogsTransition(): void
    {
        $this->seedApplication(1, array('audit_status' => 'pending'));

        $result = $this->service->audit('1', 'follow', '', 9);

        $this->assertSame(array('id' => '1', 'status' => 'following'), $result);
        $row = $this->repo->application(1);
        $this->assertSame('following', $row['audit_status']);
        $this->assertSame(9, $row['processed_by']);
        $this->assertNotSame('', (string) $row['processed_at']);

        $log = $this->repo->lastLog();
        $this->assertSame('audit', $log['action']);
        $this->assertSame('pending', $log['status_from']);
        $this->assertSame('following', $log['status_to']);
    }

    public function testAuditApproveAndClose(): void
    {
        $this->seedApplication(1, array('audit_status' => 'following'));

        $this->assertSame('approved', $this->service->audit('1', 'approve', '', 9)['status']);
        $this->assertSame('closed', $this->service->audit('1', 'close', '名额已满', 9)['status']);

        $row = $this->repo->application(1);
        $this->assertSame('closed', $row['audit_status']);
        $this->assertSame('名额已满', $row['reject_reason']);
    }

    public function testAuditRejectRequiresReason(): void
    {
        $this->seedApplication(1, array('audit_status' => 'pending'));

        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->audit('1', 'reject', '   ', 9);
    }

    public function testAuditRejectWritesReason(): void
    {
        $this->seedApplication(1, array('audit_status' => 'pending'));

        $result = $this->service->audit('1', 'reject', '资质不符', 9);

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('资质不符', $this->repo->application(1)['reject_reason']);
        $this->assertSame('资质不符', $this->repo->lastLog()['remark']);
    }

    public function testAuditRejectsUnknownDecision(): void
    {
        $this->seedApplication(1, array('audit_status' => 'pending'));

        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->audit('1', 'totally-invalid', '', 9);
    }

    public function testAuditMissingApplicationThrowsNotFound(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        $this->service->audit('999', 'approve', '', 9);
    }

    // ───────────────────────── 分配跟进人 ─────────────────────────

    public function testAssignSetsAssigneeAndLogs(): void
    {
        $this->seedApplication(1, array());

        $result = $this->service->assign('1', '77', 9);

        $this->assertSame(array('id' => '1', 'assigneeUserId' => '77'), $result);
        $this->assertSame(77, $this->repo->application(1)['assignee_user_id']);
        $this->assertSame('assign', $this->repo->lastLog()['action']);
    }

    public function testAssignRequiresValidAssignee(): void
    {
        $this->seedApplication(1, array());

        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->assign('1', '0', 9);
    }

    // ───────────────────────── 跟进 / 联系时间 ─────────────────────────

    public function testFollowRemarkWithoutContactDoesNotStampContactTimes(): void
    {
        $this->seedApplication(1, array());

        $this->service->follow('1', '已发送资料', false, 9);

        $row = $this->repo->application(1);
        $this->assertSame('已发送资料', $row['follow_remark']);
        $this->assertArrayNotHasKey('last_contact_at', $row);
        $this->assertSame('remark', $this->repo->lastLog()['action']);
    }

    public function testFollowContactStampsFirstAndLastContactTimePreservingFirst(): void
    {
        $this->seedApplication(1, array());

        $this->service->follow('1', '首次电话', true, 9);
        $afterFirst = $this->repo->application(1);
        $firstContact = $afterFirst['first_contact_at'];
        $this->assertNotSame('', (string) $firstContact);
        $this->assertSame($firstContact, $afterFirst['last_contact_at']);

        $this->service->follow('1', '二次电话', true, 9);
        $afterSecond = $this->repo->application(1);
        // 首次联系时间保持不变，最近联系时间刷新（注入时钟严格递增）。
        $this->assertSame($firstContact, $afterSecond['first_contact_at']);
        $this->assertNotSame($firstContact, $afterSecond['last_contact_at']);
    }

    public function testFollowRequiresRemark(): void
    {
        $this->seedApplication(1, array());

        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->follow('1', '   ', false, 9);
    }

    public function testFollowMissingApplicationThrowsNotFound(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        $this->service->follow('999', '内容', false, 9);
    }

    // ───────────────────────── 入口配置 ─────────────────────────

    public function testListEntriesIncludesHiddenSortedAndPresented(): void
    {
        $this->repo->seedEntry(array(
            'entry_id' => 1, 'entry_key' => 'product', 'title' => array('zh' => '发布新产品'),
            'link' => '/p', 'visible' => 0, 'sort_order' => 2,
        ));
        $this->repo->seedEntry(array(
            'entry_id' => 2, 'entry_key' => 'sponsor', 'title' => array('zh' => '成为合作伙伴'),
            'link' => '/s', 'visible' => 1, 'sort_order' => 1,
        ));

        $entries = $this->service->listEntries();

        $this->assertCount(2, $entries);
        // 含隐藏项（product visible=0），按 sort_order 升序（sponsor 在前）。
        $this->assertSame('sponsor', $entries[0]['type']);
        $this->assertTrue($entries[0]['visible']);
        $this->assertFalse($entries[1]['visible']);
        // 多语言不降维。
        $this->assertSame(array('zh' => '发布新产品', 'en' => ''), $entries[1]['title']);
    }

    public function testSaveEntryCreatesThenUpdatesByKey(): void
    {
        $created = $this->service->saveEntry('become_exhibitor', array(
            'titleZh'    => '成为峰会展商',
            'titleEn'    => 'Become an Exhibitor',
            'subtitleZh' => '申请展位',
            'helpTextZh' => '约 3 个工作日',
            'icon'       => 'shop',
            'link'       => '/pages/cooperation/exhibitor',
            'visible'    => true,
            'sortOrder'  => 1,
        ));

        $this->assertSame('become_exhibitor', $created['type']);
        $this->assertSame(1, $this->repo->entryCount());

        // 再次保存同 key → upsert（不新增），更新文案。
        $updated = $this->service->saveEntry('become_exhibitor', array(
            'titleZh' => '展商招募',
            'link'    => '/pages/cooperation/exhibitor',
            'visible' => false,
            'sortOrder' => 5,
        ));

        $this->assertSame($created['id'], $updated['id']);
        $this->assertSame(1, $this->repo->entryCount());

        $entries = $this->service->listEntries();
        $this->assertSame(array('zh' => '展商招募', 'en' => ''), $entries[0]['title']);
        $this->assertFalse($entries[0]['visible']);
        $this->assertSame(5, $entries[0]['sortOrder']);
    }

    public function testSaveEntryRejectsUnknownType(): void
    {
        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->saveEntry('not-a-type', array('titleZh' => '标题', 'link' => '/x'));
    }

    public function testSaveEntryRequiresTitleZh(): void
    {
        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->saveEntry('sponsor', array('titleZh' => '', 'link' => '/x'));
    }

    public function testSaveEntryRequiresLink(): void
    {
        $this->expectBiz(Code::BIZ_ERROR);
        $this->service->saveEntry('sponsor', array('titleZh' => '成为合作伙伴', 'link' => ''));
    }

    // ───────────────────────── 辅助 ─────────────────────────

    /**
     * 注入一条申请行（补默认列，便于聚焦被测字段）。
     *
     * @param array<string, mixed> $overrides
     */
    private function seedApplication(int $id, array $overrides): void
    {
        $this->repo->seedApplication(array_merge(array(
            'application_id'   => $id,
            'application_type' => 'become_exhibitor',
            'content_payload'  => array(),
            'audit_status'     => 'pending',
            'created_at'       => '2026-05-20 09:00:00',
        ), $overrides));
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
