<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Auth\Role;
use App\Common\I18n\Lang;
use App\Common\Util\Mask;
use App\Domain\User\IdentityTags;

/**
 * 活动域序列化（DB 行 → 前端契约）
 *
 * 纯静态，前端 `types/activity.ts` 的 `Stage` / `Activity` 契约对位（camelCase）。
 *
 * ⚠️【多语言不降维】活动/分舞台的可翻译字段（title/location/name）在前端契约里是 `LangText`（{zh,en}），
 *    由前端 pickText 客户端取值——故本 presenter【保留 {zh,en} 对象】，不过 Lang::serializeRow 降维
 *    （与首页配置同例外，判断锚点 = 前端 types 字段是 string 降维还是 LangText 保留）。
 *
 * 可选字段（coverImage/liveRoomId/replayUrl）值为空时【不输出该键】（对齐 mock「可选字段缺失」边界，
 * 前端按 truthy 判断显隐：未配 liveRoomId 不显示直播、未配 replayUrl 回放不可用）。
 */
final class ActivityPresenter
{
    /**
     * 分舞台行 → 前端 Stage 契约。
     *
     * @param array<string, mixed> $row hc_stage 行（name 已解码为数组）
     * @return array{id: string, name: array{zh: string, en: string}, sortOrder: int, enabled: bool}
     */
    public static function stage(array $row): array
    {
        return array(
            'id'        => (string) ($row['stage_id'] ?? ''),
            'name'      => Lang::normalize($row['name'] ?? null),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
            'enabled'   => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 活动行 → 前端 Activity 契约。
     *
     * register_count（有效报名数）与 user_signup_status（当前用户报名状态）为应用层派生值，
     * 由调用方（{@see ScheduleService}）算好后传入；前台显示报名人数 = frontBaseCount + registerCount
     * （口径见 frontSignupCount，本 presenter 返回二者由前端求和，浏览量不在前台返回）。
     *
     * @param array<string, mixed> $row              hc_activity 行（title/location 已解码为数组）
     * @param int                  $registerCount    有效报名数（signupCounts 聚合）
     * @param string               $userSignupStatus 当前用户报名状态：not_signed/signed/ended
     * @return array<string, mixed> 前端 Activity 契约
     */
    public static function activity(array $row, int $registerCount, string $userSignupStatus): array
    {
        $activity = array(
            'id'               => (string) ($row['activity_id'] ?? ''),
            'title'            => Lang::normalize($row['title'] ?? null),
            'date'             => (string) ($row['activity_date'] ?? ''),
            'startTime'        => (string) ($row['start_time'] ?? ''),
            'endTime'          => (string) ($row['end_time'] ?? ''),
            'location'         => Lang::normalize($row['location'] ?? null),
            'stageId'          => self::idOrEmpty($row['stage_id'] ?? null),
            'signupStatus'     => (string) ($row['signup_status'] ?? 'not_started'),
            'userSignupStatus' => $userSignupStatus,
            'liveStatus'       => (string) ($row['live_status'] ?? 'not_started'),
            'canLive'          => (bool) (int) ($row['can_live'] ?? 0),
            'replayEnabled'    => (bool) (int) ($row['replay_enabled'] ?? 0),
            'frontBaseCount'   => (int) ($row['front_base_count'] ?? 0),
            'registerCount'    => $registerCount,
        );

        // 可选字段：仅在有值时输出该键（对齐契约可选语义与 mock 缺失边界）。
        $cover = trim((string) ($row['cover_image'] ?? ''));
        if ($cover !== '') {
            $activity['coverImage'] = $cover;
        }
        $liveRoomId = trim((string) ($row['live_room_id'] ?? ''));
        if ($liveRoomId !== '') {
            $activity['liveRoomId'] = $liveRoomId;
        }
        $replayUrl = trim((string) ($row['replay_url'] ?? ''));
        if ($replayUrl !== '') {
            $activity['replayUrl'] = $replayUrl;
        }

        return $activity;
    }

    /**
     * 议程分类行 → 前端 AgendaCategory 契约（形态同 Stage：id/name/sortOrder/enabled）。
     *
     * @param array<string, mixed> $row hc_agenda_category 行（name 已解码为数组）
     * @return array{id: string, name: array{zh: string, en: string}, sortOrder: int, enabled: bool}
     */
    public static function agendaCategory(array $row): array
    {
        return array(
            'id'        => (string) ($row['category_id'] ?? ''),
            'name'      => Lang::normalize($row['name'] ?? null),
            'sortOrder' => (int) ($row['sort_order'] ?? 0),
            'enabled'   => (bool) (int) ($row['enabled'] ?? 0),
        );
    }

    /**
     * 嘉宾行 → 前端 Speaker 契约。
     *
     * 可选字段（bio）值为空时不输出该键；avatar 缺失输出空串（前端用首字母占位）。
     * isGuestCard=true 时前端提供「嘉宾名片」入口（点头像进 audience-card）。
     *
     * @param array<string, mixed> $row hc_speaker 行（name/company/title/bio 已解码为数组）
     * @return array<string, mixed> 前端 Speaker 契约
     */
    public static function speaker(array $row): array
    {
        $speaker = array(
            'id'          => (string) ($row['speaker_id'] ?? ''),
            'name'        => Lang::normalize($row['name'] ?? null),
            'avatar'      => trim((string) ($row['avatar'] ?? '')),
            'company'     => Lang::normalize($row['company'] ?? null),
            'title'       => Lang::normalize($row['title'] ?? null),
            'sortWeight'  => (int) ($row['sort_weight'] ?? 0),
            'isGuestCard' => (bool) (int) ($row['is_guest_card'] ?? 0),
        );

        $bio = Lang::normalize($row['bio'] ?? null);
        if ($bio['zh'] !== '' || $bio['en'] !== '') {
            $speaker['bio'] = $bio;
        }

        return $speaker;
    }

    /**
     * 议程行 → 前端 Agenda 契约。
     *
     * speaker_ids 归一为 string[]（多对多关联，可空数组）；可选字段（description/bpUrl）空值不输出键。
     *
     * @param array<string, mixed> $row hc_agenda 行（title/description 已解码、speaker_ids 已解码为数组）
     * @return array<string, mixed> 前端 Agenda 契约
     */
    public static function agenda(array $row): array
    {
        $agenda = array(
            'id'         => (string) ($row['agenda_id'] ?? ''),
            'categoryId' => self::idOrEmpty($row['category_id'] ?? null),
            'title'      => Lang::normalize($row['title'] ?? null),
            'startTime'  => (string) ($row['start_time'] ?? ''),
            'endTime'    => (string) ($row['end_time'] ?? ''),
            'speakerIds' => self::idList($row['speaker_ids'] ?? null),
        );

        $description = Lang::normalize($row['description'] ?? null);
        if ($description['zh'] !== '' || $description['en'] !== '') {
            $agenda['description'] = $description;
        }
        $bpUrl = trim((string) ($row['bp_url'] ?? ''));
        if ($bpUrl !== '') {
            $agenda['bpUrl'] = $bpUrl;
        }

        return $agenda;
    }

    /**
     * 报名观众合并行 → 前端 AudienceLite 契约（报名表单字段优先、缺省回退账号资料）。
     *
     * 「仅返回已填写姓名的报名用户」：解析后姓名为空时返回 null（由 {@see ActivityDetailService} 过滤）。
     *  - company/title 为单语 VARCHAR（报名表单或账号资料），统一包成 {zh,en}（en 留空，前端 pickText 回退 zh）；
     *  - email【脱敏】（报名观众展示处不回显明文，与名片同口径）：有值 → 支持邮件联系、缺失 → 仅可提交交流意向；
     *  - isGuest 由账号 effective_role_code 派生（嘉宾=speaker 角色 Role::GUEST，点卡进 audience-card）；
     *  - identity 取身份标签数组主身份（首个合法编码 → IdentityTag），intro 取账号简介；空则不输出对应键。
     *
     * @param array<string, mixed> $row listSignupAudiences 合并行
     * @return array<string, mixed>|null AudienceLite，姓名为空返回 null
     */
    public static function audience(array $row): ?array
    {
        $name = self::firstNonEmpty(
            self::nullableTrim($row['signup_name'] ?? null),
            self::nullableTrim($row['real_name'] ?? null),
        );
        if ($name === '') {
            return null;
        }

        $company = self::firstNonEmpty(
            self::nullableTrim($row['signup_company'] ?? null),
            self::nullableTrim($row['organization'] ?? null),
        );
        $title = self::firstNonEmpty(
            self::nullableTrim($row['signup_title'] ?? null),
            self::nullableTrim($row['position'] ?? null),
        );
        $emailRaw = self::firstNonEmpty(
            self::nullableTrim($row['signup_email'] ?? null),
            self::nullableTrim($row['email'] ?? null),
        );

        $audience = array(
            'userId'  => (string) ($row['user_id'] ?? ''),
            'name'    => $name,
            'avatar'  => trim((string) ($row['avatar_url'] ?? '')),
            'company' => Lang::normalize($company),
            'title'   => Lang::normalize($title),
            'isGuest' => (string) ($row['effective_role_code'] ?? '') === Role::GUEST,
        );

        $identity = IdentityTags::primaryTag($row['identity_tags'] ?? array());
        if ($identity !== null) {
            $audience['identity'] = $identity;
        }

        $intro = Lang::normalize(self::nullableTrim($row['bio'] ?? null));
        if ($intro['zh'] !== '' || $intro['en'] !== '') {
            $audience['intro'] = $intro;
        }

        if ($emailRaw !== '') {
            $audience['email'] = Mask::email($emailRaw);
        }

        return $audience;
    }

    /**
     * 活动详情：在活动卡片基础上叠加详情专属字段（封面恒为 string、介绍、议程分类/议程/嘉宾/报名观众）。
     *
     * @param array<string, mixed>            $row              hc_activity 行（title/intro/location 已解码）
     * @param int                             $registerCount    有效报名数
     * @param string                          $userSignupStatus 当前用户报名状态
     * @param array<int, array<string,mixed>> $agendaCategories 议程分类（已 present）
     * @param array<int, array<string,mixed>> $agenda           议程（已 present）
     * @param array<int, array<string,mixed>> $speakers         嘉宾（已 present）
     * @param array<int, array<string,mixed>> $audiences        报名观众（已 present + 过滤空名）
     * @return array<string, mixed> 前端 ActivityDetail 契约
     */
    public static function detail(
        array $row,
        int $registerCount,
        string $userSignupStatus,
        array $agendaCategories,
        array $agenda,
        array $speakers,
        array $audiences,
    ): array {
        $detail = self::activity($row, $registerCount, $userSignupStatus);

        // 详情封面契约为必填 string（活动卡片为可选）：缺省回退空串。
        $detail['coverImage']       = trim((string) ($row['cover_image'] ?? ''));
        $detail['intro']            = Lang::normalize($row['intro'] ?? null);
        $detail['agendaCategories'] = $agendaCategories;
        $detail['agenda']           = $agenda;
        $detail['speakers']         = $speakers;
        $detail['audiences']        = $audiences;

        return $detail;
    }

    /**
     * 分舞台 id 归一：NULL / 0 / 空 → 空串（前端 stageId 为必填 string，无归属活动给空串）。
     *
     * @param mixed $stageId
     */
    private static function idOrEmpty(mixed $stageId): string
    {
        if ($stageId === null) {
            return '';
        }
        $value = (string) $stageId;

        return ($value === '' || $value === '0') ? '' : $value;
    }

    /**
     * 关联 id 数组归一为 string[]（兼容已解码数组与历史 JSON 字符串，过滤空 / 0）。
     *
     * @param mixed $ids speaker_ids（数组 / JSON 字符串 / null）
     * @return string[]
     */
    private static function idList(mixed $ids): array
    {
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($ids)) {
            return array();
        }

        $list = array();
        foreach ($ids as $id) {
            $value = self::idOrEmpty($id);
            if ($value !== '') {
                $list[] = $value;
            }
        }

        return $list;
    }

    /**
     * 取首个非空串（用于报名表单字段优先、缺省回退账号资料）。
     */
    private static function firstNonEmpty(string ...$values): string
    {
        foreach ($values as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * 归一为去空白字符串：null → ''，否则 (string) 后 trim。
     *
     * @param mixed $value
     */
    private static function nullableTrim(mixed $value): string
    {
        return $value === null ? '' : trim((string) $value);
    }
}
