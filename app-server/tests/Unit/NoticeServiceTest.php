<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Notice\NoticeService;
use App\Tests\Support\InMemoryNoticeRepository;
use PHPUnit\Framework\TestCase;

final class NoticeServiceTest extends TestCase
{
    private InMemoryNoticeRepository $notices;

    protected function setUp(): void
    {
        $this->notices = new InMemoryNoticeRepository();
    }

    private function service(): NoticeService
    {
        return new NoticeService($this->notices);
    }

    // ---- 列表 ----

    public function testListReturnsOnlyOwnerNoticesInDescOrder(): void
    {
        $this->notices->seed(array('user_id' => 1, 'title' => array('zh' => '早', 'en' => ''), 'created_at' => '2026-05-20 08:00:00'));
        $this->notices->seed(array('user_id' => 1, 'title' => array('zh' => '晚', 'en' => ''), 'created_at' => '2026-05-23 10:00:00'));
        $this->notices->seed(array('user_id' => 2, 'title' => array('zh' => '他人', 'en' => ''), 'created_at' => '2026-05-24 10:00:00'));

        $list = $this->service()->list(1);

        $this->assertCount(2, $list);
        // 倒序：晚在前。
        $this->assertSame('晚', $list[0]['title']['zh']);
        $this->assertSame('早', $list[1]['title']['zh']);
    }

    public function testListEmptyWhenNoNotices(): void
    {
        $this->assertSame(array(), $this->service()->list(999));
    }

    public function testListItemsAreSerializedToApiShape(): void
    {
        $this->notices->seed(array(
            'user_id' => 1,
            'type'    => 'signup',
            'title'   => array('zh' => '报名成功', 'en' => 'Signup Confirmed'),
            'is_read' => 1,
        ));

        $list = $this->service()->list(1);

        $this->assertSame('signup', $list[0]['type']);
        $this->assertTrue($list[0]['read']);
        $this->assertSame(array('zh' => '报名成功', 'en' => 'Signup Confirmed'), $list[0]['title']);
    }

    // ---- 详情 + 进详情更新已读 ----

    public function testDetailReturnsNoticeAndMarksRead(): void
    {
        $id = $this->notices->seed(array('user_id' => 1, 'is_read' => 0));

        $detail = $this->service()->detail(1, $id);

        $this->assertTrue($detail['read']);
        // 已落库为已读。
        $this->assertSame(0, $this->notices->countUnread(1));
    }

    public function testDetailAlreadyReadStaysRead(): void
    {
        $id = $this->notices->seed(array('user_id' => 1, 'is_read' => 1));

        $detail = $this->service()->detail(1, $id);

        $this->assertTrue($detail['read']);
    }

    public function testDetailRejectsOtherUsersNotice(): void
    {
        $id = $this->notices->seed(array('user_id' => 2));

        $this->expectBiz(Code::NOT_FOUND);
        // 用户 1 读取用户 2 的通知 → 404（归属校验）。
        $this->service()->detail(1, $id);
    }

    public function testDetailRejectsNonExistentNotice(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        $this->service()->detail(1, 999999);
    }

    public function testDetailDoesNotMarkReadWhenNotOwned(): void
    {
        $id = $this->notices->seed(array('user_id' => 2, 'is_read' => 0));

        try {
            $this->service()->detail(1, $id);
            $this->fail('应因非本人通知抛 404');
        } catch (BizException) {
            // 预期：未越权标记他人通知已读。
        }

        $this->assertSame(1, $this->notices->countUnread(2));
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
