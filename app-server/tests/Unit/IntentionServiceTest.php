<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\IntentionService;
use App\Tests\Support\InMemoryIntentionRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class IntentionServiceTest extends TestCase
{
    private InMemoryIntentionRepository $intentions;
    private InMemoryUserRepository $users;

    protected function setUp(): void
    {
        $this->intentions = new InMemoryIntentionRepository();
        $this->users = new InMemoryUserRepository();
    }

    private function service(): IntentionService
    {
        return new IntentionService($this->intentions, $this->users);
    }

    /** 预置一名目标用户，返回 user_id。 */
    private function seedTarget(string $name = '张未来'): int
    {
        $row = $this->users->create(array('mobile' => '13800138000', 'real_name' => $name));

        return (int) $row['user_id'];
    }

    /** 合法表单（覆盖全部必填 + 可选字段）。 */
    private function validParams(int $targetUserId): array
    {
        return array(
            'targetUserId' => (string) $targetUserId,
            'type'         => 'cooperation',
            'name'         => '林越',
            'company'      => '某科技集团',
            'title'        => '合伙人',
            'email'        => 'lin@example.com',
            'mobile'       => '+8613800138001',
            'message'      => '希望就 AI 方向展开合作交流。',
            'purpose'      => '合作交流',
        );
    }

    // ---- 成功落库 ----

    public function testSubmitPersistsAllFieldsIntoProcessingPool(): void
    {
        $targetUserId = $this->seedTarget();

        $result = $this->service()->submit(2048, $this->validParams($targetUserId));

        $this->assertSame(array('success' => true), $result);
        $this->assertSame(1, $this->intentions->count());

        $row = $this->intentions->last();
        $this->assertNotNull($row);
        $this->assertSame('user', $row['target_type']);
        $this->assertSame($targetUserId, $row['target_id']);
        $this->assertSame('cooperation', $row['intention_type']);
        $this->assertSame(2048, $row['submitter_user_id']);
        $this->assertSame('林越', $row['submitter_name']);
        $this->assertSame('某科技集团', $row['submitter_company']);
        $this->assertSame('合伙人', $row['submitter_title']);
        $this->assertSame('lin@example.com', $row['submitter_email']);
        $this->assertSame('+8613800138001', $row['submitter_mobile']);
        $this->assertSame('希望就 AI 方向展开合作交流。', $row['message']);
        $this->assertSame('合作交流', $row['purpose']);
        $this->assertSame('pending', $row['process_status']);
    }

    public function testGuestSubmitterStoredAsNull(): void
    {
        $targetUserId = $this->seedTarget();

        $this->service()->submit(0, $this->validParams($targetUserId));

        $this->assertNull($this->intentions->last()['submitter_user_id']);
    }

    public function testOptionalFieldsBlankStoredAsNull(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['title'] = '';
        $params['mobile'] = '   ';
        $params['purpose'] = '';

        $this->service()->submit(5, $params);

        $row = $this->intentions->last();
        $this->assertNull($row['submitter_title']);
        $this->assertNull($row['submitter_mobile']);
        $this->assertNull($row['purpose']);
    }

    public function testUnknownIntentionTypeNormalizedToOther(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['type'] = 'totally-invalid';

        $this->service()->submit(5, $params);

        $this->assertSame('other', $this->intentions->last()['intention_type']);
    }

    public function testEmptyIntentionTypeNormalizedToOther(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['type'] = '';

        $this->service()->submit(5, $params);

        $this->assertSame('other', $this->intentions->last()['intention_type']);
    }

    // ---- 目标校验 ----

    public function testRejectsMissingTarget(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $params = $this->validParams(0);
        $this->service()->submit(5, $params);
    }

    public function testRejectsNonExistentTarget(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        // 目标 id 未预置 → 不存在。
        $this->service()->submit(5, $this->validParams(999999));
    }

    public function testNothingPersistedWhenTargetInvalid(): void
    {
        try {
            $this->service()->submit(5, $this->validParams(999999));
            $this->fail('应因目标不存在抛出异常');
        } catch (BizException) {
            // 预期
        }

        $this->assertSame(0, $this->intentions->count());
    }

    // ---- 必填校验 ----

    public function testRejectsEmptyName(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['name'] = '   ';

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    public function testRejectsEmptyCompany(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['company'] = '';

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    public function testRejectsEmptyEmail(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['email'] = '';

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    public function testRejectsInvalidEmailFormat(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['email'] = 'not-an-email';

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    public function testRejectsEmptyMessage(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['message'] = '';

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    // ---- 限长校验 ----

    public function testRejectsOverlongMessage(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['message'] = str_repeat('字', 1001);

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    public function testRejectsOverlongPurpose(): void
    {
        $targetUserId = $this->seedTarget();
        $params = $this->validParams($targetUserId);
        $params['purpose'] = str_repeat('的', 513);

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(5, $params);
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
