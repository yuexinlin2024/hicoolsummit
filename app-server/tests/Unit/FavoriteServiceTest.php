<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\FavoriteService;
use App\Tests\Support\InMemoryExhibitorRepository;
use App\Tests\Support\InMemoryFavoriteRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class FavoriteServiceTest extends TestCase
{
    private InMemoryFavoriteRepository $favorites;
    private InMemoryUserRepository $users;
    private InMemoryExhibitorRepository $exhibitors;

    protected function setUp(): void
    {
        $this->favorites = new InMemoryFavoriteRepository();
        $this->users = new InMemoryUserRepository();
        $this->exhibitors = new InMemoryExhibitorRepository();
    }

    private function service(): FavoriteService
    {
        return new FavoriteService($this->favorites, $this->users, $this->exhibitors);
    }

    /** 预置一名目标用户，返回 user_id。 */
    private function seedTarget(string $name = '陈嘉宾'): int
    {
        $row = $this->users->create(array('mobile' => '13800138000', 'real_name' => $name));

        return (int) $row['user_id'];
    }

    // ---- 收藏 / 取消收藏（用户） ----

    public function testFavoriteReturnsTrueAndPersists(): void
    {
        $target = $this->seedTarget();

        $result = $this->service()->toggle(5, 'user', $target, true);

        $this->assertSame(array('favorited' => true), $result);
        $this->assertTrue($this->favorites->isFavorited(5, 'user', $target));
    }

    public function testUnfavoriteReturnsFalseAndPersists(): void
    {
        $target = $this->seedTarget();
        $this->service()->toggle(5, 'user', $target, true);

        $result = $this->service()->toggle(5, 'user', $target, false);

        $this->assertSame(array('favorited' => false), $result);
        $this->assertFalse($this->favorites->isFavorited(5, 'user', $target));
    }

    public function testToggleIsIdempotentNoDuplicateRecords(): void
    {
        $target = $this->seedTarget();

        $this->service()->toggle(5, 'user', $target, true);
        $this->service()->toggle(5, 'user', $target, true);
        $this->service()->toggle(5, 'user', $target, false);

        // 同一 (user, target) 始终一条记录（幂等切换）。
        $this->assertSame(1, $this->favorites->recordCount());
        $this->assertFalse($this->favorites->isFavorited(5, 'user', $target));
    }

    public function testFavoritesByDifferentUsersAreIndependent(): void
    {
        $target = $this->seedTarget();

        $this->service()->toggle(5, 'user', $target, true);
        $this->service()->toggle(6, 'user', $target, true);
        $this->service()->toggle(5, 'user', $target, false);

        $this->assertFalse($this->favorites->isFavorited(5, 'user', $target));
        $this->assertTrue($this->favorites->isFavorited(6, 'user', $target));
        $this->assertSame(2, $this->favorites->recordCount());
    }

    /** 缺省目标类型为 user（前端 toggleFavorite(userId,...) 不传 targetType 时仍按用户收藏）。 */
    public function testEmptyTargetTypeDefaultsToUser(): void
    {
        $target = $this->seedTarget();

        $result = $this->service()->toggle(5, '', $target, true);

        $this->assertSame(array('favorited' => true), $result);
        $this->assertTrue($this->favorites->isFavorited(5, 'user', $target));
    }

    // ---- 收藏 / 取消收藏（展商 · US-102 扩展） ----

    public function testFavoriteExhibitorPersistsUnderExhibitorType(): void
    {
        $this->exhibitors->seed(77);

        $result = $this->service()->toggle(5, 'exhibitor', 77, true);

        $this->assertSame(array('favorited' => true), $result);
        $this->assertTrue($this->favorites->isFavorited(5, 'exhibitor', 77));
        // 用户域同 id 不应被误命中（target_type 区分）。
        $this->assertFalse($this->favorites->isFavorited(5, 'user', 77));
    }

    public function testFavoriteUserAndExhibitorSameIdAreIndependent(): void
    {
        $userTarget = $this->seedTarget();
        $this->exhibitors->seed($userTarget);

        $this->service()->toggle(5, 'user', $userTarget, true);
        $this->service()->toggle(5, 'exhibitor', $userTarget, true);

        $this->assertTrue($this->favorites->isFavorited(5, 'user', $userTarget));
        $this->assertTrue($this->favorites->isFavorited(5, 'exhibitor', $userTarget));
        $this->assertSame(2, $this->favorites->recordCount());
    }

    public function testRejectsNonExistentExhibitor(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service()->toggle(5, 'exhibitor', 999999, true);
    }

    // ---- 鉴权 / 目标校验 ----

    public function testRejectsGuest(): void
    {
        $target = $this->seedTarget();

        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::UNAUTHORIZED);
        $this->service()->toggle(0, 'user', $target, true);
    }

    public function testRejectsUnknownTargetType(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->toggle(5, 'activity', 1, true);
    }

    public function testRejectsMissingTarget(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::BAD_REQUEST);
        $this->service()->toggle(5, 'user', 0, true);
    }

    public function testRejectsNonExistentTarget(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::NOT_FOUND);
        $this->service()->toggle(5, 'user', 999999, true);
    }

    public function testNothingPersistedWhenTargetInvalid(): void
    {
        try {
            $this->service()->toggle(5, 'user', 999999, true);
            $this->fail('应因目标不存在抛出异常');
        } catch (BizException) {
            // 预期
        }

        $this->assertSame(0, $this->favorites->recordCount());
    }
}
