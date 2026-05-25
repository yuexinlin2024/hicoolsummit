<?php

declare(strict_types=1);

namespace App\Model;

use App\Domain\Activity\ActivityRepository;

use function PhalApi\DI;

/**
 * 活动域数据访问（NotORM / MySQL · hc_stage / hc_activity / hc_activity_signup）
 *
 * {@see ActivityRepository} 的生产实现：
 *  - 经 `DI()->notorm->stage` / `->activity` / `->activity_signup` 访问对应表（前缀由 config/dbs.php 注入，默认 hc_）；
 *  - 在边界完成 JSON 列（stage.name / activity.title,intro,location）解码，使业务/展示层始终拿到 PHP 数组；
 *  - 全部用显式 where（不依赖全局 key=id 配置，规避 PK 与本表不一致的坑，同 UserModel）。
 *
 * NotORM 连接为延时加载（bootstrap 闭包），未访问数据库不连接；本类不在构造期触碰 DB。
 * 与既有「真实实现靠 php -l + 运行时 smoke、纯类逻辑靠单测」约定一致，DB 行为不写单元测试。
 */
final class ActivityModel implements ActivityRepository
{
    /** 活动可翻译 JSON 列（写入前编码、读取后解码）。 */
    private const ACTIVITY_JSON_COLUMNS = array('title', 'intro', 'location');

    /** 嘉宾可翻译 JSON 列。 */
    private const SPEAKER_JSON_COLUMNS = array('name', 'company', 'title', 'topic', 'bio');

    /** 议程可翻译 / 数组 JSON 列（speaker_ids 为关联嘉宾 id 数组）。 */
    private const AGENDA_JSON_COLUMNS = array('title', 'description', 'speaker_ids');

    public function listEnabledStages(): array
    {
        $result = DI()->notorm->stage
            ->where('enabled', 1)
            ->order('sort_order')
            ->order('stage_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), array('name'));
        }

        return $rows;
    }

    public function listActivities(?string $date, ?int $stageId): array
    {
        $query = DI()->notorm->activity->where('signup_enabled', 1);

        if ($date !== null && trim($date) !== '') {
            $query = $query->where('activity_date', trim($date));
        }
        if ($stageId !== null && $stageId > 0) {
            $query = $query->where('stage_id', $stageId);
        }

        $query = $query->order('activity_date')->order('start_time')->order('activity_id');

        $rows = array();
        foreach ($query as $row) {
            $rows[] = $this->decodeJsonColumns(
                iterator_to_array($row),
                array('title', 'intro', 'location'),
            );
        }

        return $rows;
    }

    public function signupCounts(array $activityIds): array
    {
        $ids = $this->intIds($activityIds);
        if ($ids === array()) {
            return array();
        }

        $result = DI()->notorm->activity_signup
            ->select('activity_id')
            ->where('activity_id', $ids)
            ->where('status', 1);

        $counts = array();
        foreach ($result as $row) {
            $activityId = (int) $row['activity_id'];
            $counts[$activityId] = ($counts[$activityId] ?? 0) + 1;
        }

        return $counts;
    }

    public function signedActivityIds(int $userId, array $activityIds): array
    {
        if ($userId <= 0) {
            return array();
        }
        $ids = $this->intIds($activityIds);
        if ($ids === array()) {
            return array();
        }

        $result = DI()->notorm->activity_signup
            ->select('activity_id')
            ->where('user_id', $userId)
            ->where('status', 1)
            ->where('activity_id', $ids);

        $signed = array();
        foreach ($result as $row) {
            $signed[] = (int) $row['activity_id'];
        }

        return $signed;
    }

    public function findVisibleActivity(int $activityId): ?array
    {
        if ($activityId <= 0) {
            return null;
        }

        $row = DI()->notorm->activity
            ->where('activity_id', $activityId)
            ->where('signup_enabled', 1)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(
            iterator_to_array($row),
            array('title', 'intro', 'location'),
        );
    }

