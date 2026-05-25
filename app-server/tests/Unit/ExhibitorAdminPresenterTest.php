<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Exhibitor\ExhibitorAdminPresenter;
use PHPUnit\Framework\TestCase;

final class ExhibitorAdminPresenterTest extends TestCase
{
    public function testExhibitorAlwaysOutputsKeysAndKeepsLang(): void
    {
        $out = ExhibitorAdminPresenter::exhibitor(array(
            'exhibitor_id'   => 10,
            'name'           => array('zh' => '甲', 'en' => 'A'),
            'audit_status'   => 'approved',
            'publish_status' => 1,
            'featured'       => 1,
            'sort_order'     => 4,
            'bound_user_id'  => 77,
            'qr_code'        => array(array('label' => array('zh' => '公众号', 'en' => ''), 'image' => 'https://cdn/q.png')),
            'benefit_list'   => array(array('zh' => '权益', 'en' => 'Perk')),
            'setup_guide_doc' => array('zh' => 'https://cdn/g.pdf', 'en' => ''),
        ));

        $this->assertSame('10', $out['id']);
        $this->assertSame(array('zh' => '甲', 'en' => 'A'), $out['name']);
        $this->assertTrue($out['publishStatus']);
        $this->assertTrue($out['featured']);
        $this->assertSame(4, $out['sortOrder']);
        $this->assertSame('77', $out['boundUserId']);
        // 缺省可选键仍输出（空串 / 空 {zh,en}）。
        $this->assertSame('', $out['logo']);
        $this->assertSame(array('zh' => '', 'en' => ''), $out['intro']);
        $this->assertSame('https://cdn/q.png', $out['qrs'][0]['image']);
        $this->assertSame(array('zh' => '权益', 'en' => 'Perk'), $out['benefits'][0]);
        $this->assertSame(array('zh' => 'https://cdn/g.pdf', 'en' => ''), $out['setupGuideDoc']);
    }

    public function testExhibitorUnboundUserYieldsEmptyString(): void
    {
        $out = ExhibitorAdminPresenter::exhibitor(array('exhibitor_id' => 1, 'name' => array('zh' => '甲'), 'bound_user_id' => null));
        $this->assertSame('', $out['boundUserId']);
        $this->assertFalse($out['featured']);
        $this->assertFalse($out['publishStatus']);
    }

    public function testApplicationContract(): void
    {
        $out = ExhibitorAdminPresenter::application(array(
            'application_id'    => 5,
            'application_type'  => 'become_exhibitor',
            'applicant_user_id' => 88,
            'contact_name'      => '王先生',
            'mobile'            => '13800000000',
            'audit_status'      => 'following',
            'bound_exhibitor_id' => 0,
        ));

        $this->assertSame('5', $out['id']);
        $this->assertSame('88', $out['applicantUserId']);
        $this->assertSame('王先生', $out['contactName']);
        $this->assertSame('following', $out['auditStatus']);
        $this->assertSame('', $out['boundExhibitorId']);
        $this->assertSame('', $out['rejectReason']);
    }

    public function testActivityStatusDerivation(): void
    {
        $open = ExhibitorAdminPresenter::activity(array(
            'exhibitor_activity_id' => 1, 'exhibitor_id' => 3,
            'title' => array('zh' => '活动', 'en' => ''), 'audit_status' => 'approved', 'enabled' => 1,
            'start_at' => '2026-09-01 10:00:00',
        ));
        $this->assertSame('open', $open['status']);
        $this->assertTrue($open['enabled']);
        $this->assertSame('2026-09-01 10:00', $open['startTime']);

        $closed = ExhibitorAdminPresenter::activity(array('exhibitor_activity_id' => 2, 'audit_status' => 'approved', 'enabled' => 0, 'title' => array('zh' => 'x')));
        $this->assertSame('closed', $closed['status']);

        $pending = ExhibitorAdminPresenter::activity(array('exhibitor_activity_id' => 3, 'audit_status' => 'pending', 'title' => array('zh' => 'x')));
        $this->assertSame('pending', $pending['status']);

        $rejected = ExhibitorAdminPresenter::activity(array('exhibitor_activity_id' => 4, 'audit_status' => 'rejected', 'enabled' => 1, 'title' => array('zh' => 'x')));
        $this->assertSame('rejected', $rejected['status']);
    }

    public function testSyncLogContract(): void
    {
        $out = ExhibitorAdminPresenter::syncLog(array(
            'sync_log_id'   => 9,
            'cursor_from'   => 'c-1',
            'next_cursor'   => 'c-2',
            'status'        => 'success',
            'total_count'   => 5,
            'created_count' => 2,
            'updated_count' => 1,
            'skipped_count' => 1,
            'failed_count'  => 1,
            'message'       => '同步完成',
        ));

        $this->assertSame('9', $out['id']);
        $this->assertSame('c-1', $out['cursorFrom']);
        $this->assertSame('c-2', $out['nextCursor']);
        $this->assertSame('success', $out['status']);
        $this->assertSame(5, $out['totalCount']);
        $this->assertSame(2, $out['createdCount']);
        $this->assertSame(1, $out['updatedCount']);
        $this->assertSame(1, $out['skippedCount']);
        $this->assertSame(1, $out['failedCount']);
        $this->assertSame('同步完成', $out['message']);
    }
}
