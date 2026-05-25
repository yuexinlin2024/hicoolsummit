<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\I18n\Lang;

/**
 * 名片行 → 前端名片契约序列化器（纯静态）
 *
 * 把 hc_user 资料行 + hc_audience_card 控制行 + 参与议程展示行降维为前端 `types/social.ts` 的 `AudienceCard`
 * （contact-card 普通联系人 US-052 / audience-card 嘉宾 US-053 共用契约）：
 *  - 可翻译展示字段（company/title/bio、议程标题、议程 meta）保留 {zh,en}（前端 pickText 客户端取值，
 *    判断「不降维」锚点同既有：前端 types 字段为 LangText → 保留 {zh,en}）；
 *    账号单语言资料列（organization/position/bio）经 {@see Lang::normalize} 包成 {zh,en}；
 *  - 控制字段：visibilityScope（名片公开状态）/ allowMessage（允许留言）随出参携带；
 *    公开邮箱与（嘉宾同意后）完整联系方式经 contact 携带（由 {@see CardService} 决定可见性后传入）；
 *  - 可选字段空值【不输出该键】（bio/agendaRefs/exchangeStatus/contact，对齐前端 `?:` 与 mock「可选字段缺失」边界）。
 *
 * 可见性四态过滤、交换态与联系方式授权判定属业务规则，由 {@see CardService} 完成；本类只做展示层映射。
 */
final class AudienceCardPresenter
{
    /** 英文月份缩写（索引 1-12），用于参与议程 meta 的日期文案。 */
    private const EN_MONTHS = array(
        '', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
        'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
    );

    /**
     * @param array<string, mixed>              $userRow         hc_user 行（名片归属用户资料）
     * @param array<string, mixed>              $cardRow         hc_audience_card 控制行（无名片行传空数组，走表默认）
     * @param string                            $visibilityScope 已归一的名片可见范围（public/signed_only/private/disabled）
     * @param bool                              $isGuest         是否嘉宾（effective_role_code === guest）
     * @param array<int, array<string, mixed>>  $agendaRefs      参与议程展示行（{@see \App\Domain\Activity\ActivityRepository::listAgendaRefsForUser}）
     * @param string|null                       $exchangeStatus  名片交换状态（null=不携带，非嘉宾/非公开嘉宾名片）
     * @param array<string, mixed>|null         $contact         完整联系方式 / 公开邮箱（null=不携带）
     * @return array<string, mixed> 前端 AudienceCard 契约（camelCase）
     */
    public static function toApi(
        array $userRow,
        array $cardRow,
        string $visibilityScope,
        bool $isGuest,
        array $agendaRefs,
        ?string $exchangeStatus,
        ?array $contact
    ): array {
        $api = array(
            'userId'          => (string) ($userRow['user_id'] ?? ''),
            'name'            => (string) ($userRow['real_name'] ?? ''),
            'avatar'          => (string) ($userRow['avatar_url'] ?? ''),
            'company'         => Lang::normalize($userRow['organization'] ?? null),
            'title'           => Lang::normalize($userRow['position'] ?? null),
            'identityTags'    => self::resolveTags($cardRow, $userRow),
            'isGuest'         => $isGuest,
            'visibilityScope' => $visibilityScope,
            'favorited'       => false,
            'allowMessage'    => (int) ($cardRow['allow_message'] ?? 1) === 1,
        );

        $bio = trim((string) ($userRow['bio'] ?? ''));
        if ($bio !== '') {
            $api['bio'] = Lang::normalize($bio);
        }

        $refs = self::buildAgendaRefs($agendaRefs);
        if ($refs !== array()) {
            $api['agendaRefs'] = $refs;
        }

        if ($exchangeStatus !== null) {
            $api['exchangeStatus'] = $exchangeStatus;
        }

        if ($contact !== null) {
            $contactOut = self::buildContact($contact);
            if ($contactOut !== array()) {
                $api['contact'] = $contactOut;
            }
        }

        return $api;
    }

    /**
     * 名片展示身份标签：优先名片行的展示标签，缺省回退账号身份标签（均为 string[]）。
     *
     * @param array<string, mixed> $cardRow
     * @param array<string, mixed> $userRow
     * @return string[]
     */
    private static function resolveTags(array $cardRow, array $userRow): array
    {
        $cardTags = self::stringList($cardRow['identity_tags'] ?? array());
        if ($cardTags !== array()) {
            return $cardTags;
        }

        return self::stringList($userRow['identity_tags'] ?? array());
    }

    /**
     * 参与议程展示行 → 前端 AgendaRef[]（agendaTitle/meta 保留 {zh,en}，time/meta 可选）。
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function buildAgendaRefs(array $rows): array
    {
        $refs = array();
        foreach ($rows as $row) {
            $ref = array(
                'activityId'  => (string) ($row['activity_id'] ?? ''),
                'agendaTitle' => Lang::normalize($row['agenda_title'] ?? null),
            );

            $time = trim((string) ($row['start_time'] ?? ''));
            if ($time !== '') {
                $ref['time'] = $time;
            }

            $meta = self::buildMeta($row['activity_date'] ?? null, $row['stage_name'] ?? null);
            if ($meta !== null) {
                $ref['meta'] = $meta;
            }

            $refs[] = $ref;
        }

        return $refs;
    }

    /**
     * 议程 meta（日期 · 分舞台），按语言分别拼接；两端皆空返回 null（省略 meta）。
     *
     * @param mixed $date      活动日期 YYYY-MM-DD（可空）
     * @param mixed $stageName 分舞台名称 {zh,en}（可空）
     * @return array{zh: string, en: string}|null
     */
    private static function buildMeta($date, $stageName): ?array
    {
        $zhParts = array();
        $enParts = array();

        if (is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m) === 1) {
            $month = (int) $m[2];
            $day   = (int) $m[3];
            $zhParts[] = $month . '月' . $day . '日';
            if ($month >= 1 && $month <= 12) {
                $enParts[] = self::EN_MONTHS[$month] . ' ' . $day;
            }
        }

        if ($stageName !== null) {
            $stage = Lang::normalize($stageName);
            if ($stage['zh'] !== '') {
                $zhParts[] = $stage['zh'];
            }
            if ($stage['en'] !== '') {
                $enParts[] = $stage['en'];
            }
        }

        $zh = implode(' · ', $zhParts);
        $en = implode(' · ', $enParts);
        if ($zh === '' && $en === '') {
            return null;
        }

        return array('zh' => $zh, 'en' => $en);
    }

    /**
     * 联系方式：仅保留非空子字段（mobile/email/wechat），全空返回空数组（调用方据此省略 contact）。
     *
     * @param array<string, mixed> $contact
     * @return array<string, string>
     */
    private static function buildContact(array $contact): array
    {
        $out = array();
        foreach (array('mobile', 'email', 'wechat') as $key) {
            if (!array_key_exists($key, $contact)) {
                continue;
            }
            $value = trim((string) $contact[$key]);
            if ($value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * 归一为字符串数组：接受 PHP 数组（契约形态）或 JSON 字符串（防御历史/裸行），过滤空串。
     *
     * @param mixed $value
     * @return string[]
     */
    private static function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }

        $list = array();
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $list[] = $item;
            }
        }

        return $list;
    }

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }
}
