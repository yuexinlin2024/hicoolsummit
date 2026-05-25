<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Notice\NotificationService;
use App\Domain\Social\SocialAdminService;
use App\Tests\Support\InMemoryNoticeRepository;
use App\Tests\Support\InMemorySocialAdminRepository;
use App\Tests\Support\RecordingNotificationPushSender;
use PHPUnit\Framework\TestCase;

/**
 * US-109 社交域后台运营服务单测（处理池筛选 / 处理状态机 / 分配 / 被转达通知 / 联系能力配置写）。
 */
final class SocialAdminServiceTest extends TestCase
{
    private InMemorySocialAdminRepository $repo;

    private InMemoryNoticeRepository $notices;

    private SocialAdminService $service;

    /** 注入的确定性时钟游标（每次取用前自增）。 */
    private int $clock = 1_700_000_000;

    protected function setUp(): void
    {
        $this->repo    = new InMemorySocialAdminRepository();
        $this->notices = new InMemoryNoticeRepository();
        $notifier      = new NotificationService($this->notices, new RecordingNotificationPushSender());
        $this->service = new SocialAdminService($this->repo, $notifier, function (): int {
            return $this->clock += 10;
        });
    }

    // ───────────────────────── 列表 / 筛选 ─────────────────────────

    public function testListIntentionsSerializedAndDescendingByTime(): void
    {
        $this->seedIntention(1, array('created_at' => '2026-05-20 09:00:00'));
        $this->seedIntention(2, array('created_at' => '2026-05-22 09:00:00'));

        $list = $this->service->listIntentions();

        $this->assertCount(2, $list);
        $this->assertSame('2', $list[0]['id']);
        $this->assertSame('1', $list[1]['id']);
        $this->assertSame('pending', $list[0]['status']);
    }

    public function testListIntentionsFilterByTargetAndType(): void
    {
        $this->seedIntention(1, array('target_type' => 'user', 'target_id' => 11, 'intention_type' => 'cooperation'));
        $this->seedIntention(2, array('target_type' => 'exhibitor', 'target_id' => 22, 'intention_type' => 'investment'));
        $this->seedIntention(3, array('target_type' => 'user', 'target_id' => 33, 'intention_type' => 'investment'));

        $this->assertCount(2, $this->service->listIntentions(array('targetType' => 'user')));
        $this->assertCount(1, $this->service->listIntentions(array('targetId' => '22')));
        $this->assertCount(2, $this->service->listIntentions(array('intentionType' => 'investment')));

        $both = $this->service->listIntentions(array('targetType' => 'user', 'intentionType' => 'investment'));
        $this->assertCount(1, $both);
        $this->assertSame('3', $both[0]['id']);
    }

    public function testListIntentionsFilterByStatusAndAssignee(): void
    {
        $this->seedIntention(1, array('process_status' => 'delivered', 'assignee_user_id' => 77));
        $this->seedIntention(2, array('process_status' => 'pending', 'assignee_user_id' => 88));
        $this->seedIntention(3, array('process_status' => 'delivered', 'assignee_user_id' => 88));

        $this->assertCount(2, $this->service->listIntentions(array('status' => 'delivered')));
        $this->assertCount(2, $this->service->listIntentions(array('assigneeUserId' => '88')));

        $both = $this->service->listIntentions(array('status' => 'delivered', 'assigneeUserId' => '88'));
        $this->assertCount(1, $both);
        $this->assertSame('3', $both[0]['id']);
    }

    public function testListIntentionsFilterByNameCompanyCaseInsensitiveSubstring(): void
    {
        $this->seedIntention(1, array('submitter_name' => '林越', 'submitter_company' => 'Acme Tech'));
        $this->seedIntention(2, array('submitter_name' => '王经理', 'submitter_company' => '某科技集团'));

        $this->assertCount(1, $this->service->listIntentions(array('name' => '林')));
        $byCompany = $this->service->listIntentions(array('company' => 'acme'));
        $this->assertCount(1, $byCompany);
        $this->assertSame('1', $byCompany[0]['id']);
    }

    public function testListIntentionsFilterByDateRange(): void
    {
        $this->seedIntention(1, array('created_at' => '2026-05-19 23:00:00'));
        $this->seedIntention(2, array('created_at' => '2026-05-20 12:00:00'));
        $this->seedIntention(3, array('created_at' => '2026-05-21 08:00:00'));

        // dateTo 仅日期 → 含当日 23:59:59（意向 2 当天 12:00 应被纳入）。
        $list = $this->service->listIntentions(array('dateFrom' => '2026-05-20', 'dateTo' => '2026-05-20'));

        $this->assertCount(1, $list);
        $this->assertSame('2', $list[0]['id']);
    }

