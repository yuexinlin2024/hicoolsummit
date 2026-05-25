<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\I18n\Lang;

/**
 * 活动管理编辑序列化（DB 行 → 前端管理契约 · US-074）
 *
 * 纯静态，前端 `types/activity.ts` 的管理视图契约对位（camelCase）：
 *  - {@see ownerOption}      → ActivityOwnerOption（编辑活动页负责人候选）
 *  - {@see editableActivity} → EditableActivity（编辑活动页回填，含直播配置 / 人数基数 / 负责人 id 列表）
 *  - {@see managedSpeaker}   → ManagedSpeaker（嘉宾列表 + 编辑回填，含手机/邮箱/主题/排序权重）
 *  - {@see managedAgenda}    → ManagedAgenda（议程列表 + 编辑回填，含分类/关联嘉宾/起止时间）
 *
 * ⚠️【多语言不降维】可翻译字段（name/title/location/intro/company/topic/bio/description）在前端契约里是
 *    `LangText`（{zh,en}），由前端 pickText 客户端取值——故保留 {zh,en} 对象（同 {@see ActivityPresenter}）。
 *    单语账号字段（real_name/organization/position）经 {@see Lang::normalize} 归一为 {zh,en}（en 留空，前端回退 zh）。
 *
 * 可选字段（phone/email/topic/bio/endTime/description/bpUrl）值为空时【不输出该键】（对齐契约可选语义与
 * mock「可选字段缺失」边界）；编辑回填恒输出的表单字段（cover/liveRoomId/replayUrl）即使为空也输出空串，
 * 便于前端表单双向绑定。
 */
final class ActivityMgmtPresenter
{
    /**
     * 负责人候选行 → 前端 ActivityOwnerOption。
     *
     * @param array<string, mixed> $row 候选用户行（user_id / real_name / organization / position）
     * @return array<string, mixed> 前端 ActivityOwnerOption 契约
     */
    public static function ownerOption(array $row): array
    {
        $option = array(
            'id'   => (string) ($row['user_id'] ?? ''),
            'name' => Lang::normalize($row['real_name'] ?? null),
        );

        $company = Lang::normalize($row['organization'] ?? null);
        if ($company['zh'] !== '' || $company['en'] !== '') {
            $option['company'] = $company;
        }
        $title = Lang::normalize($row['position'] ?? null);
        if ($title['zh'] !== '' || $title['en'] !== '') {
            $option['title'] = $title;
        }

        return $option;
    }

    /**
     * 活动行 + 负责人 id 列表 → 前端 EditableActivity（编辑活动页回填）。
     *
     * liveEnabled 取 hc_activity.can_live（直播开关）；负责人 ownerIds 由 {@see ActivityRepository::listActivityOwnerIds}
     * 查得后传入（避免 presenter 触碰仓储）。cover/liveRoomId/replayUrl 恒输出空串，便于表单绑定。
     *
     * @param array<string, mixed> $row      hc_activity 行（title/intro/location 已解码为数组）
     * @param int[]                $ownerIds 负责人 user_id 列表
     * @return array<string, mixed> 前端 EditableActivity 契约
     */
    public static function editableActivity(array $row, array $ownerIds): array
    {
        return array(
            'id'             => (string) ($row['activity_id'] ?? ''),
            'cover'          => trim((string) ($row['cover_image'] ?? '')),
            'stageId'        => self::idOrEmpty($row['stage_id'] ?? null),
            'name'           => Lang::normalize($row['title'] ?? null),
            'ownerIds'       => self::idStrings($ownerIds),
            'date'           => (string) ($row['activity_date'] ?? ''),
            'startTime'      => (string) ($row['start_time'] ?? ''),
            'endTime'        => (string) ($row['end_time'] ?? ''),
            'location'       => Lang::normalize($row['location'] ?? null),
            'capacity'       => (int) ($row['capacity'] ?? 0),
            'frontBaseCount' => (int) ($row['front_base_count'] ?? 0),
            'intro'          => Lang::normalize($row['intro'] ?? null),
            'liveEnabled'    => (bool) (int) ($row['can_live'] ?? 0),
            'liveRoomId'     => trim((string) ($row['live_room_id'] ?? '')),
            'replayEnabled'  => (bool) (int) ($row['replay_enabled'] ?? 0),
            'replayUrl'      => trim((string) ($row['replay_url'] ?? '')),
        );
    }

    /**
     * 嘉宾行 → 前端 ManagedSpeaker（列表 + 编辑回填）。
     *
     * @param array<string, mixed> $row hc_speaker 行（name/company/title/topic/bio 已解码为数组）
     * @return array<string, mixed> 前端 ManagedSpeaker 契约
     */
    public static function managedSpeaker(array $row): array
    {
        $speaker = array(
            'id'         => (string) ($row['speaker_id'] ?? ''),
            'name'       => Lang::normalize($row['name'] ?? null),
            'avatar'     => trim((string) ($row['avatar'] ?? '')),
            'company'    => Lang::normalize($row['company'] ?? null),
            'title'      => Lang::normalize($row['title'] ?? null),
            'sortWeight' => (int) ($row['sort_weight'] ?? 0),
        );

        $phone = trim((string) ($row['phone'] ?? ''));
        if ($phone !== '') {
            $speaker['phone'] = $phone;
        }
        $email = trim((string) ($row['email'] ?? ''));
        if ($email !== '') {
            $speaker['email'] = $email;
        }
        $topic = Lang::normalize($row['topic'] ?? null);
        if ($topic['zh'] !== '' || $topic['en'] !== '') {
            $speaker['topic'] = $topic;
        }
        $bio = Lang::normalize($row['bio'] ?? null);
        if ($bio['zh'] !== '' || $bio['en'] !== '') {
            $speaker['bio'] = $bio;
        }

        return $speaker;
    }

    /**
     * 议程行 → 前端 ManagedAgenda（列表 + 编辑回填）。
     *
     * @param array<string, mixed> $row hc_agenda 行（title/description 已解码、speaker_ids 已解码为数组）
     * @return array<string, mixed> 前端 ManagedAgenda 契约
     */
    public static function managedAgenda(array $row): array
    {
        $agenda = array(
            'id'         => (string) ($row['agenda_id'] ?? ''),
            'categoryId' => self::idOrEmpty($row['category_id'] ?? null),
            'title'      => Lang::normalize($row['title'] ?? null),
            'startTime'  => (string) ($row['start_time'] ?? ''),
            'speakerIds' => self::idList($row['speaker_ids'] ?? null),
        );

        $endTime = trim((string) ($row['end_time'] ?? ''));
        if ($endTime !== '') {
            $agenda['endTime'] = $endTime;
        }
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
     * id 归一：NULL / 0 / 空 → 空串（前端 stageId/categoryId 为必填 string，无归属给空串）。
     *
     * @param mixed $id
     */
    private static function idOrEmpty(mixed $id): string
    {
        if ($id === null) {
            return '';
        }
        $value = (string) $id;

        return ($value === '' || $value === '0') ? '' : $value;
    }

    /**
     * int[] → string[]（过滤非正值），供 ownerIds 输出。
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function idStrings(array $ids): array
    {
        $list = array();
        foreach ($ids as $id) {
            $value = (int) $id;
            if ($value > 0) {
                $list[] = (string) $value;
            }
        }

        return $list;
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
}
