<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Cooperation\CooperationService;
use App\Tests\Support\InMemoryCooperationRepository;
use PHPUnit\Framework\TestCase;

final class CooperationServiceTest extends TestCase
{
    private InMemoryCooperationRepository $cooperation;

    protected function setUp(): void
    {
        $this->cooperation = new InMemoryCooperationRepository();
    }

    private function service(): CooperationService
    {
        return new CooperationService($this->cooperation);
    }

    /** 典型成为展商申请 payload（前端 exhibitor.vue contentPayload 字段集）。 */
    private function exhibitorPayload(): array
    {
        return array(
            'name'         => '林越',
            'phone'        => '13800138000',
            'email'        => 'lin@example.com',
            'company'      => '某科技集团',
            'position'     => '合伙人',
            'boothArea'    => '50-100',
            'bizDirection' => 'ai',
            'message'      => '希望申请展位。',
        );
    }

    // ---- 提交：落库 ----

    public function testSubmitPersistsTypeAndPayloadIntoProcessingPool(): void
    {
        $payload = $this->exhibitorPayload();

        $result = $this->service()->submit(2048, 'become_exhibitor', $payload);

        $this->assertTrue($result['success']);
        $this->assertSame(array('zh' => '提交成功，我们会尽快与您联系。', 'en' => 'Submitted, we will contact you soon.'), $result['message']);
        $this->assertSame(array('applicationType' => 'become_exhibitor', 'status' => 'pending'), $result['application']);

        $this->assertSame(1, $this->cooperation->applicationCount());
        $row = $this->cooperation->lastApplication();
        $this->assertNotNull($row);
        $this->assertSame('become_exhibitor', $row['application_type']);
        $this->assertSame($payload, $row['content_payload']);
        $this->assertSame(2048, $row['submitter_user_id']);
        $this->assertSame('pending', $row['audit_status']);
    }

    public function testSubmitExtractsContactFieldsFromPayload(): void
    {
        $this->service()->submit(1, 'roadshow', $this->exhibitorPayload());

        $row = $this->cooperation->lastApplication();
        $this->assertSame('林越', $row['contact_name']);
        $this->assertSame('13800138000', $row['contact_mobile']);
        $this->assertSame('lin@example.com', $row['contact_email']);
        $this->assertSame('某科技集团', $row['contact_company']);
    }

    public function testGuestSubmitterStoredAsNull(): void
    {
        $this->service()->submit(0, 'sponsor', $this->exhibitorPayload());

        $this->assertNull($this->cooperation->lastApplication()['submitter_user_id']);
    }

    public function testMissingContactFieldsStoredAsNull(): void
    {
        // payload 仅含业务字段，无 name/phone/email → 联系字段全 null（仍允许提交）。
        $this->service()->submit(5, 'product', array('productName' => '智能音箱', 'desc' => '新品'));

        $row = $this->cooperation->lastApplication();
        $this->assertNull($row['contact_name']);
        $this->assertNull($row['contact_mobile']);
        $this->assertNull($row['contact_email']);
    }

    public function testContactExtractionFallsBackToAlternateKeys(): void
    {
        // 备用键：contactName / mobile / contactEmail（前端默认用 name/phone/email，此处验证回退稳健性）。
        $this->service()->submit(5, 'roadshow', array(
            'contactName'  => '王经理',
            'mobile'       => '13900139000',
            'contactEmail' => 'wang@example.com',
        ));

        $row = $this->cooperation->lastApplication();
        $this->assertSame('王经理', $row['contact_name']);
        $this->assertSame('13900139000', $row['contact_mobile']);
        $this->assertSame('wang@example.com', $row['contact_email']);
    }

    public function testAllFourApplicationTypesAccepted(): void
    {
        foreach (array('become_exhibitor', 'roadshow', 'product', 'sponsor') as $type) {
            $result = $this->service()->submit(1, $type, $this->exhibitorPayload());
            $this->assertSame($type, $result['application']['applicationType']);
        }
        $this->assertSame(4, $this->cooperation->applicationCount());
    }

    public function testSameUserCanSubmitMultipleTimes(): void
    {
        // AC#3：同一用户可多次提交（不去重）。
        $this->service()->submit(7, 'become_exhibitor', $this->exhibitorPayload());
        $this->service()->submit(7, 'become_exhibitor', $this->exhibitorPayload());

        $this->assertSame(2, $this->cooperation->applicationCount());
    }

    // ---- 提交：校验 ----

