<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\InteractionService;
use App\Tests\Support\InMemoryInteractionEventRepository;
use PHPUnit\Framework\TestCase;

final class InteractionServiceTest extends TestCase
{
    /** 共享可变时钟（测试推进时间窗）。 */
    private int $now = 1_700_000_000;

    private InMemoryInteractionEventRepository $events;

    /** 去重时间窗 = 1800s。 */
    private const WINDOW = 1800;

    protected function setUp(): void
    {
        $this->now = 1_700_000_000;
        $this->events = new InMemoryInteractionEventRepository(fn (): int => $this->now);
    }

    private function service(): InteractionService
    {
        return new InteractionService($this->events, self::WINDOW, fn (): int => $this->now);
    }

    // ---- 记录写入 ----

    public function testRecordsCardExposure(): void
    {
        $result = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);

        $this->assertSame(array('recorded' => true), $result);
        $this->assertSame(1, $this->events->count());
        $this->assertSame('card_exposure', $this->events->all()[0]['event_type']);
        $this->assertSame(5, $this->events->all()[0]['actor_user_id']);
    }

    public function testRecordsEmailClickAndFavorite(): void
    {
        $this->service()->track(InteractionService::EVENT_EMAIL_CLICK, 'user', 88, 5);
        $this->service()->track(InteractionService::EVENT_FAVORITE, 'exhibitor', 7, 5);
        $this->service()->track(InteractionService::EVENT_UNFAVORITE, 'exhibitor', 7, 5);

        $this->assertSame(3, $this->events->count());
        $this->assertSame(1, $this->events->countByEventType('email_click'));
        $this->assertSame(1, $this->events->countByEventType('favorite'));
        $this->assertSame(1, $this->events->countByEventType('unfavorite'));
    }

    public function testEmptyTargetTypeDefaultsToUser(): void
    {
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, '', 88, 5);

        $this->assertSame('user', $this->events->all()[0]['target_type']);
    }

    // ---- 曝光去重（按会话 / 时间窗）----

    public function testDedupExposureSameUserWithinWindow(): void
    {
        $first = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);
        $second = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);

        $this->assertSame(array('recorded' => true), $first);
        $this->assertSame(array('recorded' => false), $second);
        $this->assertSame(1, $this->events->count());
    }

    public function testExposureRecordedAgainAfterWindow(): void
    {
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);

        // 推进到时间窗之外。
        $this->now += self::WINDOW + 60;
        $result = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);

        $this->assertSame(array('recorded' => true), $result);
        $this->assertSame(2, $this->events->count());
    }

    public function testDedupExposureByGuestSession(): void
    {
        $first = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, 'sess-1');
        $second = $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, 'sess-1');

        $this->assertSame(array('recorded' => true), $first);
        $this->assertSame(array('recorded' => false), $second);
        $this->assertSame(1, $this->events->count());
    }

    public function testGuestDifferentSessionsNotDeduped(): void
    {
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, 'sess-1');
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, 'sess-2');

        $this->assertSame(2, $this->events->count());
    }

    public function testAnonymousWithoutSessionNotDeduped(): void
    {
        // 无可靠去重键（游客且无 session）→ 不全局误去重，逐次写入。
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, '');
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 0, '');

        $this->assertSame(2, $this->events->count());
    }

    public function testEmailClickNotDeduped(): void
    {
        $this->service()->track(InteractionService::EVENT_EMAIL_CLICK, 'user', 88, 5);
        $this->service()->track(InteractionService::EVENT_EMAIL_CLICK, 'user', 88, 5);

        // 主动动作逐次计数（仅曝光去重）。
        $this->assertSame(2, $this->events->count());
    }

    public function testDifferentTargetsNotDeduped(): void
    {
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 88, 5);
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 99, 5);

        $this->assertSame(2, $this->events->count());
    }

    // ---- 入参校验 ----

    public function testRejectsUnknownEventType(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->track('like', 'user', 88, 5);
    }

    public function testRejectsUnknownTargetType(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'banner', 88, 5);
    }

    public function testRejectsMissingTarget(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->track(InteractionService::EVENT_CARD_EXPOSURE, 'user', 0, 5);
    }

    public function testNothingPersistedWhenInvalid(): void
    {
        try {
            $this->service()->track('like', 'user', 88, 5);
            $this->fail('应因事件类型非法抛出异常');
        } catch (BizException) {
            // 预期
        }

        $this->assertSame(0, $this->events->count());
    }
}
