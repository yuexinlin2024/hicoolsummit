<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\SignupService;
use App\Tests\Support\InMemoryActivityRepository;
use App\Tests\Support\InMemoryTicketRepository;
use PHPUnit\Framework\TestCase;

final class SignupServiceTest extends TestCase
{
    private InMemoryActivityRepository $activityRepo;
    private InMemoryTicketRepository $ticketRepo;

    protected function setUp(): void
    {
        $this->activityRepo = new InMemoryActivityRepository();
        $this->ticketRepo   = new InMemoryTicketRepository();
    }

    private function service(): SignupService
    {
        return new SignupService($this->activityRepo, $this->ticketRepo);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function activityRow(int $id, array $overrides = array()): array
    {
        return array_merge(array(
            'activity_id'      => $id,
            'title'            => array('zh' => "活动{$id}", 'en' => "Activity {$id}"),
            'activity_date'    => '2026-08-18',
            'start_time'       => '09:30',
            'end_time'         => '11:00',
            'location'         => array('zh' => '北京', 'en' => 'Beijing'),
            'stage_id'         => 1,
            'signup_status'    => 'open',
            'live_status'      => 'not_started',
            'front_base_count' => 100,
            'signup_enabled'   => 1,
        ), $overrides);
    }

    // ---- 鉴权 / 活动可见性边界 ----

    public function testGuestThrowsUnauthorized(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);

        try {
            $this->service()->submit('1', 0, array());
            $this->fail('游客报名应 401');
        } catch (BizException $e) {
            $this->assertSame(Code::UNAUTHORIZED, $e->getCode());
        }
        $this->assertSame(0, $this->activityRepo->signupCount());
    }

    public function testInvalidActivityIdThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->submit('abc', 11, array());
    }

    public function testMissingActivityThrowsNotFound(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);

        $this->service()->submit('999', 11, array());
    }

    public function testClosedActivityThrowsNotFound(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1, array('signup_enabled' => 0)));
        $this->ticketRepo->seedBoundTicket(11);

        try {
            $this->service()->submit('1', 11, array());
            $this->fail('已关闭活动应 404');
        } catch (BizException $e) {
            $this->assertSame(Code::NOT_FOUND, $e->getCode());
        }
        $this->assertSame(0, $this->activityRepo->signupCount());
    }

    // ---- 购票校验（AC#1：未购票返回需购票标识，不写报名） ----

    public function testNotPurchasedReturnsNeedPurchaseAndWritesNothing(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        // 未 seed 购票 → hasBoundTicket=false。

        $result = $this->service()->submit('1', 11, array());

        $this->assertFalse($result['success']);
        $this->assertTrue($result['needPurchase']);
        $this->assertSame(
            array('zh' => '请先购票后再报名该活动', 'en' => 'Please purchase a ticket before signing up.'),
            $result['message'],
        );
        // 未购票不应写入任何报名记录。
        $this->assertSame(0, $this->activityRepo->signupCount());
        $this->assertNull($this->activityRepo->findSignup(1, 11));
    }

    // ---- 已购票报名成功（AC#1：完成报名并加入我的日程） ----

    public function testPurchasedSignsUpSuccessfully(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);

        $result = $this->service()->submit('1', 11, array());

        $this->assertTrue($result['success']);
        $this->assertFalse($result['needPurchase']);
        $this->assertSame(
            array('zh' => '报名成功！已加入到您的日程', 'en' => 'Signed up! Added to your schedule.'),
            $result['message'],
        );

        // 报名落库（status=1）→ 进入「我的日程」（signedActivityIds 命中）。
        $signup = $this->activityRepo->findSignup(1, 11);
        $this->assertNotNull($signup);
        $this->assertSame(1, (int) $signup['status']);
        $this->assertSame(array(1), $this->activityRepo->signedActivityIds(11, array(1)));
    }

    public function testSignupPersistsFormFieldsMappedToColumns(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);

        $this->service()->submit('1', 11, array(
            'name'     => '张三',
            'phone'    => '13800001111',
            'identity' => 'founder',
            'company'  => 'Acme',
            'title'    => 'CEO',
            'email'    => 'z@a.com',
        ));

        $signup = $this->activityRepo->findSignup(1, 11);
        $this->assertNotNull($signup);
        $this->assertSame('张三', $signup['name']);
        $this->assertSame('13800001111', $signup['phone']);
        // identity 入参映射到 identity_tag 列。
        $this->assertSame('founder', $signup['identity_tag']);
        $this->assertSame('Acme', $signup['company']);
        $this->assertSame('CEO', $signup['title']);
        $this->assertSame('z@a.com', $signup['email']);
    }

    public function testBlankFormFieldsAreNotPersisted(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);

        // 空白 / 缺省项不入库（缺省回退账号资料由展示层决定）。
        $this->service()->submit('1', 11, array('name' => '  ', 'phone' => '', 'company' => '腾讯'));

        $signup = $this->activityRepo->findSignup(1, 11);
        $this->assertNotNull($signup);
        $this->assertArrayNotHasKey('name', $signup);
        $this->assertArrayNotHasKey('phone', $signup);
        $this->assertSame('腾讯', $signup['company']);
    }

    // ---- 幂等（重复报名不新增、取消后可重新报名） ----

    public function testSignupIsIdempotent(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);

        $first  = $this->service()->submit('1', 11, array());
        $second = $this->service()->submit('1', 11, array());

        $this->assertTrue($first['success']);
        $this->assertTrue($second['success']);
        // uniq(activity_id,user_id)：重复报名仍只有一条记录。
        $this->assertSame(1, $this->activityRepo->signupCount());
    }

    public function testReactivatesCancelledSignup(): void
    {
        $this->activityRepo->seedActivity($this->activityRow(1));
        $this->ticketRepo->seedBoundTicket(11);
        // 历史已取消报名（status=0）。
        $this->activityRepo->seedSignup(array('activity_id' => 1, 'user_id' => 11, 'status' => 0));

        $result = $this->service()->submit('1', 11, array());

        $this->assertTrue($result['success']);
        // 重新激活为有效（status=1），不新增行。
        $this->assertSame(1, $this->activityRepo->signupCount());
        $signup = $this->activityRepo->findSignup(1, 11);
        $this->assertNotNull($signup);
        $this->assertSame(1, (int) $signup['status']);
        $this->assertSame(array(1), $this->activityRepo->signedActivityIds(11, array(1)));
    }
}
