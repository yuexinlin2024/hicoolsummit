<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Common\Adapter\InMemoryAdapterLogger;
use App\Common\Adapter\Mock\MockDocParseAdapter;
use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\ImportService;
use App\Tests\Support\InMemoryActivityRepository;
use App\Tests\Support\InMemoryUserRepository;
use PHPUnit\Framework\TestCase;

final class ImportServiceTest extends TestCase
{
    private InMemoryActivityRepository $repo;

    private InMemoryUserRepository $users;

    private ImportService $service;

    protected function setUp(): void
    {
        $this->repo  = new InMemoryActivityRepository();
        $this->users = new InMemoryUserRepository();
        $this->service = new ImportService(
            $this->repo,
            $this->users,
            new MockDocParseAdapter(new InMemoryAdapterLogger()),
        );

        // 活动 7 归用户 11 负责；活动 8 归用户 22 负责（用于归属/越权校验）。
        $this->repo->seedActivity(array('activity_id' => 7, 'title' => array('zh' => '活动7'), 'signup_enabled' => 1));
        $this->repo->seedActivity(array('activity_id' => 8, 'title' => array('zh' => '活动8'), 'signup_enabled' => 1));
        $this->repo->seedActivityOwner(7, 11);
        $this->repo->seedActivityOwner(8, 22);
    }

    /**
     * 三位草稿覆盖联系方式三态：手机+邮箱 / 仅邮箱 / 皆无。
     *
     * @return array<int, array<string, string>>
     */
    private function sampleSpeakers(): array
    {
        return array(
            array('key' => 's1', 'name' => '陈刚', 'org' => 'AI 研究院 · 院长', 'phone' => '13800138000', 'email' => 'chengang@example.com', 'bio' => '简介一'),
            array('key' => 's2', 'name' => '张伟', 'org' => '清华大学 · 教授', 'phone' => '', 'email' => 'zhangwei@example.com', 'bio' => '简介二'),
            array('key' => 's3', 'name' => '李明', 'org' => '北大医学院 · 博士', 'phone' => '', 'email' => '', 'bio' => '简介三'),
        );
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function sampleAgendas(): array
    {
        return array(
            array('key' => 'a1', 'time' => '09:00 - 09:20', 'categoryId' => '4', 'title' => '开幕致辞', 'speakerText' => '陈刚'),
            array('key' => 'a2', 'time' => '10:30', 'categoryId' => '', 'title' => '自由交流', 'speakerText' => '全体嘉宾'),
        );
    }

    // ---- analyze（只读，人工校对态） ----

    public function testAnalyzeReturnsDraftsForOwner(): void
    {
        $result = $this->service->analyze('7', 'agenda.docx', 11);

        // Mock 兜底初稿：4 位嘉宾 + 5 条议程，结构齐备。
        $this->assertCount(4, $result['speakers']);
        $this->assertCount(5, $result['agendas']);
        $this->assertSame('陈刚', $result['speakers'][0]['name']);
        $this->assertArrayHasKey('phone', $result['speakers'][0]);
        $this->assertArrayHasKey('speakerText', $result['agendas'][0]);
    }

    public function testAnalyzeDoesNotWriteAnything(): void
    {
        $this->service->analyze('7', 'agenda.docx', 11);

        // AC#2：识别为人工校对态，确认导入前不写正式议程 / 嘉宾 / 账号。
        $this->assertSame(array(), $this->repo->listSpeakers(7));
        $this->assertSame(array(), $this->repo->listAgendas(7));
        $this->assertSame(0, $this->users->count());
    }

    public function testAnalyzeRejectsNonOwner(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);

        $this->service->analyze('8', 'agenda.docx', 11);
    }

    // ---- confirm（落库 + 按联系方式建账号） ----

    public function testConfirmCountsAndCreatesGuestAccounts(): void
    {
        $result = $this->service->confirm('7', $this->sampleSpeakers(), $this->sampleAgendas(), 11);

        $this->assertTrue($result['success']);
        $this->assertSame(3, $result['speakerCount']);
        $this->assertSame(2, $result['agendaCount']);
        // 陈刚（手机+邮箱）/ 张伟（邮箱）建账号；李明（皆无）仅建资料 → 2。
        $this->assertSame(2, $result['accountCreatedCount']);
        $this->assertSame(2, $this->users->count());
    }

    public function testConfirmCreatesGuestRoleAccountWithContact(): void
    {
        $this->service->confirm('7', $this->sampleSpeakers(), array(), 11);

        $account = $this->users->findByAccount('mobile', '13800138000');
        $this->assertNotNull($account);
        $this->assertSame(Role::GUEST, $account['effective_role_code']);
        $this->assertSame(array(Role::GUEST), $account['role_codes']);
        $this->assertSame('陈刚', $account['real_name']);
        $this->assertSame('chengang@example.com', $account['email']);
    }

