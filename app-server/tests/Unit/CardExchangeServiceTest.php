<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\CardExchangeService;
use App\Tests\Support\InMemoryAudienceCardRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

/**
 * 名片交换服务单测（US-050）：发起（已公开嘉宾闸 / 幂等 / 再次发起）、撤回、同意（生成授权）/拒绝、
 * 归属校验、已处理拦截、登录与参数边界。
 */
final class CardExchangeServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryAudienceCardRepository $cards;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->cards = new InMemoryAudienceCardRepository();
    }

    private function service(): CardExchangeService
    {
        return new CardExchangeService($this->users, $this->cards);
    }

    /** 预置一名用户，返回 user_id。 */
    private function seedUser(string $role = Role::AUDIENCE, string $name = '林越'): int
    {
        $row = $this->users->create(array(
            'mobile'              => '13800138000',
            'email'               => 'demo@hicool.com',
            'real_name'           => $name,
            'role_codes'          => array($role),
            'effective_role_code' => $role,
        ));

        return (int) $row['user_id'];
    }

    /** 预置一名【已公开名片的嘉宾】，返回 user_id。 */
    private function seedPublishedGuest(): int
    {
        $uid = $this->seedUser(Role::GUEST, '陈嘉宾');
        $this->cards->seedControl($uid, array(
            'card_status'           => 'active',
            'publish_status'        => 1,
            'card_visibility_scope' => 'public',
        ));

        return $uid;
    }

    private function assertThrowsWithCode(int $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail('应抛出 BizException（code=' . $code . '）');
        } catch (BizException $e) {
            $this->assertSame($code, $e->getCode());
        }
    }

    // ───────── 发起 ─────────

    public function testRequestCreatesPendingToPublishedGuest(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();

        $result = $this->service()->request($applicant, $target, '想交换名片');

        $this->assertSame(array('status' => 'pending'), $result);
        $row = $this->cards->findLatestExchangeRequest($applicant, $target);
        $this->assertNotNull($row);
        $this->assertSame('pending', $row['status']);
        $this->assertSame('想交换名片', $row['apply_message']);
    }

    public function testRequestBlankMessageStoredAsNull(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();

        $this->service()->request($applicant, $target, '   ');

        $row = $this->cards->findLatestExchangeRequest($applicant, $target);
        $this->assertNull($row['apply_message']);
    }

    public function testRequestRejectsGuestNotLoggedIn(): void
    {
        $target = $this->seedPublishedGuest();
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $this->service()->request(0, $target, null));
    }

    public function testRequestRejectsMissingTarget(): void
    {
        $applicant = $this->seedUser();
        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->request($applicant, 0, null));
    }

    public function testRequestRejectsSelf(): void
    {
        $uid = $this->seedPublishedGuest();
        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->request($uid, $uid, null));
    }

    public function testRequestRejectsNonExistentTarget(): void
    {
        $applicant = $this->seedUser();
        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->request($applicant, 999999, null));
    }

    public function testRequestRejectsNonGuestTarget(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedUser(Role::AUDIENCE, '观众甲'); // 非嘉宾
        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->request($applicant, $target, null));
    }

    public function testRequestRejectsGuestWithUnpublishedCard(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedUser(Role::GUEST, '未公开嘉宾');
        $this->cards->seedControl($target, array('publish_status' => 0)); // 未公开名片

        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->request($applicant, $target, null));
    }

    public function testRequestRejectsGuestWithDisabledCard(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedUser(Role::GUEST, '禁用名片嘉宾');
        $this->cards->seedControl($target, array('publish_status' => 1, 'card_status' => 'disabled'));

        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->request($applicant, $target, null));
    }

    public function testRequestIdempotentWhenAlreadyPending(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();

        $this->service()->request($applicant, $target, null);
        $second = $this->service()->request($applicant, $target, null);

        $this->assertSame(array('status' => 'pending'), $second);
        // 不重复创建：同对仅一条记录。
        $this->assertSame(1, $this->countRequests($applicant, $target));
    }

    public function testRequestReturnsAgreedWhenAlreadyAgreed(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $this->cards->seedExchangeRequest($applicant, $target, 'agreed');

        $result = $this->service()->request($applicant, $target, null);

        $this->assertSame(array('status' => 'agreed'), $result);
        $this->assertSame(1, $this->countRequests($applicant, $target)); // 不新增
    }

    public function testRequestAllowedAgainAfterWithdrawn(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $this->cards->seedExchangeRequest($applicant, $target, 'withdrawn');

        $result = $this->service()->request($applicant, $target, null);

        $this->assertSame(array('status' => 'pending'), $result);
        $this->assertSame(2, $this->countRequests($applicant, $target)); // 撤回后再次发起 → 新增一条
    }

    public function testRequestAllowedAgainAfterRejected(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $this->cards->seedExchangeRequest($applicant, $target, 'rejected');

        $result = $this->service()->request($applicant, $target, null);

        $this->assertSame(array('status' => 'pending'), $result);
        $this->assertSame(2, $this->countRequests($applicant, $target));
    }

    // ───────── 撤回 ─────────

    public function testWithdrawPendingRequest(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $this->service()->request($applicant, $target, null);

        $result = $this->service()->withdraw($applicant, $target);

        $this->assertSame(array('status' => 'withdrawn'), $result);
        $this->assertSame('withdrawn', $this->cards->latestExchangeStatus($applicant, $target));
    }

    public function testWithdrawRejectsWhenNoPending(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();

        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->withdraw($applicant, $target));
    }

    public function testWithdrawRejectsWhenAlreadyAgreed(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $this->cards->seedExchangeRequest($applicant, $target, 'agreed');

        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->withdraw($applicant, $target));
    }

    public function testWithdrawRejectsGuestNotLoggedIn(): void
    {
        $target = $this->seedPublishedGuest();
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $this->service()->withdraw(0, $target));
    }

    // ───────── 同意 / 拒绝 ─────────

    public function testRespondAgreeSetsAgreedAndGrantsContactAccess(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        $result = $this->service()->respond($target, $requestId, 'agree');

        $this->assertSame(array('status' => 'agreed'), $result);
        $this->assertSame('agreed', $this->cards->findExchangeRequest($requestId)['status']);
        // 同意后生成长期授权：申请人可查看嘉宾完整联系方式。
        $this->assertTrue($this->cards->hasActiveContactAccess($target, $applicant));
    }

    public function testRespondRejectSetsRejectedAndNoContactAccess(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        $result = $this->service()->respond($target, $requestId, 'reject');

        $this->assertSame(array('status' => 'rejected'), $result);
        $this->assertSame('rejected', $this->cards->findExchangeRequest($requestId)['status']);
        $this->assertFalse($this->cards->hasActiveContactAccess($target, $applicant));
    }

    public function testRespondRecordsProcessedBy(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        $this->service()->respond($target, $requestId, 'agree');

        $this->assertSame($target, $this->cards->findExchangeRequest($requestId)['processed_by']);
    }

    public function testRespondRejectsNonTargetUser(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $other = $this->seedUser(Role::GUEST, '别的嘉宾');
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        // 别人发我的申请仅嘉宾本人可处理：非 target 处理 → 403。
        $this->assertThrowsWithCode(Code::FORBIDDEN, fn () => $this->service()->respond($other, $requestId, 'agree'));
        $this->assertSame('pending', $this->cards->findExchangeRequest($requestId)['status']);
    }

    public function testRespondRejectsAlreadyProcessed(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'agreed');

        $this->assertThrowsWithCode(Code::BIZ_ERROR, fn () => $this->service()->respond($target, $requestId, 'reject'));
    }

    public function testRespondRejectsMissingRequest(): void
    {
        $target = $this->seedPublishedGuest();
        $this->assertThrowsWithCode(Code::NOT_FOUND, fn () => $this->service()->respond($target, 999999, 'agree'));
    }

    public function testRespondRejectsInvalidDecision(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        $this->assertThrowsWithCode(Code::BAD_REQUEST, fn () => $this->service()->respond($target, $requestId, 'maybe'));
    }

    public function testRespondRejectsGuestNotLoggedIn(): void
    {
        $applicant = $this->seedUser();
        $target = $this->seedPublishedGuest();
        $requestId = $this->cards->seedExchangeRequest($applicant, $target, 'pending');

        $this->assertThrowsWithCode(Code::UNAUTHORIZED, fn () => $this->service()->respond(0, $requestId, 'agree'));
    }

    /** 统计同对（申请人→目标）的申请记录条数（验幂等 / 再次发起）。 */
    private function countRequests(int $applicant, int $target): int
    {
        return $this->cards->exchangeRequestCount($applicant, $target);
    }
}
