<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Exhibitor\ExhibitorAdminService;
use App\Tests\Support\InMemoryExhibitorAdminRepository;
use PHPUnit\Framework\TestCase;

final class ExhibitorAdminServiceTest extends TestCase
{
    private InMemoryExhibitorAdminRepository $repo;

    private ExhibitorAdminService $service;

    protected function setUp(): void
    {
        $this->repo    = new InMemoryExhibitorAdminRepository();
        $this->service = new ExhibitorAdminService($this->repo);
    }

    // ───────────────────────── 展商主体：列表 / 详情 ─────────────────────────

    public function testListExhibitorsReturnsAllSortedAndPresented(): void
    {
        $this->repo->seedExhibitor(array(
            'exhibitor_id' => 1, 'name' => array('zh' => '甲', 'en' => 'A'),
            'sort_order' => 2, 'audit_status' => 'approved', 'publish_status' => 1, 'featured' => 0,
        ));
        $this->repo->seedExhibitor(array(
            'exhibitor_id' => 2, 'name' => array('zh' => '乙', 'en' => 'B'),
            'sort_order' => 1, 'audit_status' => 'pending', 'publish_status' => 0, 'featured' => 1,
        ));

        $list = $this->service->listExhibitors();

        $this->assertCount(2, $list);
        // 按 sort_order 升序：展商 2 在前。
        $this->assertSame('2', $list[0]['id']);
        $this->assertTrue($list[0]['featured']);
        $this->assertFalse($list[0]['publishStatus']);
        $this->assertSame('1', $list[1]['id']);
        $this->assertTrue($list[1]['publishStatus']);
    }

