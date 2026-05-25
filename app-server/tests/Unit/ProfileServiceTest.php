<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\User\ProfileService;
use App\Domain\User\ProfileView;
use App\Tests\Support\InMemoryAudienceCardRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class ProfileServiceTest extends TestCase
{
    private InMemoryUserRepository $users;
    private InMemoryAudienceCardRepository $cards;

    protected function setUp(): void
    {
        $this->users = new InMemoryUserRepository();
        $this->cards = new InMemoryAudienceCardRepository();
    }

    private function service(): ProfileService
    {
        return new ProfileService($this->users, $this->cards);
    }

    /**
     * 预置一名用户。
     *
     * @return array<string, mixed>
     */
    private function seedUser(string $role = Role::AUDIENCE, array $overrides = array()): array
    {
        return $this->users->create(array_merge(array(
            'mobile'              => '13800138000',
            'email'               => 'demo@hicool.com',
            'real_name'           => '林越',
            'avatar_url'          => 'https://cdn/old.png',
            'organization'        => '海创汇',
            'position'            => '创始人',
            'bio'                 => '原简介',
            'role_codes'          => array(Role::AUDIENCE, $role),
            'effective_role_code' => $role,
            'role_source'         => 'admin',
            'identity_tags'       => array('entrepreneur'),
            'status'              => 1,
            'lang'                => 'zh',
        ), $overrides));
    }

    // ---- profile (读取) ----

    public function testProfileReturnsRowAndCardPublicFalseForGuestWithoutCard(): void
    {
        $seeded = $this->seedUser(Role::GUEST);

        $view = $this->service()->profile((int) $seeded['user_id']);

        $this->assertInstanceOf(ProfileView::class, $view);
        $this->assertSame('林越', $view->userRow['real_name']);
        // 嘉宾无名片行 → cardPublic 默认 false（携带，非 null）
        $this->assertFalse($view->cardPublic);
    }

    public function testProfileReturnsCardPublicTrueForGuestWithPublishedCard(): void
    {
        $seeded = $this->seedUser(Role::GUEST);
        $this->cards->setPublishStatus((int) $seeded['user_id'], true);

        $view = $this->service()->profile((int) $seeded['user_id']);

        $this->assertTrue($view->cardPublic);
    }

    public function testProfileCardPublicIsNullForNonGuest(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);
        // 即便存在名片行，非嘉宾出参也不携带 cardPublic（null）
        $this->cards->setPublishStatus((int) $seeded['user_id'], true);

        $view = $this->service()->profile((int) $seeded['user_id']);

        $this->assertNull($view->cardPublic);
    }

    public function testProfileRejectsGuestUserId(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->profile(0);
        });
    }

    public function testProfileRejectsUnknownUser(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->profile(999999);
        });
    }

    // ---- update (更新白名单字段) ----

    public function testUpdateWritesWhitelistedProfileColumns(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $view = $this->service()->update((int) $seeded['user_id'], array(
            'name'         => '新名字',
            'avatar'       => 'https://cdn/new.png',
            'company'      => '新单位',
            'title'        => '新职务',
            'bio'          => '新简介',
            'identityTags' => array('investor', 'media'),
        ));

        $this->assertSame('新名字', $view->userRow['real_name']);
        $this->assertSame('https://cdn/new.png', $view->userRow['avatar_url']);
        $this->assertSame('新单位', $view->userRow['organization']);
        $this->assertSame('新职务', $view->userRow['position']);
        $this->assertSame('新简介', $view->userRow['bio']);
        $this->assertSame(array('investor', 'media'), $view->userRow['identity_tags']);
        // 持久化校验
        $persisted = $this->users->findById((int) $seeded['user_id']);
        $this->assertSame('新名字', $persisted['real_name']);
        $this->assertSame(array('investor', 'media'), $persisted['identity_tags']);
    }

    public function testUpdateDoesNotChangeEffectiveRole(): void
    {
        $seeded = $this->seedUser(Role::GUEST);

        $this->service()->update((int) $seeded['user_id'], array(
            'name'         => '改名',
            'identityTags' => array('audience', 'government'),
        ));

        $persisted = $this->users->findById((int) $seeded['user_id']);
        // 身份标签仅展示，绝不改写角色（FR-4）
        $this->assertSame(Role::GUEST, $persisted['effective_role_code']);
        $this->assertSame(array(Role::AUDIENCE, Role::GUEST), $persisted['role_codes']);
        $this->assertSame('admin', $persisted['role_source']);
        $this->assertSame(array('audience', 'government'), $persisted['identity_tags']);
    }

    public function testUpdateOnlyTouchesProvidedFields(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->service()->update((int) $seeded['user_id'], array('bio' => '只改简介'));

        $persisted = $this->users->findById((int) $seeded['user_id']);
        $this->assertSame('只改简介', $persisted['bio']);
        // 其余字段保持不变
        $this->assertSame('林越', $persisted['real_name']);
        $this->assertSame('海创汇', $persisted['organization']);
        $this->assertSame(array('entrepreneur'), $persisted['identity_tags']);
    }

    public function testUpdateTrimsStringFields(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $view = $this->service()->update((int) $seeded['user_id'], array('name' => '  空白  '));

        $this->assertSame('空白', $view->userRow['real_name']);
    }

    public function testUpdateRejectsInvalidIdentityTag(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, function () use ($seeded): void {
            $this->service()->update((int) $seeded['user_id'], array(
                'identityTags' => array('entrepreneur', 'not_a_real_tag'),
            ));
        });
        // 非法标签整体拒绝，不部分写入
        $persisted = $this->users->findById((int) $seeded['user_id']);
        $this->assertSame(array('entrepreneur'), $persisted['identity_tags']);
    }

    public function testUpdateRejectsNonStringField(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, function () use ($seeded): void {
            $this->service()->update((int) $seeded['user_id'], array('name' => array('x')));
        });
    }

    public function testUpdateRejectsOverlongField(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, function () use ($seeded): void {
            $this->service()->update((int) $seeded['user_id'], array(
                'title' => str_repeat('字', 129), // position 上限 128
            ));
        });
    }

    // ---- update email（格式 + 唯一性）----

    public function testUpdateAcceptsNewUniqueEmail(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $view = $this->service()->update((int) $seeded['user_id'], array('email' => 'new@hicool.com'));

        $this->assertSame('new@hicool.com', $view->userRow['email']);
    }

    public function testUpdateAcceptsSameEmailForSelf(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $view = $this->service()->update((int) $seeded['user_id'], array('email' => 'demo@hicool.com'));

        $this->assertSame('demo@hicool.com', $view->userRow['email']);
    }

    public function testUpdateRejectsEmailTakenByAnother(): void
    {
        $other = $this->users->create(array(
            'email'               => 'taken@hicool.com',
            'role_codes'          => array(Role::AUDIENCE),
            'effective_role_code' => Role::AUDIENCE,
        ));
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::ACCOUNT_EXISTS, function () use ($seeded): void {
            $this->service()->update((int) $seeded['user_id'], array('email' => 'taken@hicool.com'));
        });
        $this->assertNotSame('taken@hicool.com', $this->users->findById((int) $seeded['user_id'])['email']);
    }

    public function testUpdateRejectsInvalidEmail(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);

        $this->assertThrowsWithCode(Code::BAD_REQUEST, function () use ($seeded): void {
            $this->service()->update((int) $seeded['user_id'], array('email' => 'not-an-email'));
        });
    }

    // ---- update cardPublic（嘉宾专属开关）----

    public function testGuestCanPublishCard(): void
    {
        $seeded = $this->seedUser(Role::GUEST);
        $userId = (int) $seeded['user_id'];

        $view = $this->service()->update($userId, array('cardPublic' => true));

        $this->assertTrue($view->cardPublic);
        // 持久化至名片仓储
        $card = $this->cards->findByUserId($userId);
        $this->assertSame(1, (int) $card['publish_status']);
    }

    public function testGuestCanUnpublishCard(): void
    {
        $seeded = $this->seedUser(Role::GUEST);
        $userId = (int) $seeded['user_id'];
        $this->cards->setPublishStatus($userId, true);

        $view = $this->service()->update($userId, array('cardPublic' => false));

        $this->assertFalse($view->cardPublic);
        $this->assertSame(0, (int) $this->cards->findByUserId($userId)['publish_status']);
    }

    public function testGuestUpdateWithoutCardPublicReflectsCurrentState(): void
    {
        $seeded = $this->seedUser(Role::GUEST);
        $userId = (int) $seeded['user_id'];
        $this->cards->setPublishStatus($userId, true);

        // 本次只改简介、不传 cardPublic → 出参仍反映当前持久态（true）
        $view = $this->service()->update($userId, array('bio' => '改简介'));

        $this->assertTrue($view->cardPublic);
    }

    public function testNonGuestCannotSetCardPublic(): void
    {
        $seeded = $this->seedUser(Role::AUDIENCE);
        $userId = (int) $seeded['user_id'];

        $this->assertThrowsWithCode(Code::FORBIDDEN, function () use ($userId): void {
            $this->service()->update($userId, array('cardPublic' => true));
        });
        // 非嘉宾不写名片仓储
        $this->assertNull($this->cards->findByUserId($userId));
    }

    public function testUpdateRejectsGuestUserId(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->update(0, array('name' => 'x'));
        });
    }

    public function testUpdateRejectsUnknownUser(): void
    {
        $this->assertThrowsWithCode(Code::UNAUTHORIZED, function (): void {
            $this->service()->update(999999, array('name' => 'x'));
        });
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