    // ───────────────────────── 详情 ─────────────────────────

    public function testGetIntentionReturnsDetail(): void
    {
        $this->seedIntention(5, array('submitter_name' => '林越', 'message' => '希望合作', 'submitter_mobile' => '13800138000'));

        $detail = $this->service->getIntention('5');

        $this->assertSame('5', $detail['id']);
        $this->assertSame('林越', $detail['submitterName']);
        $this->assertSame('希望合作', $detail['message']);
        // 处理池为后台跟进场景：提交人手机不脱敏。
        $this->assertSame('13800138000', $detail['submitterMobile']);
    }

    public function testGetIntentionMissingThrows404(): void
    {
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->getIntention('999');
    }

    public function testGetIntentionInvalidIdThrows404(): void
    {
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->getIntention('abc');
    }

    // ───────────────────────── 处理状态机 ─────────────────────────

    public function testProcessDeliverSetsStatusDeliveredAtAndNotifiesSubmitter(): void
    {
        $this->seedIntention(7, array('submitter_user_id' => 501, 'process_status' => 'pending'));

        $result = $this->service->process('7', 'deliver', '已转达给目标方', '', 9);

        $this->assertSame('7', $result['id']);
        $this->assertSame('delivered', $result['status']);

        $row = $this->repo->intention(7);
        $this->assertSame('delivered', $row['process_status']);
        $this->assertNotSame('', (string) $row['delivered_at']);
        $this->assertSame('已转达给目标方', $row['process_remark']);
        $this->assertSame(9, $row['processed_by']);
        $this->assertNotSame('', (string) $row['processed_at']);

        // 「被转达」触发 US-101 通知，发给提交人。
        $notices = $this->notices->listForUser(501);
        $this->assertCount(1, $notices);
        $this->assertSame('connect', $notices[0]['type']);
    }

    public function testProcessDeliverGuestSubmitterDoesNotNotify(): void
    {
        // 游客提交（submitter_user_id 缺省 0）→ 无有效接收人，不发通知，但处理写仍成功。
        $this->seedIntention(8, array('process_status' => 'pending'));

        $result = $this->service->process('8', 'deliver', '', '', 9);

        $this->assertSame('delivered', $result['status']);
        $this->assertSame('delivered', $this->repo->intention(8)['process_status']);
        $this->assertSame(array(), $this->notices->listForUser(0));
    }

    public function testProcessCompleteSetsStatusWithoutDeliveredAtOrNotice(): void
    {
        $this->seedIntention(9, array('submitter_user_id' => 502, 'process_status' => 'delivered'));

        $result = $this->service->process('9', 'complete', '', '', 9);

        $this->assertSame('completed', $result['status']);
        $row = $this->repo->intention(9);
        $this->assertSame('completed', $row['process_status']);
        // complete 不写转达时间、不触发通知。
        $this->assertArrayNotHasKey('delivered_at', $row);
        $this->assertSame(array(), $this->notices->listForUser(502));
    }

    public function testProcessCloseRequiresReason(): void
    {
        $this->seedIntention(10, array('process_status' => 'pending'));

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->process('10', 'close', '', '   ', 9);
    }

    public function testProcessCloseWritesReason(): void
    {
        $this->seedIntention(11, array('process_status' => 'pending'));

        $result = $this->service->process('11', 'close', '', '对方已无意向', 9);

        $this->assertSame('closed', $result['status']);
        $row = $this->repo->intention(11);
        $this->assertSame('closed', $row['process_status']);
        $this->assertSame('对方已无意向', $row['close_reason']);
    }

    public function testProcessInvalidDecisionThrows422(): void
    {
        $this->seedIntention(12, array('process_status' => 'pending'));

        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->process('12', 'nope', '', '', 9);
    }

    public function testProcessMissingIntentionThrows404(): void
    {
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->process('999', 'deliver', '', '', 9);
    }

    public function testProcessWithoutNotifierStillSucceeds(): void
    {
        // 未注入通知器：处理写仍成功，不发通知（旁路）。
        $service = new SocialAdminService($this->repo);
        $this->seedIntention(13, array('submitter_user_id' => 503, 'process_status' => 'pending'));

        $result = $service->process('13', 'deliver', '', '', 9);

        $this->assertSame('delivered', $result['status']);
        $this->assertSame(array(), $this->notices->listForUser(503));
    }

    // ───────────────────────── 分配 ─────────────────────────

