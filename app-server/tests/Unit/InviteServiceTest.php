<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Invite\InviteService;
use App\Tests\Support\InMemoryInviteRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class InviteServiceTest extends TestCase
{
    private InMemoryInviteRepository $invites;
    private InMemoryUserRepository $users;

    private const LINK_BASE = 'https://demo.test/invite';
    private const FIXED_CODE = 'FIXEDCODE123';

    protected function setUp(): void
    {
        $this->invites = new InMemoryInviteRepository();
        $this->users = new InMemoryUserRepository();
    }

    /** 注入确定性邀请码生成器 + 固定链接基址，使链接可断言。 */
    private function service(): InviteService
    {
        return new InviteService(
            $this->invites,
            $this->users,
            self::LINK_BASE,
            static fn (): string => self::FIXED_CODE,
        );
    }

    /** 预置一名用户，返回 user_id。 */
    private function seedUser(string $mobile = '13800138000'): int
    {
        $row = $this->users->create(array('mobile' => $mobile, 'real_name' => '林越'));

        return (int) $row['user_id'];
    }

    // ---- staffRelation（员工关联状态） ----

    public function testStaffRelationNotLinkedWhenNoRelation(): void
    {
        $userId = $this->seedUser();

        $result = $this->service()->staffRelation($userId);

        $this->assertSame(array('linked' => false), $result);
    }

    public function testStaffRelationLinkedByUserId(): void
    {
        $userId = $this->seedUser();
        $this->invites->seedStaffRelation(array(
            'user_id'    => $userId,
            'mobile'     => '13800138000',
            'staff_name' => '王运营',
            'department' => '运营部',
        ));

        $result = $this->service()->staffRelation($userId);

        $this->assertTrue($result['linked']);
        $this->assertSame('王运营', $result['staffName']);
        $this->assertSame('运营部', $result['department']);
    }

    public function testStaffRelationLinkedByMobileFallbackWhenUserIdNotWrittenBack(): void
    {
        // 员工尚未回写 user_id（user_id 为 null），仅以 mobile 过渡键登记。
        $userId = $this->seedUser('13900139000');
        $this->invites->seedStaffRelation(array(
            'user_id'    => null,
            'mobile'     => '13900139000',
            'staff_name' => '李员工',
            'department' => '市场部',
        ));

        $result = $this->service()->staffRelation($userId);

        $this->assertTrue($result['linked']);
        $this->assertSame('李员工', $result['staffName']);
    }

    public function testStaffRelationNotLinkedWhenRelationDisabled(): void
    {
        $userId = $this->seedUser();
        $this->invites->seedStaffRelation(array(
            'user_id'    => $userId,
            'status'     => 0, // 禁用 → 视作未命中
            'staff_name' => '禁用员工',
        ));

        $result = $this->service()->staffRelation($userId);

        $this->assertSame(array('linked' => false), $result);
    }

    public function testStaffRelationOmitsEmptyNameAndDepartment(): void
    {
        $userId = $this->seedUser();
        $this->invites->seedStaffRelation(array(
            'user_id'    => $userId,
            'staff_name' => '  ',
            'department' => null,
        ));

        $result = $this->service()->staffRelation($userId);

        $this->assertSame(array('linked' => true), $result);
    }

    public function testStaffRelationNotLinkedForGuestUserId(): void
    {
        $result = $this->service()->staffRelation(0);

        $this->assertSame(array('linked' => false), $result);
    }

    // ---- generate（邀请生成） ----

    public function testGenerateReturnsLinkWithQrContentEqualToLink(): void
    {
        $userId = $this->seedUser();

        $result = $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
        ));

        $this->assertArrayHasKey('link', $result);
        $this->assertArrayHasKey('qrContent', $result);
        // 二维码内容 = 邀请链接
        $this->assertSame($result['link'], $result['qrContent']);
        $this->assertStringStartsWith(self::LINK_BASE . '?', $result['link']);
        $this->assertStringContainsString('code=' . self::FIXED_CODE, $result['link']);
        $this->assertStringContainsString('p=h5', $result['link']);
        $this->assertStringContainsString('lang=zh', $result['link']);
        $this->assertStringContainsString('to=' . rawurlencode('/pages/index/index'), $result['link']);
    }

    public function testGeneratePersistsInviteRecordWithCodeAndAttribution(): void
    {
        $userId = $this->seedUser();

        $this->service()->generate($userId, array(
            'pageType'   => 'mp',
            'lang'       => 'en',
            'targetPage' => '/pages/activity/list',
            'remark'     => '朋友圈推广',
        ));

        $records = $this->invites->inviteRecords();
        $this->assertCount(1, $records);
        $record = $records[0];
        $this->assertSame(self::FIXED_CODE, $record['invite_code']);
        $this->assertSame($userId, $record['inviter_user_id']);
        $this->assertSame('mp', $record['page_type']);
        $this->assertSame('en', $record['lang']);
        $this->assertSame('/pages/activity/list', $record['target_page']);
        $this->assertSame('not_visited', $record['visit_status']);
        $this->assertSame('朋友圈推广', $record['remark']);
        // 非内部员工 → 归因快照为空
        $this->assertSame(0, $record['is_internal_staff']);
        $this->assertNull($record['staff_name']);
        $this->assertNull($record['staff_department']);
    }

    public function testGenerateSnapshotsStaffAttributionWhenInviterIsInternalStaff(): void
    {
        $userId = $this->seedUser();
        $this->invites->seedStaffRelation(array(
            'user_id'    => $userId,
            'staff_name' => '王运营',
            'department' => '运营部',
        ));

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
        ));

        $record = $this->invites->inviteRecords()[0];
        $this->assertSame(1, $record['is_internal_staff']);
        $this->assertSame('王运营', $record['staff_name']);
        $this->assertSame('运营部', $record['staff_department']);
    }

    public function testGenerateDefaultsLangToZhWhenMissing(): void
    {
        $userId = $this->seedUser();

        $result = $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'targetPage' => '/pages/index/index',
        ));

        $this->assertStringContainsString('lang=zh', $result['link']);
        $this->assertSame('zh', $this->invites->inviteRecords()[0]['lang']);
    }

    public function testGenerateStoresNullRemarkWhenBlank(): void
    {
        $userId = $this->seedUser();

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
            'remark'     => '   ',
        ));

        $this->assertNull($this->invites->inviteRecords()[0]['remark']);
    }

    public function testGenerateRejectsInvalidPageType(): void
    {
        $userId = $this->seedUser();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);

        $this->service()->generate($userId, array(
            'pageType'   => 'unknown',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
        ));
    }

    public function testGenerateRejectsInvalidLang(): void
    {
        $userId = $this->seedUser();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'fr',
            'targetPage' => '/pages/index/index',
        ));
    }

    public function testGenerateRejectsEmptyTargetPage(): void
    {
        $userId = $this->seedUser();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '   ',
        ));
    }

    public function testGenerateRejectsTooLongTargetPage(): void
    {
        $userId = $this->seedUser();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => str_repeat('a', 513),
        ));
    }

    public function testGenerateRejectsTooLongRemark(): void
    {
        $userId = $this->seedUser();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);

        $this->service()->generate($userId, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
            'remark'     => str_repeat('b', 513),
        ));
    }

    public function testGenerateRequiresLogin(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::UNAUTHORIZED);

        $this->service()->generate(0, array(
            'pageType'   => 'h5',
            'lang'       => 'zh',
            'targetPage' => '/pages/index/index',
        ));
    }

    // ---- records（我的邀请记录） ----

    public function testRecordsEmptyForGuest(): void
    {
        $this->assertSame(array(), $this->service()->records(0));
    }

    public function testRecordsEmptyWhenNoOwnRecords(): void
    {
        $userId = $this->seedUser();

        $this->assertSame(array(), $this->service()->records($userId));
    }

    public function testRecordsReturnsOnlyOwnRecordsNewestFirst(): void
    {
        $userId = $this->seedUser();

        // 本人两条（创建时间不同）+ 他人一条（应被过滤）。
        $this->invites->seedInviteRecord(array(
            'inviter_user_id' => $userId,
            'invite_code'     => 'older',
            'created_at'      => '2026-08-09 09:00:00',
        ));
        $this->invites->seedInviteRecord(array(
            'inviter_user_id' => $userId,
            'invite_code'     => 'newer',
            'created_at'      => '2026-08-11 10:00:00',
        ));
        $this->invites->seedInviteRecord(array(
            'inviter_user_id' => $userId + 999,
            'invite_code'     => 'someone-else',
            'created_at'      => '2026-08-12 10:00:00',
        ));

        $records = $this->service()->records($userId);

        $this->assertCount(2, $records);
        // 发起时间倒序：newer 在前。
        $this->assertSame('2026-08-11 10:00:00', $records[0]['createdAt']);
        $this->assertSame('2026-08-09 09:00:00', $records[1]['createdAt']);
    }

    public function testRecordsMapsAttributionStatusAndOptionalFields(): void
    {
        $userId = $this->seedUser();

        // 内部员工归因 + 已注册成功（含 remark / success_at）。
        $this->invites->seedInviteRecord(array(
            'inviter_user_id'   => $userId,
            'page_type'         => 'mp',
            'lang'              => 'en',
            'target_page'       => '/pages/activity/list',
            'visit_status'      => 'registered',
            'is_internal_staff' => 1,
            'staff_name'        => '王运营',
            'staff_department'  => '运营部',
            'remark'            => '朋友圈推广',
            'success_at'        => '2026-08-10 12:00:00',
            'created_at'        => '2026-08-09 09:00:00',
        ));

        $record = $this->service()->records($userId)[0];

        $this->assertSame('mp', $record['pageType']);
        $this->assertSame('en', $record['lang']);
        $this->assertSame('/pages/activity/list', $record['targetPage']);
        $this->assertSame('registered', $record['status']);
        $this->assertTrue($record['isInternalStaff']);
        $this->assertSame('王运营', $record['staffName']);
        $this->assertSame('运营部', $record['department']);
        $this->assertSame('朋友圈推广', $record['remark']);
        $this->assertSame('2026-08-10 12:00:00', $record['succeededAt']);
    }

    public function testRecordsOmitsEmptyOptionalFieldsForNonStaffPending(): void
    {
        $userId = $this->seedUser();

        // 非内部员工 + 未访问（无 staff/remark/success_at）。
        $this->invites->seedInviteRecord(array(
            'inviter_user_id'   => $userId,
            'is_internal_staff' => 0,
            'visit_status'      => 'not_visited',
        ));

        $record = $this->service()->records($userId)[0];

        $this->assertFalse($record['isInternalStaff']);
        $this->assertSame('not_visited', $record['status']);
        $this->assertArrayNotHasKey('staffName', $record);
        $this->assertArrayNotHasKey('department', $record);
        $this->assertArrayNotHasKey('remark', $record);
        $this->assertArrayNotHasKey('succeededAt', $record);
    }
}
