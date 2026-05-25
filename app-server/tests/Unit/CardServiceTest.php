<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\CardService;
use App\Tests\Support\InMemoryActivityRepository;
use App\Tests\Support\InMemoryAudienceCardRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

/**
 * 名片读取服务单测（US-048）：四态可见性闸、已注册/已填姓名过滤、嘉宾交换态、同意后完整联系方式、非嘉宾公开邮箱。
 */
final class CardServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryAudienceCardRepository $cards;
    private InMemoryActivityRepository $activities;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->cards = new InMemoryAudienceCardRepository();
        $this->activities = new InMemoryActivityRepository();
    }

    private function service(): CardService
    {
        return new CardService($this->users, $this->cards, $this->activities);
    }

    /**
     * 预置一名用户（默认观众，已填姓名）。
     *
     * @return int user_id
     */
    private function seedUser(string $role = Role::AUDIENCE, array $overrides = array()): int
    {
        $row = $this->users->create(array_merge(array(
            'mobile'              => '13800138000',
            'email'               => 'demo@hicool.com',
            'real_name'           => '林越',
            'avatar_url'          => 'https://cdn/a.png',
            'organization'        => '海创汇',
            'position'            => '创始人',
            'bio'                 => '简介',
            'role_codes'          => array($role),
            'effective_role_code' => $role,
            'identity_tags'       => array('entrepreneur'),
        ), $overrides));

        return (int) $row['user_id'];
    }

    /**
     * 写入一行名片控制配置（覆盖可见性 / 公开邮箱等控制位，便于测各态）。
     *
     * @param array<string, mixed> $card
     */
    private function seedCard(int $userId, array $card): void
    {
        $this->cards->seedControl($userId, $card);
    }

    // ───────── 已注册 / 已填姓名过滤 ─────────

    public function testNotFoundWhenTargetUserIdInvalid(): void
    {
        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card(0, 100));
    }

    public function testNotFoundWhenUserMissing(): void
    {
        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card(999999, 100));
    }

    public function testNotFoundWhenNameEmpty(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE, array('real_name' => '   '));
        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card($uid, 100));
    }

    // ───────── 非嘉宾默认公开名片 ─────────

    public function testNonGuestDefaultPublicCardVisibleToAnyone(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);

        $card = $this->service()->card($uid, 0); // 游客也能看公开名片

        $this->assertSame((string) $uid, $card['userId']);
        $this->assertSame('林越', $card['name']);
        $this->assertSame('public', $card['visibilityScope']);
        $this->assertFalse($card['isGuest']);
        // 非嘉宾不携带交换态；无公开邮箱 → 无 contact
        $this->assertArrayNotHasKey('exchangeStatus', $card);
        $this->assertArrayNotHasKey('contact', $card);
    }

    public function testNonGuestPublicEmailSurfacedAsContact(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('public_email' => 'pub@example.com'));

        $card = $this->service()->card($uid, 0);

        $this->assertSame(array('email' => 'pub@example.com'), $card['contact']);
    }

    // ───────── 四态可见性闸 ─────────

    public function testPrivateCardNotViewable(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('card_visibility_scope' => 'private'));

        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card($uid, 100));
    }

    public function testDisabledScopeNotViewable(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('card_visibility_scope' => 'disabled'));

        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card($uid, 100));
    }

    public function testDisabledCardStatusNotViewable(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('card_status' => 'disabled', 'card_visibility_scope' => 'public'));

        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->card($uid, 100));
    }

    public function testSignedOnlyRequiresLogin(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('card_visibility_scope' => 'signed_only'));

        // 未登录（viewer=0）→ 401 引导先登录
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $this->service()->card($uid, 0));
    }

    public function testSignedOnlyVisibleToLoggedInUser(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);
        $this->seedCard($uid, array('card_visibility_scope' => 'signed_only'));

        $card = $this->service()->card($uid, 100);

        $this->assertSame('signed_only', $card['visibilityScope']);
    }

    // ───────── 嘉宾：公开我的名片开关主导 ─────────

    public function testGuestPublishedCardIsPublicWithExchangeNone(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);

        $card = $this->service()->card($uid, 100);

        $this->assertTrue($card['isGuest']);
        $this->assertSame('public', $card['visibilityScope']);
        // 已公开嘉宾名片 + 登录查看者无申请记录 → none
        $this->assertSame('none', $card['exchangeStatus']);
        $this->assertArrayNotHasKey('contact', $card);
    }

    public function testGuestUnpublishedCardIsSignedOnlyWithoutExchange(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        // 未发布（默认 publish=0，无名片行）→ signed_only，不展示交换态
        $card = $this->service()->card($uid, 100);

        $this->assertSame('signed_only', $card['visibilityScope']);
        $this->assertArrayNotHasKey('exchangeStatus', $card);
        $this->assertArrayNotHasKey('contact', $card);
    }

    public function testGuestUnpublishedCardRequiresLoginForAnon(): void
    {
        $uid = $this->seedUser(Role::GUEST);

        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $this->service()->card($uid, 0));
    }

    public function testGuestPublicCardForAnonReturnsExchangeNoneNoContact(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);

        $card = $this->service()->card($uid, 0); // 游客可看已公开嘉宾名片

        $this->assertSame('public', $card['visibilityScope']);
        $this->assertSame('none', $card['exchangeStatus']);
        $this->assertArrayNotHasKey('contact', $card);
    }

    public function testGuestExchangeStatusReflectsLatestRequest(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);
        $viewer = 100;
        // 先撤回，再发起 → 最新为 pending
        $this->cards->seedExchangeRequest($viewer, $uid, 'withdrawn');
        $this->cards->seedExchangeRequest($viewer, $uid, 'pending');

        $card = $this->service()->card($uid, $viewer);

        $this->assertSame('pending', $card['exchangeStatus']);
    }

    public function testGuestContactRevealedAfterAgreedAccess(): void
    {
        $uid = $this->seedUser(Role::GUEST, array('mobile' => '13900139000', 'email' => 'guest@example.com'));
        $this->cards->setPublishStatus($uid, true);
        $viewer = 100;
        $this->cards->seedExchangeRequest($viewer, $uid, 'agreed');
        $this->cards->seedContactAccess($uid, $viewer); // speaker=uid, viewer=100

        $card = $this->service()->card($uid, $viewer);

        $this->assertSame('agreed', $card['exchangeStatus']);
        // 同意后完整联系方式（明文不脱敏）
        $this->assertSame('13900139000', $card['contact']['mobile']);
        $this->assertSame('guest@example.com', $card['contact']['email']);
    }

    public function testGuestContactNotRevealedWithoutAccessEvenIfAgreedStatus(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);
        $viewer = 100;
        $this->cards->seedExchangeRequest($viewer, $uid, 'agreed');
        // 未授予 contact_access → 不下发完整联系方式

        $card = $this->service()->card($uid, $viewer);

        $this->assertSame('agreed', $card['exchangeStatus']);
        $this->assertArrayNotHasKey('contact', $card);
    }

    public function testContactAccessIsDirectional(): void
    {
        // viewer 对 uid 的授权不能反向被他人复用
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);
        $this->cards->seedContactAccess($uid, 100);

        // 另一个查看者 200 无授权
        $card = $this->service()->card($uid, 200);
        $this->assertArrayNotHasKey('contact', $card);
    }

    // ───────── 参与议程 ─────────

    public function testAgendaRefsIncludedFromActivityRepo(): void
    {
        $uid = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus($uid, true);
        $this->activities->seedAgendaRefForUser($uid, array(
            'activity_id'   => 1,
            'agenda_title'  => array('zh' => '大模型应用实践', 'en' => 'LLM Practice'),
            'start_time'    => '14:00',
            'activity_date' => '2026-09-17',
            'stage_name'    => array('zh' => '主论坛', 'en' => 'Main Forum'),
        ));

        $card = $this->service()->card($uid, 100);

        $this->assertCount(1, $card['agendaRefs']);
        $this->assertSame('1', $card['agendaRefs'][0]['activityId']);
        $this->assertSame('14:00', $card['agendaRefs'][0]['time']);
    }

    public function testAgendaRefsOmittedWhenNone(): void
    {
        $uid = $this->seedUser(Role::AUDIENCE);

        $card = $this->service()->card($uid, 100);

        $this->assertArrayNotHasKey('agendaRefs', $card);
    }

    /** 断言闭包抛出携带指定错误码的 BizException。 */
    private function assertThrowsWithCode(int $expectedCode, callable $fn): void
    {
        try {
            $fn();
        } catch (BizException $e) {
            $this->assertSame($expectedCode, $e->getCode());

            return;
        }

        $this->fail("期望抛出 BizException(code={$expectedCode})，但未抛出");
    }
}