    public function testAssignSetsAssigneeUserId(): void
    {
        $this->seedIntention(14, array('process_status' => 'pending'));

        $result = $this->service->assign('14', '77', 9);

        $this->assertSame('14', $result['id']);
        $this->assertSame('77', $result['assigneeUserId']);
        $this->assertSame(77, $this->repo->intention(14)['assignee_user_id']);
    }

    public function testAssignMissingAssigneeThrows422(): void
    {
        $this->seedIntention(15, array('process_status' => 'pending'));

        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->assign('15', '', 9);
    }

    public function testAssignMissingIntentionThrows404(): void
    {
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service->assign('999', '77', 9);
    }

    // ───────────────────────── 联系能力统一配置 ─────────────────────────

    public function testGetContactConfigReturnsDefaultWhenNoCard(): void
    {
        $config = $this->service->getContactConfig('300');

        $this->assertSame('300', $config['userId']);
        $this->assertFalse($config['publishStatus']);
        $this->assertSame(array(), $config['identityTags']);
        $this->assertSame('', $config['affiliatedEntity']);
    }

    public function testGetContactConfigReturnsExistingCard(): void
    {
        $this->repo->seedCard(array(
            'user_id'              => 301,
            'public_email'         => 'vip@example.com',
            'allow_message'        => 1,
            'publish_status'       => 1,
            'identity_tags'        => array('投资机构'),
            'affiliated_entity'    => '某基金',
            'related_exhibitor_id' => 42,
        ));

        $config = $this->service->getContactConfig('301');

        $this->assertSame('301', $config['userId']);
        $this->assertSame('vip@example.com', $config['publicEmail']);
        $this->assertTrue($config['allowMessage']);
        $this->assertTrue($config['publishStatus']);
        $this->assertSame(array('投资机构'), $config['identityTags']);
        $this->assertSame('某基金', $config['affiliatedEntity']);
        $this->assertSame('42', $config['relatedExhibitorId']);
    }

    public function testGetContactConfigInvalidUserThrows422(): void
    {
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->getContactConfig('0');
    }

    public function testSaveContactConfigCreatesCardWhenNone(): void
    {
        $config = $this->service->saveContactConfig('302', array(
            'publicEmail'        => ' speaker@example.com ',
            'allowMessage'       => false,
            'publishStatus'      => true,
            'identityTags'       => array('创业者', '创业者', ' '),
            'affiliatedEntity'   => '某公司',
            'relatedExhibitorId' => '55',
        ));

        $this->assertSame(1, $this->repo->cardCount());
        $this->assertSame('302', $config['userId']);
        $this->assertSame('speaker@example.com', $config['publicEmail']);
        $this->assertFalse($config['allowMessage']);
        $this->assertTrue($config['publishStatus']);
        // 去重 + 去空白空项。
        $this->assertSame(array('创业者'), $config['identityTags']);
        $this->assertSame('某公司', $config['affiliatedEntity']);
        $this->assertSame('55', $config['relatedExhibitorId']);
    }

    public function testSaveContactConfigUpsertDoesNotDuplicate(): void
    {
        $this->repo->seedCard(array('user_id' => 303, 'publish_status' => 0));

        $this->service->saveContactConfig('303', array('publishStatus' => true, 'allowMessage' => true));

        // 同 user_id 不新增（upsert 复用同一行）。
        $this->assertSame(1, $this->repo->cardCount());
        $row = $this->repo->card(303);
        $this->assertSame(1, $row['publish_status']);
    }

    public function testSaveContactConfigEmptyEmailClearsToNull(): void
    {
        $config = $this->service->saveContactConfig('304', array('publicEmail' => ''));

        $this->assertSame('', $config['publicEmail']);
        $this->assertNull($this->repo->card(304)['public_email']);
    }

    public function testSaveContactConfigInvalidUserThrows422(): void
    {
        $this->expectExceptionCode(Code::BIZ_ERROR);
        $this->service->saveContactConfig('0', array());
    }

    // ───────────────────────── 测试辅助 ─────────────────────────

    /**
     * @param array<string, mixed> $overrides
     */
    private function seedIntention(int $id, array $overrides = array()): void
    {
        $this->repo->seedIntention(array_merge(
            array(
                'intention_id'   => $id,
                'target_type'    => 'user',
                'target_id'      => 1,
                'intention_type' => 'other',
                'submitter_name' => '提交人' . $id,
                'process_status' => 'pending',
                'created_at'     => '2026-05-20 10:00:00',
            ),
            $overrides,
        ));
    }
}
