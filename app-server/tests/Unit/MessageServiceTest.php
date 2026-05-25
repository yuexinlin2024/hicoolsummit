<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Social\MessageService;
use App\Tests\Support\InMemoryMessageRepository;
use PHPUnit\Framework\TestCase;

final class MessageServiceTest extends TestCase
{
    private InMemoryMessageRepository $messages;

    protected function setUp(): void
    {
        $this->messages = new InMemoryMessageRepository();
    }

    private function service(): MessageService
    {
        return new MessageService($this->messages);
    }

    /** 预置覆盖三分类 + 不同状态 + 时间的接收方记录。 */
    private function seedOwnerRecords(int $owner = 1): void
    {
        $this->messages->seed(array(
            'owner_user_id' => $owner, 'category' => 'card_request', 'from_name' => '王小明',
            'from_company' => array('zh' => '智启科技', 'en' => 'Zhiqi Tech'),
            'summary' => array('zh' => '申请交换名片', 'en' => 'Card exchange'),
            'status' => 'pending', 'created_at' => '2026-05-06 10:28:00',
        ));
        $this->messages->seed(array(
            'owner_user_id' => $owner, 'category' => 'audience', 'from_name' => '李投资',
            'from_company' => array('zh' => '远见资本', 'en' => 'Vision Capital'),
            'summary' => array('zh' => '希望就 A 轮融资交流', 'en' => 'Discuss Series A'),
            'status' => 'pending', 'created_at' => '2026-05-05 16:20:00',
        ));
        $this->messages->seed(array(
            'owner_user_id' => $owner, 'category' => 'guest', 'from_name' => '周院士',
            'from_company' => array('zh' => '某科学院', 'en' => 'An Academy'),
            'summary' => array('zh' => '欢迎会后交流', 'en' => 'Welcome after session'),
            'status' => 'done', 'created_at' => '2026-05-04 11:05:00',
        ));
    }

    // ---- 列表：归属 + 倒序 ----

    public function testListReturnsOnlyOwnerRecordsInDescOrder(): void
    {
        $this->seedOwnerRecords(1);
        $this->messages->seed(array('owner_user_id' => 2, 'from_name' => '他人', 'created_at' => '2026-05-30 10:00:00'));

        $list = $this->service()->list(1);

        $this->assertCount(3, $list);
        $this->assertSame('王小明', $list[0]['fromName']); // 2026-05-06 最新
        $this->assertSame('周院士', $list[2]['fromName']); // 2026-05-04 最早
    }

    public function testListEmptyWhenNone(): void
    {
        $this->assertSame(array(), $this->service()->list(999));
    }

    // ---- Tab（category）过滤 ----

    public function testFilterByCardRequestCategory(): void
    {
        $this->seedOwnerRecords(1);

        $list = $this->service()->list(1, array('category' => 'card_request'));

        $this->assertCount(1, $list);
        $this->assertSame('card_request', $list[0]['category']);
    }

    public function testEmptyCategoryReturnsAll(): void
    {
        $this->seedOwnerRecords(1);

        $this->assertCount(3, $this->service()->list(1, array('category' => '')));
    }

    public function testAllCategoryKeywordReturnsAll(): void
    {
        $this->seedOwnerRecords(1);

        // 'all' 视作不过滤。
        $this->assertCount(3, $this->service()->list(1, array('category' => 'all')));
    }

    public function testInvalidCategoryIgnored(): void
    {
        $this->seedOwnerRecords(1);

        // 非白名单分类 → 忽略过滤（返回全部），不报错。
        $this->assertCount(3, $this->service()->list(1, array('category' => 'nonsense')));
    }

    // ---- 状态过滤 ----

    public function testFilterByStatusPending(): void
    {
        $this->seedOwnerRecords(1);

        $list = $this->service()->list(1, array('status' => 'pending'));

        $this->assertCount(2, $list);
        foreach ($list as $row) {
            $this->assertSame('pending', $row['status']);
        }
    }

    // ---- 关键词搜索（跨字段多语言） ----

    public function testKeywordMatchesFromName(): void
    {
        $this->seedOwnerRecords(1);

        $list = $this->service()->list(1, array('keyword' => '王小明'));

        $this->assertCount(1, $list);
        $this->assertSame('王小明', $list[0]['fromName']);
    }

    public function testKeywordMatchesCompanyEnCaseInsensitive(): void
    {
        $this->seedOwnerRecords(1);

        $list = $this->service()->list(1, array('keyword' => 'vision'));

        $this->assertCount(1, $list);
        $this->assertSame('李投资', $list[0]['fromName']);
    }

    public function testKeywordMatchesSummary(): void
    {
        $this->seedOwnerRecords(1);

        $list = $this->service()->list(1, array('keyword' => 'A 轮'));

        $this->assertCount(1, $list);
        $this->assertSame('李投资', $list[0]['fromName']);
    }

    public function testKeywordNoMatchReturnsEmpty(): void
    {
        $this->seedOwnerRecords(1);

        $this->assertSame(array(), $this->service()->list(1, array('keyword' => 'no-such-term')));
    }

    public function testCombinedCategoryAndKeyword(): void
    {
        $this->seedOwnerRecords(1);

        // 名片申请 Tab + 关键词「李投资」（属观众分类）→ 无交集。
        $this->assertSame(array(), $this->service()->list(1, array('category' => 'card_request', 'keyword' => '李投资')));
    }

    // ---- 详情 + 进详情更新已读 ----

    public function testDetailReturnsRecordAndMarksRead(): void
    {
        $id = $this->messages->seed(array('owner_user_id' => 1, 'status' => 'pending', 'is_read' => 0));

        $detail = $this->service()->detail(1, $id);

        $this->assertTrue($detail['read']);
    }

    public function testDetailRejectsOtherOwnersRecord(): void
    {
        $id = $this->messages->seed(array('owner_user_id' => 2));

        $this->expectBiz(Code::NOT_FOUND);
        $this->service()->detail(1, $id);
    }

    public function testDetailRejectsNonExistent(): void
    {
        $this->expectBiz(Code::NOT_FOUND);
        $this->service()->detail(1, 999999);
    }

    /** 断言下一调用抛 BizException 且 ret 码匹配。 */
    private function expectBiz(int $code): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode($code);
    }
}
