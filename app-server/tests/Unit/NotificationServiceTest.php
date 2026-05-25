<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Notice\NoticeService;
use App\Domain\Notice\NotificationEvents;
use App\Domain\Notice\NotificationService;
use App\Tests\Support\InMemoryNoticeRepository;
use App\Tests\Support\RecordingNotificationPushSender;
use PHPUnit\Framework\TestCase;

final class NotificationServiceTest extends TestCase
{
    private InMemoryNoticeRepository $notices;

    private RecordingNotificationPushSender $pusher;

    protected function setUp(): void
    {
        $this->notices = new InMemoryNoticeRepository();
        $this->pusher = new RecordingNotificationPushSender();
    }

    private function service(?RecordingNotificationPushSender $pusher = null): NotificationService
    {
        return new NotificationService($this->notices, $pusher ?? $this->pusher);
    }

    private function validInput(array $overrides = array()): array
    {
        return array_merge(array(
            'type'          => 'system',
            'title'         => array('zh' => '系统公告', 'en' => 'Announcement'),
            'content'       => array('zh' => '峰会将于明日开幕', 'en' => 'Summit opens tomorrow'),
            'targetUserIds' => array(1),
        ), $overrides);
    }

    // ---- create：admin 创建 / 发送（AC#1）----

    public function testCreateWritesNoticePerTargetAndIsReadable(): void
    {
        $result = $this->service()->create($this->validInput(array('targetUserIds' => array(1, 2, 3))));

        $this->assertSame(3, $result['created']);
        $this->assertCount(3, $result['noticeIds']);
        $this->assertTrue($result['sent']);

        // 写入后可被 US-055 读路径消费（同 NoticeService）。
        $list = (new NoticeService($this->notices))->list(2);
        $this->assertCount(1, $list);
        $this->assertSame('system', $list[0]['type']);
        $this->assertSame(array('zh' => '系统公告', 'en' => 'Announcement'), $list[0]['title']);
        $this->assertFalse($list[0]['read']);
    }

    public function testCreateDefaultsToneByTypeWhenAbsent(): void
    {
        $result = $this->service()->create($this->validInput(array('type' => 'signup', 'targetUserIds' => array(7))));

        $list = (new NoticeService($this->notices))->list(7);
        $this->assertSame('signup', $list[0]['type']);
        $this->assertSame('green', $list[0]['tone']);
        $this->assertSame(1, $result['created']);
    }

    public function testCreateInsiteOnlyDoesNotInvokePusher(): void
    {
        $this->service()->create($this->validInput());

        $this->assertSame(0, $this->pusher->callCount());
    }

    public function testCreateWithExternalChannelsInvokesPusherPerTarget(): void
    {
        $result = $this->service()->create($this->validInput(array(
            'targetUserIds' => array(1, 2),
            'channels'      => array('insite', 'push', 'sms'),
        )));

        // insite 恒含 + 两个外部通道，去重保序。
        $this->assertSame(array('insite', 'push', 'sms'), $result['channels']);
        // 两个目标各投递一次。
        $this->assertSame(2, $this->pusher->callCount());
        $this->assertSame(array('push', 'sms'), $this->pusher->calls[0]['channels']);
        // 推送载荷带 type / 多语言标题内容 / link。
        $this->assertSame('system', $this->pusher->calls[0]['payload']['type']);
        $this->assertSame(array('zh' => '系统公告', 'en' => 'Announcement'), $this->pusher->calls[0]['payload']['title']);
    }

    public function testCreateLinkFallsBackToTargetPage(): void
    {
        $this->service()->create($this->validInput(array(
            'targetUserIds' => array(5),
            'link'          => '',
            'targetPage'    => '/pages/ticket/my-ticket',
        )));

        $list = (new NoticeService($this->notices))->list(5);
        $this->assertSame('/pages/ticket/my-ticket', $list[0]['link']);
    }