    public function testConfirmLinksSpeakerToAccountAndLeavesNullWhenNoContact(): void
    {
        $this->service->confirm('7', $this->sampleSpeakers(), array(), 11);

        $speakers = $this->repo->listSpeakers(7);
        $this->assertCount(3, $speakers);

        $byName = array();
        foreach ($speakers as $s) {
            $byName[$s['name']['zh']] = $s;
        }
        $this->assertNotNull($byName['陈刚']['user_id']);
        $this->assertNotNull($byName['张伟']['user_id']);
        // 李明无联系方式 → 仅建资料，不关联账号。
        $this->assertNull($byName['李明']['user_id']);
    }

    public function testConfirmLinksExistingAccountWithoutDuplicating(): void
    {
        // 预置一个已注册的手机账号（陈刚的手机号）。
        $existing = $this->users->create(array(
            'mobile'              => '13800138000',
            'effective_role_code' => Role::AUDIENCE,
            'role_codes'          => array(Role::AUDIENCE),
        ));

        $result = $this->service->confirm('7', $this->sampleSpeakers(), array(), 11);

        // 陈刚关联到已存在账号（不重复建）：仅新增张伟一个账号 → 共 2 个账号。
        $this->assertSame(2, $this->users->count());
        // accountCreatedCount 仍计入「按联系方式建/关联」的嘉宾（陈刚 + 张伟）。
        $this->assertSame(2, $result['accountCreatedCount']);

        $byName = array();
        foreach ($this->repo->listSpeakers(7) as $s) {
            $byName[$s['name']['zh']] = $s;
        }
        $this->assertSame((int) $existing['user_id'], (int) $byName['陈刚']['user_id']);
    }

    public function testConfirmDoesNotCreateAccountForInvalidContact(): void
    {
        $speakers = array(
            array('key' => 'x', 'name' => '坏数据', 'org' => '', 'phone' => 'not-a-phone', 'email' => 'not-an-email', 'bio' => ''),
        );

        $result = $this->service->confirm('7', $speakers, array(), 11);

        // 联系方式格式均非法 → 不建账号（仅建资料），不写脏键。
        $this->assertSame(0, $result['accountCreatedCount']);
        $this->assertSame(0, $this->users->count());
        $speakerRows = $this->repo->listSpeakers(7);
        $this->assertCount(1, $speakerRows);
        $this->assertNull($speakerRows[0]['user_id']);
    }

    public function testConfirmAppendsSpeakersAfterExisting(): void
    {
        // 既有 1 位嘉宾（sort_weight 0）。
        $this->repo->seedSpeaker(array('speaker_id' => 1, 'activity_id' => 7, 'name' => array('zh' => '老嘉宾'), 'sort_weight' => 0));

        $this->service->confirm('7', $this->sampleSpeakers(), array(), 11);

        // 新嘉宾 sort_weight 从既有数量(1)起递增：1,2,3。
        $weights = array();
        foreach ($this->repo->listSpeakers(7) as $s) {
            if (($s['name']['zh'] ?? '') !== '老嘉宾') {
                $weights[] = (int) $s['sort_weight'];
            }
        }
        sort($weights);
        $this->assertSame(array(1, 2, 3), $weights);
    }

    public function testConfirmParsesAgendaTimeAndLeavesSpeakerIdsEmpty(): void
    {
        $this->service->confirm('7', array(), $this->sampleAgendas(), 11);

        $agendas = $this->repo->listAgendas(7);
        $this->assertCount(2, $agendas);

        // 「09:00 - 09:20」→ start/end 拆分；分类 '4' 解析为 int 4。
        $this->assertSame('09:00', $agendas[0]['start_time']);
        $this->assertSame('09:20', $agendas[0]['end_time']);
        $this->assertSame(4, $agendas[0]['category_id']);
        // 关联嘉宾留空（待议程管理补关联）。
        $this->assertSame(array(), $agendas[0]['speaker_ids']);

        // 「10:30」单段 → 仅 start，end 空；无分类 → null。
        $this->assertSame('10:30', $agendas[1]['start_time']);
        $this->assertSame('', $agendas[1]['end_time']);
        $this->assertNull($agendas[1]['category_id']);
    }

    public function testConfirmRejectsNonOwner(): void
    {
        $this->expectException(BizException::class);
        $this->expectExceptionCode(Code::FORBIDDEN);

        $this->service->confirm('8', $this->sampleSpeakers(), array(), 11);
    }
}