    public function testRejectsUnknownApplicationType(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(1, 'totally-invalid', $this->exhibitorPayload());
    }

    public function testRejectsEmptyApplicationType(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(1, '', $this->exhibitorPayload());
    }

    public function testRejectsEmptyPayload(): void
    {
        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(1, 'become_exhibitor', array());
    }

    public function testRejectsOversizedPayload(): void
    {
        $payload = array();
        for ($i = 0; $i < 51; $i++) {
            $payload['field' . $i] = $i;
        }

        $this->expectBiz(Code::BAD_REQUEST);
        $this->service()->submit(1, 'product', $payload);
    }

    public function testNothingPersistedWhenTypeInvalid(): void
    {
        try {
            $this->service()->submit(1, 'nope', $this->exhibitorPayload());
            $this->fail('应因申请类型非法抛出异常');
        } catch (BizException) {
            // 预期
        }

        $this->assertSame(0, $this->cooperation->applicationCount());
    }

    // ---- 入口配置读取 ----

    public function testEntriesReturnsVisibleSortedFrontendContract(): void
    {
        $this->cooperation->seedEntry(array(
            'entry_id'   => 1,
            'entry_key'  => 'become_exhibitor',
            'title'      => array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'),
            'subtitle'   => array('zh' => '申请展位', 'en' => 'Apply for a booth'),
            'help_text'  => array('zh' => '审核约 3 个工作日', 'en' => 'Reviewed in ~3 business days'),
            'icon'       => 'briefcase',
            'link'       => '/pages/cooperation/exhibitor',
            'visible'    => 1,
            'sort_order' => 1,
        ));
        $this->cooperation->seedEntry(array(
            'entry_id'   => 2,
            'entry_key'  => 'sponsor',
            'title'      => array('zh' => '成为合作伙伴', 'en' => 'Become a Partner'),
            'link'       => '/pages/cooperation/sponsor',
            'visible'    => 1,
            'sort_order' => 4,
        ));

        $entries = $this->service()->entries();

        $this->assertCount(2, $entries);
        // 第一项：含全部字段（含 desc/helpText/icon）。
        $this->assertSame('become_exhibitor', $entries[0]['type']);
        $this->assertSame(array('zh' => '成为峰会展商', 'en' => 'Become an Exhibitor'), $entries[0]['title']);
        $this->assertSame(array('zh' => '申请展位', 'en' => 'Apply for a booth'), $entries[0]['desc']);
        $this->assertSame(array('zh' => '审核约 3 个工作日', 'en' => 'Reviewed in ~3 business days'), $entries[0]['helpText']);
        $this->assertSame('briefcase', $entries[0]['icon']);
        $this->assertSame('/pages/cooperation/exhibitor', $entries[0]['link']);
        $this->assertTrue($entries[0]['visible']);
        $this->assertSame(1, $entries[0]['sortOrder']);
        // 第二项：可选字段缺省时不输出该键。
        $this->assertSame('sponsor', $entries[1]['type']);
        $this->assertArrayNotHasKey('desc', $entries[1]);
        $this->assertArrayNotHasKey('helpText', $entries[1]);
        $this->assertArrayNotHasKey('icon', $entries[1]);
        $this->assertSame(4, $entries[1]['sortOrder']);
    }

    public function testEntriesFiltersHiddenAndSortsBySortOrder(): void
    {
        $this->cooperation->seedEntry(array('entry_id' => 1, 'entry_key' => 'product', 'title' => array('zh' => '发布新产品'), 'link' => '/p', 'visible' => 1, 'sort_order' => 3));
        $this->cooperation->seedEntry(array('entry_id' => 2, 'entry_key' => 'sponsor', 'title' => array('zh' => '成为合作伙伴'), 'link' => '/s', 'visible' => 0, 'sort_order' => 1));
        $this->cooperation->seedEntry(array('entry_id' => 3, 'entry_key' => 'roadshow', 'title' => array('zh' => '参加项目路演'), 'link' => '/r', 'visible' => 1, 'sort_order' => 2));

        $entries = $this->service()->entries();

        // 隐藏的 sponsor 被过滤；剩余按 sort_order 升序：roadshow(2) → product(3)。
        $this->assertCount(2, $entries);
        $this->assertSame('roadshow', $entries[0]['type']);
        $this->assertSame('product', $entries[1]['type']);
    }

    public function testEntriesEmptyWhenNoneConfigured(): void
    {
        $this->assertSame(array(), $this->service()->entries());
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