    public function testCreatePersistsOptionalRichFields(): void
    {
        $this->service()->create($this->validInput(array(
            'targetUserIds' => array(8),
            'icon'          => 'bell',
            'actionLabel'   => array('zh' => '查看详情', 'en' => 'View'),
            'sender'        => array('zh' => '主办方', 'en' => 'Organizer'),
            'related'       => array(
                'target' => array('zh' => '开幕式', 'en' => 'Opening'),
                'status' => array('zh' => '待参加', 'en' => 'Upcoming'),
                'object' => array('zh' => '', 'en' => ''),
            ),
            'tip'           => array('zh' => '请提前入场', 'en' => 'Arrive early'),
        )));

        $detail = (new NoticeService($this->notices))->list(8)[0];
        $this->assertSame('bell', $detail['icon']);
        $this->assertSame(array('zh' => '查看详情', 'en' => 'View'), $detail['actionLabel']);
        $this->assertSame(array('zh' => '主办方', 'en' => 'Organizer'), $detail['sender']);
        $this->assertSame(array('zh' => '请提前入场', 'en' => 'Arrive early'), $detail['tip']);
        // related 仅保留非空子键（object 全空被省略）。
        $this->assertArrayHasKey('related', $detail);
        $this->assertArrayHasKey('target', $detail['related']);
        $this->assertArrayHasKey('status', $detail['related']);
        $this->assertArrayNotHasKey('object', $detail['related']);
    }

    public function testCreateDeduplicatesTargetUserIds(): void
    {
        $result = $this->service()->create($this->validInput(array('targetUserIds' => array(4, 4, 4))));

        $this->assertSame(1, $result['created']);
    }

    public function testCreateEchoesSendAt(): void
    {
        $result = $this->service()->create($this->validInput(array('sendAt' => '2026-05-25 09:00:00')));

        $this->assertSame('2026-05-25 09:00:00', $result['sendAt']);
    }

    public function testCreateRejectsInvalidType(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->create($this->validInput(array('type' => 'nope')));
    }

    public function testCreateRejectsEmptyTitle(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->create($this->validInput(array('title' => array('zh' => '', 'en' => ''))));
    }

    public function testCreateRejectsEmptyContent(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->create($this->validInput(array('content' => array('zh' => '', 'en' => ''))));
    }

    public function testCreateRejectsEmptyTargets(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->create($this->validInput(array('targetUserIds' => array())));
    }

    public function testCreateRejectsNonPositiveTargetsOnly(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->create($this->validInput(array('targetUserIds' => array(0, -1, 'x'))));
    }

    // ---- emit：业务事件自动生成通知（AC#2）----

    public function testEmitWritesNoticeWithEventType(): void
    {
        $result = $this->service()->emit(NotificationEvents::CARD_EXCHANGE_RESULT, 11, array(
            'content' => array('zh' => '对方已同意交换名片', 'en' => 'Card exchange accepted'),
            'link'    => '/pages/social/audience-card?id=20',
        ));

        $this->assertGreaterThan(0, $result['noticeId']);
        $this->assertSame('card_request', $result['type']);
        $this->assertTrue($result['sent']);

        $list = (new NoticeService($this->notices))->list(11);
        $this->assertCount(1, $list);
        $this->assertSame('card_request', $list[0]['type']);
        $this->assertSame('/pages/social/audience-card?id=20', $list[0]['link']);
    }

    public function testEmitSkipsWhenNoRecipient(): void
    {
        $result = $this->service()->emit(NotificationEvents::SIGNUP_RESULT, 0, array('content' => '报名成功'));

        $this->assertSame(0, $result['noticeId']);
        $this->assertFalse($result['sent']);
        $this->assertTrue($result['skipped']);
        // 无接收人即不写库。
        $this->assertSame(0, $this->notices->countUnread(0));
    }

    public function testEmitThrowsOnUnknownEvent(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->emit('nope', 1, array('content' => '内容'));
    }

    public function testEmitWithPushChannelDeliversAndStillWritesInsite(): void
    {
        $result = $this->service()->emit(NotificationEvents::LIVE_START, 12, array(
            'content'  => array('zh' => '主论坛已开播', 'en' => 'Live started'),
            'channels' => array('insite', 'push'),
        ));

        $this->assertGreaterThan(0, $result['noticeId']);
        $this->assertSame(array('insite', 'push'), $result['channels']);
        $this->assertSame(1, $this->pusher->callCount());
        $this->assertSame(array('push'), $this->pusher->calls[0]['channels']);
    }

    // ---- 旁路推送不阻塞主链路（AC#3）----

    public function testPushFailureDoesNotBlockInsiteWrite(): void
    {
        $failingPusher = new RecordingNotificationPushSender(true);

        $result = $this->service($failingPusher)->create($this->validInput(array(
            'targetUserIds' => array(1),
            'channels'      => array('insite', 'push'),
        )));

        // 推送失败，但站内通知仍写入（主链路不受影响）。
        $this->assertSame(1, $result['created']);
        $this->assertTrue($result['sent']);
        $this->assertCount(1, (new NoticeService($this->notices))->list(1));
        // 投递结果如实反映失败（ok=false）。
        $this->assertFalse($result['delivery'][1][0]['ok']);
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