    public function incrementViewCount(int $activityId): void
    {
        if ($activityId <= 0) {
            return;
        }

        // 原子自增：SET view_count = view_count + 1（NotORM_Literal 原样拼入 SQL，避免读-改-写竞态）。
        DI()->notorm->activity
            ->where('activity_id', $activityId)
            ->update(array('view_count' => new \NotORM_Literal('view_count + 1')));
    }

    public function listAgendaCategories(): array
    {
        $result = DI()->notorm->agenda_category
            ->where('enabled', 1)
            ->order('sort_order')
            ->order('category_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(iterator_to_array($row), array('name'));
        }

        return $rows;
    }

    public function listSpeakers(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        $result = DI()->notorm->speaker
            ->where('activity_id', $activityId)
            ->order('sort_weight')
            ->order('speaker_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(
                iterator_to_array($row),
                array('name', 'company', 'title', 'topic', 'bio'),
            );
        }

        return $rows;
    }

    public function listAgendas(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        $result = DI()->notorm->agenda
            ->where('activity_id', $activityId)
            ->order('start_time')
            ->order('agenda_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = $this->decodeJsonColumns(
                iterator_to_array($row),
                array('title', 'description', 'speaker_ids'),
            );
        }

        return $rows;
    }

    public function listSignupAudiences(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        // ① 有效报名（status=1），按报名时间升序。
        $signups = DI()->notorm->activity_signup
            ->where('activity_id', $activityId)
            ->where('status', 1)
            ->order('created_at')
            ->order('signup_id');

        $signupRows = array();
        $userIds    = array();
        foreach ($signups as $row) {
            $signupRow = iterator_to_array($row);
            $userId    = (int) ($signupRow['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }
            $signupRows[]      = $signupRow;
            $userIds[$userId]  = $userId;
        }
        if ($signupRows === array()) {
            return array();
        }

        // ② 一次 IN 查询取账号资料，建 user_id => 行映射（identity_tags 解码为数组）。
        $userMap = array();
        $users   = DI()->notorm->user->where('user_id', array_values($userIds));
        foreach ($users as $userRow) {
            $u = $this->decodeJsonColumns(iterator_to_array($userRow), array('identity_tags'));
            $userMap[(int) ($u['user_id'] ?? 0)] = $u;
        }

        // ③ 合并：报名表单同名字段以 signup_ 前缀消歧，叠加账号资料列（缺账号则仅报名字段）。
        $merged = array();
        foreach ($signupRows as $signupRow) {
            $userId = (int) ($signupRow['user_id'] ?? 0);
            $user   = $userMap[$userId] ?? array();

            $merged[] = array(
                'user_id'             => $userId,
                'signup_name'         => $signupRow['name'] ?? null,
                'signup_company'      => $signupRow['company'] ?? null,
                'signup_title'        => $signupRow['title'] ?? null,
                'signup_email'        => $signupRow['email'] ?? null,
                'real_name'           => $user['real_name'] ?? null,
                'avatar_url'          => $user['avatar_url'] ?? null,
                'organization'        => $user['organization'] ?? null,
                'position'            => $user['position'] ?? null,
                'bio'                 => $user['bio'] ?? null,
                'email'               => $user['email'] ?? null,
                'effective_role_code' => $user['effective_role_code'] ?? '',
                'identity_tags'       => $user['identity_tags'] ?? array(),
            );
        }

        return $merged;
    }

    public function upsertSignup(int $activityId, int $userId, array $form): void
    {
        if ($activityId <= 0 || $userId <= 0) {
            return;
        }

        $existing = DI()->notorm->activity_signup
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->fetch();

        if ($existing === false || $existing === null) {
            // 新增：报名表单字段 + 关联键 + 有效状态。
            DI()->notorm->activity_signup->insert(array_merge($form, array(
                'activity_id' => $activityId,
                'user_id'     => $userId,
                'status'      => 1,
            )));

            return;
        }

        // 已有报名：重新激活并按本次提供项覆盖表单字段（uniq(activity_id,user_id) 保证至多一条）。
        DI()->notorm->activity_signup
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->update(array_merge($form, array('status' => 1)));
    }

    public function listAgendaRefsForUser(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        // ① 该用户关联的嘉宾记录（hc_speaker.user_id），收集 speaker_id 与所属 activity_id。
        $speakerIds  = array();
        $activityIds = array();
        $speakers = DI()->notorm->speaker->where('user_id', $userId);
        foreach ($speakers as $row) {
            $sid = (int) ($row['speaker_id'] ?? 0);
            $aid = (int) ($row['activity_id'] ?? 0);
            if ($sid > 0) {
                $speakerIds[$sid] = $sid;
            }
            if ($aid > 0) {
                $activityIds[$aid] = $aid;
            }
        }
        if ($speakerIds === array() || $activityIds === array()) {
            return array();
        }

        // ② 这些活动下的议程，过滤 speaker_ids 与该用户 speaker_id 有交集者。
        $agendaRows = array();
        foreach (DI()->notorm->agenda->where('activity_id', array_values($activityIds)) as $row) {
            $decoded = $this->decodeJsonColumns(iterator_to_array($row), array('title', 'speaker_ids'));
            $ids = is_array($decoded['speaker_ids'] ?? null) ? $decoded['speaker_ids'] : array();
            foreach ($ids as $sid) {
                if (isset($speakerIds[(int) $sid])) {
                    $agendaRows[] = $decoded;
                    break;
                }
            }
        }
        if ($agendaRows === array()) {
            return array();
        }

        // ③ 取相关活动（activity_date + stage_id），建 activity_id => 行映射；收集 stage_id。
        $matchedActivityIds = array();
        foreach ($agendaRows as $a) {
            $aid = (int) ($a['activity_id'] ?? 0);
            if ($aid > 0) {
                $matchedActivityIds[$aid] = $aid;
            }
        }
        $activityMap = array();
        $stageIds    = array();
        foreach (DI()->notorm->activity->where('activity_id', array_values($matchedActivityIds)) as $row) {
            $a   = iterator_to_array($row);
            $aid = (int) ($a['activity_id'] ?? 0);
            $activityMap[$aid] = $a;
            $sid = (int) ($a['stage_id'] ?? 0);
            if ($sid > 0) {
                $stageIds[$sid] = $sid;
            }
        }

        // ④ 取分舞台名称，建 stage_id => {zh,en}。
        $stageMap = array();
        if ($stageIds !== array()) {
            foreach (DI()->notorm->stage->where('stage_id', array_values($stageIds)) as $row) {
                $s = $this->decodeJsonColumns(iterator_to_array($row), array('name'));
                $stageMap[(int) ($s['stage_id'] ?? 0)] = is_array($s['name'] ?? null) ? $s['name'] : array();
            }
        }

        // ⑤ 组装参与议程展示行，按活动日期、议程开始时间升序。
        $refs = array();
        foreach ($agendaRows as $a) {
            $aid     = (int) ($a['activity_id'] ?? 0);
            $act     = $activityMap[$aid] ?? array();
            $stageId = (int) ($act['stage_id'] ?? 0);
            $refs[] = array(
                'activity_id'   => $aid,
                'agenda_title'  => is_array($a['title'] ?? null) ? $a['title'] : array(),
                'start_time'    => $this->nullableString($a['start_time'] ?? null),
                'activity_date' => $this->nullableString($act['activity_date'] ?? null),
                'stage_name'    => $stageMap[$stageId] ?? null,
            );
        }

        usort($refs, static function (array $x, array $y): int {
            return array((string) ($x['activity_date'] ?? ''), (string) ($x['start_time'] ?? ''))
                <=> array((string) ($y['activity_date'] ?? ''), (string) ($y['start_time'] ?? ''));
        });

        return $refs;
    }

    public function findOwnedActivity(int $activityId, int $userId): ?array
    {
        if ($activityId <= 0 || $userId <= 0) {
            return null;
        }

        // ① 负责人归属校验（hc_activity_owner uniq(activity_id,user_id)）。
        $owner = DI()->notorm->activity_owner
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->fetch();
        if ($owner === false || $owner === null) {
            return null;
        }

        // ② 取活动行【不过滤 signup_enabled】（管理可见已关闭活动）。
        $row = DI()->notorm->activity
            ->where('activity_id', $activityId)
            ->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(
            iterator_to_array($row),
            array('title', 'intro', 'location'),
        );
    }

    public function firstOwnedActivityId(int $userId): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        // ① 收集负责的 activity_id。
        $ownedIds = array();
        foreach (DI()->notorm->activity_owner->where('user_id', $userId) as $row) {
            $aid = (int) ($row['activity_id'] ?? 0);
            if ($aid > 0) {
                $ownedIds[$aid] = $aid;
            }
        }
        if ($ownedIds === array()) {
            return null;
        }

        // ② 这些活动按日期、起止时间、id 升序取首个（默认管理活动）。
        $result = DI()->notorm->activity
            ->where('activity_id', array_values($ownedIds))
            ->order('activity_date')
            ->order('start_time')
            ->order('activity_id');
        foreach ($result as $row) {
            $aid = (int) ($row['activity_id'] ?? 0);

            return $aid > 0 ? $aid : null;
        }

        return null;
    }

    public function speakerCount(int $activityId): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        return (int) DI()->notorm->speaker->where('activity_id', $activityId)->count('*');
    }

    public function agendaCount(int $activityId): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        return (int) DI()->notorm->agenda->where('activity_id', $activityId)->count('*');
    }

    // ───────────────────────── 活动 / 嘉宾 / 议程管理写（US-074） ─────────────────────────

    public function listOwnerCandidates(): array
    {
        $result = DI()->notorm->user
            ->select('user_id, real_name, organization, position')
            ->order('user_id');

        $rows = array();
        foreach ($result as $row) {
            $rows[] = iterator_to_array($row);
        }

        return $rows;
    }

    public function listActivityOwnerIds(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        $ids = array();
        foreach (DI()->notorm->activity_owner->where('activity_id', $activityId) as $row) {
            $uid = (int) ($row['user_id'] ?? 0);
            if ($uid > 0) {
                $ids[$uid] = $uid;
            }
        }

        return array_values($ids);
    }

    public function createActivity(array $attributes): int
    {
        $result = DI()->notorm->activity->insert(
            $this->encodeJsonColumns($attributes, self::ACTIVITY_JSON_COLUMNS),
        );
        if ($result === false) {
            return 0;
        }

        // NotORM insert 返回行对象，主键列（dbs key=id）被置为 lastInsertId（即新自增 id，与列名无关，同 ExhibitorModel）。
        return (int) ($result['id'] ?? $result['activity_id'] ?? 0);
    }

    public function updateActivity(int $activityId, array $attributes): void
    {
        if ($activityId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->activity
            ->where('activity_id', $activityId)
            ->update($this->encodeJsonColumns($attributes, self::ACTIVITY_JSON_COLUMNS));
    }

    public function setActivityOwners(int $activityId, array $userIds): void
    {
        if ($activityId <= 0) {
            return;
        }

        // 重置：先删旧关联，再按去重后的 user_id 写新关联（uniq(activity_id,user_id) 保证不重复）。
        DI()->notorm->activity_owner->where('activity_id', $activityId)->delete();

        foreach ($this->intIds($userIds) as $userId) {
            DI()->notorm->activity_owner->insert(array(
                'activity_id' => $activityId,
                'user_id'     => $userId,
            ));
        }
    }

    public function setSignupEnabled(int $activityId, bool $enabled): void
    {
        if ($activityId <= 0) {
            return;
        }

        DI()->notorm->activity
            ->where('activity_id', $activityId)
            ->update(array('signup_enabled' => $enabled ? 1 : 0));
    }

    public function findSpeaker(int $speakerId): ?array
    {
        if ($speakerId <= 0) {
            return null;
        }

        $row = DI()->notorm->speaker->where('speaker_id', $speakerId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::SPEAKER_JSON_COLUMNS);
    }

    public function createSpeaker(int $activityId, array $attributes): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        $result = DI()->notorm->speaker->insert($this->encodeJsonColumns(
            array_merge($attributes, array('activity_id' => $activityId)),
            self::SPEAKER_JSON_COLUMNS,
        ));
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['speaker_id'] ?? 0);
    }

    public function updateSpeaker(int $speakerId, array $attributes): void
    {
        if ($speakerId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->speaker
            ->where('speaker_id', $speakerId)
            ->update($this->encodeJsonColumns($attributes, self::SPEAKER_JSON_COLUMNS));
    }

    public function deleteSpeaker(int $speakerId): void
    {
        if ($speakerId <= 0) {
            return;
        }

        DI()->notorm->speaker->where('speaker_id', $speakerId)->delete();
    }

    public function reorderSpeakers(int $activityId, array $orderedSpeakerIds): void
    {
        if ($activityId <= 0) {
            return;
        }

        $weight = 0;
        foreach ($orderedSpeakerIds as $speakerId) {
            $id = (int) $speakerId;
            if ($id <= 0) {
                continue;
            }
            // where 双条件（speaker_id + activity_id）防越权改他活动嘉宾权重。
            DI()->notorm->speaker
                ->where('speaker_id', $id)
                ->where('activity_id', $activityId)
                ->update(array('sort_weight' => $weight));
            $weight++;
        }
    }

    public function findAgenda(int $agendaId): ?array
    {
        if ($agendaId <= 0) {
            return null;
        }

        $row = DI()->notorm->agenda->where('agenda_id', $agendaId)->fetch();
        if ($row === false || $row === null) {
            return null;
        }

        return $this->decodeJsonColumns(iterator_to_array($row), self::AGENDA_JSON_COLUMNS);
    }

    public function createAgenda(int $activityId, array $attributes): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        $result = DI()->notorm->agenda->insert($this->encodeJsonColumns(
            array_merge($attributes, array('activity_id' => $activityId)),
            self::AGENDA_JSON_COLUMNS,
        ));
        if ($result === false) {
            return 0;
        }

        return (int) ($result['id'] ?? $result['agenda_id'] ?? 0);
    }

    public function updateAgenda(int $agendaId, array $attributes): void
    {
        if ($agendaId <= 0 || $attributes === array()) {
            return;
        }

        DI()->notorm->agenda
            ->where('agenda_id', $agendaId)
            ->update($this->encodeJsonColumns($attributes, self::AGENDA_JSON_COLUMNS));
    }

    public function deleteAgenda(int $agendaId): void
    {
        if ($agendaId <= 0) {
            return;
        }

        DI()->notorm->agenda->where('agenda_id', $agendaId)->delete();
    }

    /**
     * 写入前：把指定列中的数组值编码为 JSON 字符串（多语言 {zh,en} / id 数组），其余原样保留
     * （JSON 编解码只在本 Model 边界完成，同 ExhibitorModel 口径）。
     *
     * @param array<string, mixed> $attributes
     * @param string[]             $columns
     * @return array<string, mixed>
     */
    private function encodeJsonColumns(array $attributes, array $columns): array
    {
        foreach ($columns as $column) {
            if (array_key_exists($column, $attributes) && is_array($attributes[$column])) {
                $attributes[$column] = json_encode($attributes[$column], JSON_UNESCAPED_UNICODE);
            }
        }

        return $attributes;
    }

    /** null / 空白归一为 null，否则原样字符串（参与议程时间/日期可空字段）。 */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);

        return $str === '' ? null : $str;
    }

    /**
     * 把整型 id 列表去重归一（过滤非正值），用于 IN 查询。
     *
     * @param array<int|string, mixed> $ids
     * @return int[]
     */
    private function intIds(array $ids): array
    {
        $result = array();
        foreach ($ids as $id) {
            $value = (int) $id;
            if ($value > 0) {
                $result[$value] = $value;
            }
        }

        return array_values($result);
    }

    /**
     * 把指定 JSON 列解码为 PHP 数组（{zh,en}），使上层始终拿到数组形态（同 UserModel 口径）。
     *
     * @param array<string, mixed> $row
     * @param string[]             $columns
     * @return array<string, mixed>
     */
    private function decodeJsonColumns(array $row, array $columns): array
    {
        foreach ($columns as $column) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (is_string($row[$column])) {
                $decoded = json_decode($row[$column], true);
                $row[$column] = is_array($decoded) ? $decoded : array();
            } elseif (!is_array($row[$column])) {
                $row[$column] = array();
            }
        }

        return $row;
    }
}
