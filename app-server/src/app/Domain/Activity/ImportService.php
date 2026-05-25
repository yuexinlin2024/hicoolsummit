<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Adapter\Contract\DocParseAdapter;
use App\Common\Auth\Role;
use App\Common\I18n\Lang;
use App\Common\Util\AccountFormat;
use App\Domain\User\UserRepository;

/**
 * AI 智能导入服务（US-075 · AI 智能导入页 US-080）
 *
 * 业务规则下沉的纯类。两步流程，归属当前活动（活动负责人，非角色）：
 *  - analyze()：上传文档经【文档解析适配层】（{@see DocParseAdapter}，Mock 兜底）识别 嘉宾 / 议程初稿，
 *               结果为【人工校对态】——本步【只读、不写任何正式数据】（AC#2）。
 *  - confirm()：校对后的草稿落库——嘉宾【有手机或邮箱则建嘉宾账号并关联】、均缺失则【仅建嘉宾资料】（AC#3）；
 *               议程按草稿建初稿（分类/关联嘉宾/排序待后续在「议程管理」补，speaker_ids 留空）。
 *
 * 单语草稿 → {@see Lang::make} 包装 {zh,en}；归属鉴权统一经 {@see ActivityManageGuard}。
 * 适配器以接口注入（可测）：生产由 {@see \App\Common\Adapter\ThirdPartyManager::docParse()} 提供 Mock 兜底。
 */
final class ImportService
{
    public function __construct(
        private readonly ActivityRepository $repository,
        private readonly UserRepository $users,
        private readonly DocParseAdapter $docParse,
    ) {
    }

    /**
     * 文档分析（识别 嘉宾 / 议程初稿，进人工校对态）。归属校验后【只读不写】。
     *
     * @return array{speakers: array<int, array<string, string>>, agendas: array<int, array<string, string>>}
     *         前端 ImportAnalyzeResult（speakers / agendas 草稿）
     * @throws \App\Common\Exception\BizException 非负责人（403）/ 活动不存在（403，不泄存在性）
     */
    public function analyze(string $activityId, string $fileName, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);

        $result = $this->docParse->parse(trim($fileName));
        // 适配器永不抛（ok=false 也仅记日志）：取兜底数据，缺字段时给空草稿，确保契约稳定。
        $data = is_array($result->data) ? $result->data : array();