    public function testGetExhibitorMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->getExhibitor('999');
    }

    // ───────────────────────── 展商主体：保存 ─────────────────────────

    public function testSaveExhibitorCreatesWithFullFields(): void
    {
        $result = $this->service->saveExhibitor('', array(
            'sourceExhibitorId' => 'OLD-1',
            'nameZh'            => '星河科技',
            'nameEn'            => 'Galaxy Tech',
            'logo'              => 'https://cdn/logo.png',
            'introZh'           => '简介',
            'introEn'           => 'Intro',
            'category'          => 'startup',
            'venueNameZh'       => 'A 馆',
            'venueNameEn'       => 'Hall A',
            'boothNo'           => 'A-101',
            'auditStatus'       => 'approved',
            'publishStatus'     => true,
            'featured'          => true,
            'sortOrder'         => 5,
            'video'             => 'https://cdn/v.mp4',
            'videoCover'        => 'https://cdn/c.png',
            'website'           => 'https://galaxy.example',
            'email'             => 'hi@galaxy.example',
            'contactNameZh'     => '王经理',
            'contactNameEn'     => 'Mr Wang',
            'contactPhone'      => '+8613800000000',
            'qrs'               => array(array('label' => array('zh' => '公众号', 'en' => 'WeChat'), 'image' => 'https://cdn/qr.png')),
            'benefits'          => array(array('zh' => '免费茶歇', 'en' => 'Free coffee'), array('zh' => '', 'en' => '')),
            'setupGuideDocZh'   => 'https://cdn/guide-zh.pdf',
            'setupGuideDocEn'   => 'https://cdn/guide-en.pdf',
        ));

        $id = (int) $result['id'];
        $this->assertGreaterThan(0, $id);
        $this->assertSame(1, $this->repo->exhibitorCount());

        $row = $this->repo->findExhibitor($id);
        $this->assertNotNull($row);
        $this->assertSame('OLD-1', $row['source_exhibitor_id']);
        $this->assertSame(array('zh' => '星河科技', 'en' => 'Galaxy Tech'), $row['name']);
        $this->assertSame('startup', $row['category']);
        $this->assertSame('approved', $row['audit_status']);
        $this->assertSame(1, $row['publish_status']);
        $this->assertSame(1, $row['featured']);
        $this->assertSame(5, $row['sort_order']);
        $this->assertSame('https://galaxy.example', $row['website']);
        // 二维码归一为 list。
        $this->assertSame('https://cdn/qr.png', $row['qr_code'][0]['image']);
        // 权益空项被剔除，仅保留 1 条。
        $this->assertCount(1, $row['benefit_list']);
        $this->assertSame(array('zh' => '免费茶歇', 'en' => 'Free coffee'), $row['benefit_list'][0]);
        $this->assertSame(array('zh' => 'https://cdn/guide-zh.pdf', 'en' => 'https://cdn/guide-en.pdf'), $row['setup_guide_doc']);
    }

    public function testSaveExhibitorEmptyNameZhThrows422(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveExhibitor('', array('nameZh' => '   '));
    }

    public function testSaveExhibitorInvalidCategoryThrows422(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveExhibitor('', array('nameZh' => '甲', 'category' => 'unknown'));
    }

    public function testSaveExhibitorInvalidAuditStatusThrows422(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveExhibitor('', array('nameZh' => '甲', 'auditStatus' => 'weird'));
    }

    public function testSaveExhibitorEmptyAuditStatusDefaultsToPending(): void
    {
        $result = $this->service->saveExhibitor('', array('nameZh' => '甲'));
        $row    = $this->repo->findExhibitor((int) $result['id']);
        $this->assertSame('pending', $row['audit_status']);
        $this->assertNull($row['source_exhibitor_id']);
        $this->assertNull($row['intro']);
        $this->assertNull($row['benefit_list']);
    }

    public function testSaveExhibitorUpdateExisting(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 7, 'name' => array('zh' => '旧', 'en' => ''), 'audit_status' => 'pending'));

        $result = $this->service->saveExhibitor('7', array('nameZh' => '新名', 'auditStatus' => 'approved', 'publishStatus' => true));

        $this->assertSame('7', $result['id']);
        $row = $this->repo->findExhibitor(7);
        $this->assertSame(array('zh' => '新名', 'en' => ''), $row['name']);
        $this->assertSame('approved', $row['audit_status']);
        $this->assertSame(1, $row['publish_status']);
    }

    public function testSaveExhibitorUpdateMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->saveExhibitor('555', array('nameZh' => '甲'));
    }

    // ───────────────────────── 账号绑定 ─────────────────────────

    public function testBindUserSuccess(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => null));

        $result = $this->service->bindUser('3', '42');

        $this->assertSame('3', $result['exhibitorId']);
        $this->assertSame('42', $result['boundUserId']);
        $this->assertSame(42, $this->repo->findExhibitor(3)['bound_user_id']);
    }

    public function testBindUserInvalidUserThrows422(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => '')));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->bindUser('3', '0');
    }

    public function testBindUserExhibitorAlreadyBoundToOtherThrows422NoTransfer(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => 9));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->bindUser('3', '42');
    }

    public function testBindUserAccountAlreadyBoundToOtherExhibitorThrows422(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => null));
        $this->repo->seedExhibitor(array('exhibitor_id' => 4, 'name' => array('zh' => '丁', 'en' => ''), 'bound_user_id' => 42));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->bindUser('3', '42');
    }

    public function testBindUserIdempotentWhenAlreadyBoundToSame(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => 42));
        $result = $this->service->bindUser('3', '42');
        $this->assertSame('42', $result['boundUserId']);
    }

    public function testUnbindUserClearsBinding(): void
    {
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => 42));
        $result = $this->service->unbindUser('3');
        $this->assertSame('', $result['boundUserId']);
        $this->assertNull($this->repo->findExhibitor(3)['bound_user_id']);
    }

    public function testUnbindUserMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->unbindUser('888');
    }

    // ───────────────────────── 申请审核 ─────────────────────────

    public function testAuditApplicationApproveSetsStatus(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending', 'applicant_user_id' => null));
        $result = $this->service->auditApplication('1', 'approve');
        $this->assertSame('approved', $result['status']);
        $this->assertSame('approved', $this->repo->findApplication(1)['audit_status']);
    }

    public function testAuditApplicationRejectRequiresReason(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending'));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->auditApplication('1', 'reject', '   ');
    }

    public function testAuditApplicationRejectStoresReason(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending'));
        $this->service->auditApplication('1', 'reject', '资料不全');
        $row = $this->repo->findApplication(1);
        $this->assertSame('rejected', $row['audit_status']);
        $this->assertSame('资料不全', $row['reject_reason']);
    }

    public function testAuditApplicationInvalidDecisionThrows422(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending'));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->auditApplication('1', 'maybe');
    }

    public function testAuditApplicationMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->auditApplication('77', 'approve');
    }

    public function testAuditApplicationApproveWithExhibitorBindsAccount(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending', 'applicant_user_id' => 88));
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => ''), 'bound_user_id' => null));

        $this->service->auditApplication('1', 'approve', '', '3');

        $this->assertSame(88, $this->repo->findExhibitor(3)['bound_user_id']);
        $this->assertSame(3, $this->repo->findApplication(1)['bound_exhibitor_id']);
    }

    public function testAuditApplicationApproveWithExhibitorButNoApplicantUserThrows422(): void
    {
        $this->repo->seedApplication(array('application_id' => 1, 'audit_status' => 'pending', 'applicant_user_id' => null));
        $this->repo->seedExhibitor(array('exhibitor_id' => 3, 'name' => array('zh' => '丙', 'en' => '')));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->auditApplication('1', 'approve', '', '3');
    }

    // ───────────────────────── 活动审核 ─────────────────────────

    public function testAuditActivityApproveAndEnableYieldsOpen(): void
    {
        $this->repo->seedActivity(array('exhibitor_activity_id' => 1, 'exhibitor_id' => 3, 'audit_status' => 'pending', 'enabled' => 0));
        $result = $this->service->auditActivity('1', 'approved', true);
        $this->assertSame('approved', $result['auditStatus']);
        $this->assertTrue($result['enabled']);
        $this->assertSame(1, $this->repo->findActivity(1)['enabled']);
    }

    public function testAuditActivityRejectForcesDisabled(): void
    {
        $this->repo->seedActivity(array('exhibitor_activity_id' => 1, 'exhibitor_id' => 3, 'audit_status' => 'approved', 'enabled' => 1));
        $result = $this->service->auditActivity('1', 'rejected', true);
        $this->assertSame('rejected', $result['auditStatus']);
        $this->assertFalse($result['enabled']);
        $this->assertSame(0, $this->repo->findActivity(1)['enabled']);
    }

    public function testAuditActivityInvalidStatusThrows422(): void
    {
        $this->repo->seedActivity(array('exhibitor_activity_id' => 1, 'exhibitor_id' => 3, 'audit_status' => 'pending', 'enabled' => 0));
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->auditActivity('1', 'open', true);
    }

    public function testAuditActivityMissingThrows404(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->auditActivity('66', 'approved', true);
    }
}