        return array(
            'speakers' => $this->normalizeSpeakerDrafts($data['speakers'] ?? array()),
            'agendas'  => $this->normalizeAgendaDrafts($data['agendas'] ?? array()),
        );
    }

    /**
     * 确认导入（校对后的草稿落库）。
     *
     * @param array<int, mixed> $speakers 前端 ImportSpeakerDraft[]
     * @param array<int, mixed> $agendas  前端 ImportAgendaDraft[]
     * @return array{success: bool, speakerCount: int, agendaCount: int, accountCreatedCount: int}
     *         前端 ImportConfirmResult（accountCreatedCount = 按联系方式建/关联账号的嘉宾数，AC#3）
     * @throws \App\Common\Exception\BizException 非负责人（403）/ 活动不存在（403）
     */
    public function confirm(string $activityId, array $speakers, array $agendas, int $userId): array
    {
        $id = (int) ActivityId::parse($activityId);
        ActivityManageGuard::requireOwnedActivity($this->repository, $id, $userId);

        // 新嘉宾排在既有嘉宾之后（sort_weight 取既有数量为基底，逐条递增）。
        $weight = $this->repository->speakerCount($id);

        $speakerCount        = 0;
        $accountCreatedCount = 0;
        foreach ($this->normalizeSpeakerDrafts($speakers) as $draft) {
            $linkedUserId = $this->resolveOrCreateSpeakerAccount($draft);
            if ($linkedUserId !== null) {
                $accountCreatedCount++;
            }

            $this->repository->createSpeaker($id, array(
                'user_id'     => $linkedUserId,
                'name'        => Lang::make($draft['name']),
                'company'     => Lang::make($draft['org']),
                'title'       => Lang::make(''),
                'topic'       => Lang::make(''),
                'bio'         => Lang::make($draft['bio']),
                'phone'       => $draft['phone'],
                'email'       => $draft['email'],
                'sort_weight' => $weight,
            ));
            $weight++;
            $speakerCount++;
        }

        $agendaCount = 0;
        foreach ($this->normalizeAgendaDrafts($agendas) as $draft) {
            [$startTime, $endTime] = $this->splitTime($draft['time']);

            $this->repository->createAgenda($id, array(
                'category_id' => ActivityId::parse($draft['categoryId']),
                'title'       => Lang::make($draft['title']),
                'start_time'  => $startTime,
                'end_time'    => $endTime,
                // 关联嘉宾留空：speakerText 为自由文本，导入后在「议程管理」人工补关联（US-079）。
                'speaker_ids' => array(),
                'description' => Lang::make(''),
                'bp_url'      => '',
            ));
            $agendaCount++;
        }

        return array(
            'success'             => true,
            'speakerCount'        => $speakerCount,
            'agendaCount'         => $agendaCount,
            'accountCreatedCount' => $accountCreatedCount,
        );
    }

    /**
     * 按联系方式规则建 / 关联嘉宾账号（AC#3）：
     *  - 有合法手机或邮箱 → 已存在则关联其 user_id（不重复建），否则建【嘉宾(guest)】账号并返回新 user_id；
     *  - 手机邮箱均缺失（或格式均非法）→ 返回 null（仅建嘉宾资料，speaker.user_id 留空）。
     *
     * @param array<string, string> $draft 已归一的嘉宾草稿
     */
    private function resolveOrCreateSpeakerAccount(array $draft): ?int
    {
        $phone     = $draft['phone'];
        $email     = $draft['email'];
        $hasMobile = $phone !== '' && AccountFormat::matches('mobile', $phone);
        $hasEmail  = $email !== '' && AccountFormat::matches('email', $email);

        if (!$hasMobile && !$hasEmail) {
            return null;
        }

        // 查重：手机优先、邮箱兜底；命中已存在账号则关联（不重复创建）。
        if ($hasMobile) {
            $existing = $this->users->findByAccount('mobile', $phone);
            if ($existing !== null) {
                return (int) ($existing['user_id'] ?? 0);
            }
        }
        if ($hasEmail) {
            $existing = $this->users->findByAccount('email', $email);
            if ($existing !== null) {
                return (int) ($existing['user_id'] ?? 0);
            }
        }

        $name = $draft['name'];
        $org  = $draft['org'];
        $bio  = $draft['bio'];

        $created = $this->users->create(array(
            'mobile'              => $hasMobile ? $phone : null,
            'email'               => $hasEmail ? $email : null,
            // 导入建账号无密码（嘉宾后续经短信登录 / 找回设置；password_verify 对空哈希恒不匹配，安全）。
            'password_hash'       => null,
            'real_name'           => $name !== '' ? $name : null,
            'organization'        => $org !== '' ? $org : null,
            'bio'                 => $bio !== '' ? $bio : null,
            'role_codes'          => array(Role::GUEST),
            'effective_role_code' => Role::GUEST,
            'role_source'         => 'speaker_import',
            'identity_tags'       => array(),
            'lang'                => 'zh',
        ));

        $userId = (int) ($created['user_id'] ?? 0);

        return $userId > 0 ? $userId : null;
    }

    /**
     * 归一嘉宾草稿列表为稳定契约（key/name/org/phone/email/bio，均为已 trim 字符串）。
     *
     * @param mixed $rows
     * @return array<int, array<string, string>>
     */
    private function normalizeSpeakerDrafts(mixed $rows): array
    {
        if (!is_array($rows)) {
            return array();
        }

        $drafts = array();
        $i      = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $drafts[] = array(
                'key'   => $this->str($row['key'] ?? '') !== '' ? $this->str($row['key']) : 'is_' . (++$i),
                'name'  => $this->str($row['name'] ?? ''),
                'org'   => $this->str($row['org'] ?? ''),
                'phone' => $this->str($row['phone'] ?? ''),
                'email' => $this->str($row['email'] ?? ''),
                'bio'   => $this->str($row['bio'] ?? ''),
            );
        }

        return $drafts;
    }

    /**
     * 归一议程草稿列表为稳定契约（key/time/categoryId/title/speakerText，均为已 trim 字符串）。
     *
     * @param mixed $rows
     * @return array<int, array<string, string>>
     */
    private function normalizeAgendaDrafts(mixed $rows): array
    {
        if (!is_array($rows)) {
            return array();
        }

        $drafts = array();
        $i      = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $drafts[] = array(
                'key'         => $this->str($row['key'] ?? '') !== '' ? $this->str($row['key']) : 'ia_' . (++$i),
                'time'        => $this->str($row['time'] ?? ''),
                'categoryId'  => $this->str($row['categoryId'] ?? ''),
                'title'       => $this->str($row['title'] ?? ''),
                'speakerText' => $this->str($row['speakerText'] ?? ''),
            );
        }

        return $drafts;
    }

    /**
     * 把时间段草稿（如「09:00 - 09:20」/「10:30」）拆为 [start, end]（HH:mm，VARCHAR(8) 防溢出截断）。
     *
     * @return array{0: string, 1: string}
     */
    private function splitTime(string $time): array
    {
        $time = trim($time);
        if ($time === '') {
            return array('', '');
        }

        // 分隔符：连字符 / 各类破折号 / 波浪号（半全角）。
        $parts = preg_split('/\s*[-–—~～]\s*/u', $time, 2);
        $start = is_array($parts) && isset($parts[0]) ? trim((string) $parts[0]) : '';
        $end   = is_array($parts) && isset($parts[1]) ? trim((string) $parts[1]) : '';

        return array($this->clampTime($start), $this->clampTime($end));
    }

    /** 截断到列宽 8（hc_agenda.start_time/end_time VARCHAR(8)；HH:mm 一般 ≤5 字符）。 */
    private function clampTime(string $value): string
    {
        return $value === '' ? '' : substr($value, 0, 8);
    }

    /** 标量 → 已 trim 字符串（非标量归一为空串）。 */
    private function str(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return '';
    }
}
