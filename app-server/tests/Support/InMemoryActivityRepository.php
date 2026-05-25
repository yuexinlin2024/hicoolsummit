<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Activity\ActivityRepository;

/**
 * 活动域仓储 · 进程内内存实现（测试替身）
 *
 * 仅供单元测试使用，无需数据库即可覆盖 {@see \App\Domain\Activity\ScheduleService} 的业务分支。
 * 行形态与生产实现 {@see \App\Model\ActivityModel} 对齐：snake_case 列名、JSON 列（name/title/intro/location）
 * 为已解码的 PHP 数组。可见性过滤与排序是仓储职责，本替身按生产口径复刻：
 *  - listEnabledStages() 只返回 enabled=1，按 sort_order、stage_id 升序；
 *  - listActivities() 只返回 signup_enabled=1，按 activity_date、start_time、activity_id 升序，可选过滤。
 */
final class InMemoryActivityRepository implements ActivityRepository
{
    /** @var array<int, array<string, mixed>> 分舞台行 */
    private array $stages = array();

    /** @var array<int, array<string, mixed>> 活动行 */
    private array $activities = array();

    /** @var array<int, array<string, mixed>> 报名行（activity_id/user_id/status） */
    private array $signups = array();

    /** @var array<int, array<string, mixed>> 议程分类行 */
    private array $agendaCategories = array();

    /** @var array<int, array<string, mixed>> 嘉宾行 */
    private array $speakers = array();

    /** @var array<int, array<string, mixed>> 议程行 */
    private array $agendas = array();

    /** @var array<int, array<string, mixed>> 用户账号行（user_id 关联报名观众） */
    private array $users = array();

    /** @var array<int, int> activity_id => 累计 PV（incrementViewCount 自增，供断言 PV 累计） */
    private array $viewCounts = array();

    /** @var array<int, array<int, array<string, mixed>>> user_id => 参与议程展示行列表（直接注入，跨表装配由生产实现 smoke 验） */
    private array $agendaRefsByUser = array();

    /** @var array<int, array{activity_id: int, user_id: int}> 活动负责人关联（hc_activity_owner 对位） */
    private array $owners = array();

    public function listEnabledStages(): array
    {
        $rows = array_values(array_filter(
            $this->stages,
            static fn (array $s): bool => (int) ($s['enabled'] ?? 0) === 1,
        ));

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['stage_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['stage_id'] ?? 0));
        });

        return $rows;
    }

    public function listActivities(?string $date, ?int $stageId): array
    {
        $rows = array_values(array_filter($this->activities, static function (array $a) use ($date, $stageId): bool {
            if ((int) ($a['signup_enabled'] ?? 0) !== 1) {
                return false;
            }
            if ($date !== null && trim($date) !== '' && (string) ($a['activity_date'] ?? '') !== trim($date)) {
                return false;
            }
            if ($stageId !== null && $stageId > 0 && (int) ($a['stage_id'] ?? 0) !== $stageId) {
                return false;
            }

            return true;
        }));

        usort($rows, static function (array $a, array $b): int {
            return array(
                (string) ($a['activity_date'] ?? ''),
                (string) ($a['start_time'] ?? ''),
                (int) ($a['activity_id'] ?? 0),
            ) <=> array(
                (string) ($b['activity_date'] ?? ''),
                (string) ($b['start_time'] ?? ''),
                (int) ($b['activity_id'] ?? 0),
            );
        });

        return $rows;
    }

    public function signupCounts(array $activityIds): array
    {
        $ids = $this->intIds($activityIds);
        if ($ids === array()) {
            return array();
        }

        $counts = array();
        foreach ($this->signups as $signup) {
            if ((int) ($signup['status'] ?? 0) !== 1) {
                continue;
            }
            $activityId = (int) ($signup['activity_id'] ?? 0);
            if (!in_array($activityId, $ids, true)) {
                continue;
            }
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

        $signed = array();
        foreach ($this->signups as $signup) {
            if ((int) ($signup['status'] ?? 0) !== 1) {
                continue;
            }
            if ((int) ($signup['user_id'] ?? 0) !== $userId) {
                continue;
            }
            $activityId = (int) ($signup['activity_id'] ?? 0);
            if (in_array($activityId, $ids, true)) {
                $signed[$activityId] = $activityId;
            }
        }

        return array_values($signed);
    }

    public function findVisibleActivity(int $activityId): ?array
    {
        if ($activityId <= 0) {
            return null;
        }
        foreach ($this->activities as $activity) {
            if ((int) ($activity['activity_id'] ?? 0) !== $activityId) {
                continue;
            }
            // 与生产口径一致：关闭（signup_enabled=0）不可见。
            if ((int) ($activity['signup_enabled'] ?? 0) !== 1) {
                return null;
            }

            return $activity;
        }

        return null;
    }

    public function incrementViewCount(int $activityId): void
    {
        if ($activityId <= 0) {
            return;
        }
        $this->viewCounts[$activityId] = ($this->viewCounts[$activityId] ?? 0) + 1;
    }

    public function listAgendaCategories(): array
    {
        $rows = array_values(array_filter(
            $this->agendaCategories,
            static fn (array $c): bool => (int) ($c['enabled'] ?? 0) === 1,
        ));

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_order'] ?? 0), (int) ($a['category_id'] ?? 0))
                <=> array((int) ($b['sort_order'] ?? 0), (int) ($b['category_id'] ?? 0));
        });

        return $rows;
    }

    public function listSpeakers(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }
        $rows = array_values(array_filter(
            $this->speakers,
            static fn (array $s): bool => (int) ($s['activity_id'] ?? 0) === $activityId,
        ));

        usort($rows, static function (array $a, array $b): int {
            return array((int) ($a['sort_weight'] ?? 0), (int) ($a['speaker_id'] ?? 0))
                <=> array((int) ($b['sort_weight'] ?? 0), (int) ($b['speaker_id'] ?? 0));
        });

        return $rows;
    }

    public function listAgendas(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }
        $rows = array_values(array_filter(
            $this->agendas,
            static fn (array $a): bool => (int) ($a['activity_id'] ?? 0) === $activityId,
        ));

        usort($rows, static function (array $a, array $b): int {
            return array((string) ($a['start_time'] ?? ''), (int) ($a['agenda_id'] ?? 0))
                <=> array((string) ($b['start_time'] ?? ''), (int) ($b['agenda_id'] ?? 0));
        });

        return $rows;
    }

    public function listSignupAudiences(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        $rows = array_values(array_filter($this->signups, static function (array $s) use ($activityId): bool {
            return (int) ($s['activity_id'] ?? 0) === $activityId
                && (int) ($s['status'] ?? 0) === 1
                && (int) ($s['user_id'] ?? 0) > 0;
        }));

        usort($rows, static function (array $a, array $b): int {
            return array((string) ($a['created_at'] ?? ''), (int) ($a['signup_id'] ?? 0))
                <=> array((string) ($b['created_at'] ?? ''), (int) ($b['signup_id'] ?? 0));
        });

        $merged = array();
        foreach ($rows as $signup) {
            $userId = (int) ($signup['user_id'] ?? 0);
            $user   = $this->users[$userId] ?? array();

            $merged[] = array(
                'user_id'             => $userId,
                'signup_name'         => $signup['name'] ?? null,
                'signup_company'      => $signup['company'] ?? null,
                'signup_title'        => $signup['title'] ?? null,
                'signup_email'        => $signup['email'] ?? null,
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

    /**
     * 测试辅助：注入一行分舞台（name 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedStage(array $row): void
    {
        $this->stages[] = $row;
    }

    /**
     * 测试辅助：注入一行议程分类（name 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedAgendaCategory(array $row): void
    {
        $this->agendaCategories[] = $row;
    }

    /**
     * 测试辅助：注入一行嘉宾（name/company/title/bio 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedSpeaker(array $row): void
    {
        $this->speakers[] = $row;
    }

    /**
     * 测试辅助：注入一行议程（title/description 已解码、speaker_ids 为数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedAgenda(array $row): void
    {
        $this->agendas[] = $row;
    }

    /**
     * 测试辅助：注入一行用户账号（报名观众 JOIN 账号资料用；identity_tags 为数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedUser(array $row): void
    {
        $userId = (int) ($row['user_id'] ?? 0);
        if ($userId > 0) {
            $this->users[$userId] = $row;
        }
    }

    /** 测试辅助：读取某活动累计 PV（incrementViewCount 自增结果）。 */
    public function viewCountOf(int $activityId): int
    {
        return $this->viewCounts[$activityId] ?? 0;
    }

    /**
     * 测试辅助：注入一行活动（title/intro/location 为已解码数组）。
     *
     * @param array<string, mixed> $row
     */
    public function seedActivity(array $row): void
    {
        $this->activities[] = $row;
    }

    public function upsertSignup(int $activityId, int $userId, array $form): void
    {
        if ($activityId <= 0 || $userId <= 0) {
            return;
        }

        foreach ($this->signups as $i => $signup) {
            if ((int) ($signup['activity_id'] ?? 0) === $activityId
                && (int) ($signup['user_id'] ?? 0) === $userId
            ) {
                // 已有报名：重新激活并按提供项覆盖（与生产 upsert 同语义）。
                $this->signups[$i] = array_merge($signup, $form, array('status' => 1));

                return;
            }
        }

        $this->signups[] = array_merge($form, array(
            'activity_id' => $activityId,
            'user_id'     => $userId,
            'status'      => 1,
        ));
    }

    /**
     * 测试辅助：注入一行报名记录。
     *
     * @param array<string, mixed> $row
     */
    public function seedSignup(array $row): void
    {
        $this->signups[] = $row;
    }

    /**
     * 测试辅助：读取 (activity_id, user_id) 的报名记录（不存在返回 null），供断言 upsert 落库 / 幂等。
     *
     * @return array<string, mixed>|null
     */
    public function findSignup(int $activityId, int $userId): ?array
    {
        foreach ($this->signups as $signup) {
            if ((int) ($signup['activity_id'] ?? 0) === $activityId
                && (int) ($signup['user_id'] ?? 0) === $userId
            ) {
                return $signup;
            }
        }

        return null;
    }

    /** 测试辅助：当前报名记录总数（断言 upsert 幂等不新增行）。 */
    public function signupCount(): int
    {
        return count($this->signups);
    }

    public function listAgendaRefsForUser(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        // 内存替身直接返回注入的展示行（生产跨表装配由 ActivityModel 真实库 smoke 验证），
        // 按活动日期、议程开始时间升序，与生产口径一致。
        $refs = $this->agendaRefsByUser[$userId] ?? array();
        usort($refs, static function (array $x, array $y): int {
            return array((string) ($x['activity_date'] ?? ''), (string) ($x['start_time'] ?? ''))
                <=> array((string) ($y['activity_date'] ?? ''), (string) ($y['start_time'] ?? ''));
        });

        return $refs;
    }

    /**
     * 测试辅助：注入某用户的一条参与议程展示行（与 listAgendaRefsForUser 行形态一致）。
     *
     * @param array<string, mixed> $row
     */
    public function seedAgendaRefForUser(int $userId, array $row): void
    {
        if ($userId > 0) {
            $this->agendaRefsByUser[$userId][] = $row;
        }
    }

    public function findOwnedActivity(int $activityId, int $userId): ?array
    {
        if ($activityId <= 0 || $userId <= 0) {
            return null;
        }
        if (!$this->isOwner($activityId, $userId)) {
            return null;
        }
        foreach ($this->activities as $activity) {
            if ((int) ($activity['activity_id'] ?? 0) === $activityId) {
                // 与生产口径一致：管理视图【不过滤 signup_enabled】（可见已关闭活动）。
                return $activity;
            }
        }

        return null;
    }

    public function firstOwnedActivityId(int $userId): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        // 负责的活动行（按 activity_date、start_time、activity_id 升序，与生产口径一致）。
        $owned = array();
        foreach ($this->activities as $activity) {
            $aid = (int) ($activity['activity_id'] ?? 0);
            if ($aid > 0 && $this->isOwner($aid, $userId)) {
                $owned[] = $activity;
            }
        }
        if ($owned === array()) {
            return null;
        }

        usort($owned, static function (array $a, array $b): int {
            return array(
                (string) ($a['activity_date'] ?? ''),
                (string) ($a['start_time'] ?? ''),
                (int) ($a['activity_id'] ?? 0),
            ) <=> array(
                (string) ($b['activity_date'] ?? ''),
                (string) ($b['start_time'] ?? ''),
                (int) ($b['activity_id'] ?? 0),
            );
        });

        return (int) ($owned[0]['activity_id'] ?? 0) ?: null;
    }

    public function speakerCount(int $activityId): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        return count(array_filter(
            $this->speakers,
            static fn (array $s): bool => (int) ($s['activity_id'] ?? 0) === $activityId,
        ));
    }

    public function agendaCount(int $activityId): int
    {
        if ($activityId <= 0) {
            return 0;
        }

        return count(array_filter(
            $this->agendas,
            static fn (array $a): bool => (int) ($a['activity_id'] ?? 0) === $activityId,
        ));
    }

    /** 测试辅助：注入一条活动负责人关联（hc_activity_owner 对位）。 */
    public function seedActivityOwner(int $activityId, int $userId): void
    {
        if ($activityId > 0 && $userId > 0) {
            $this->owners[] = array('activity_id' => $activityId, 'user_id' => $userId);
        }
    }

    // ───────────────────────── 活动 / 嘉宾 / 议程管理写（US-074） ─────────────────────────

    /** @var array<int, array<string, mixed>> 负责人候选用户行（listOwnerCandidates 来源） */
    private array $ownerCandidates = array();

    public function listOwnerCandidates(): array
    {
        // 优先返回显式注入的候选；缺省回退已 seed 的用户账号（报名观众 JOIN 用的同一批）。
        if ($this->ownerCandidates !== array()) {
            return $this->ownerCandidates;
        }

        $rows = array();
        foreach ($this->users as $user) {
            $rows[] = array(
                'user_id'      => (int) ($user['user_id'] ?? 0),
                'real_name'    => $user['real_name'] ?? null,
                'organization' => $user['organization'] ?? null,
                'position'     => $user['position'] ?? null,
            );
        }

        return $rows;
    }

    /** 测试辅助：注入一行负责人候选（{user_id, real_name, organization, position}）。 */
    public function seedOwnerCandidate(array $row): void
    {
        $this->ownerCandidates[] = $row;
    }

    public function listActivityOwnerIds(int $activityId): array
    {
        if ($activityId <= 0) {
            return array();
        }

        $ids = array();
        foreach ($this->owners as $owner) {
            if ((int) $owner['activity_id'] === $activityId) {
                $uid = (int) $owner['user_id'];
                if ($uid > 0) {
                    $ids[$uid] = $uid;
                }
            }
        }

        return array_values($ids);
    }

    public function createActivity(array $attributes): int
    {
        $newId = $this->nextId($this->activities, 'activity_id');
        $this->activities[] = array_merge(
            array('signup_enabled' => 1, 'view_count' => 0),
            $attributes,
            array('activity_id' => $newId),
        );

        return $newId;
    }

    public function updateActivity(int $activityId, array $attributes): void
    {
        if ($activityId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->activities as $i => $activity) {
            if ((int) ($activity['activity_id'] ?? 0) === $activityId) {
                $this->activities[$i] = array_merge($activity, $attributes, array('activity_id' => $activityId));

                return;
            }
        }
    }

    public function setActivityOwners(int $activityId, array $userIds): void
    {
        if ($activityId <= 0) {
            return;
        }

        $this->owners = array_values(array_filter(
            $this->owners,
            static fn (array $o): bool => (int) $o['activity_id'] !== $activityId,
        ));

        foreach ($this->intIds($userIds) as $userId) {
            $this->owners[] = array('activity_id' => $activityId, 'user_id' => $userId);
        }
    }

    public function setSignupEnabled(int $activityId, bool $enabled): void
    {
        if ($activityId <= 0) {
            return;
        }
        foreach ($this->activities as $i => $activity) {
            if ((int) ($activity['activity_id'] ?? 0) === $activityId) {
                $this->activities[$i]['signup_enabled'] = $enabled ? 1 : 0;

                return;
            }
        }
    }

    public function findSpeaker(int $speakerId): ?array
    {
        if ($speakerId <= 0) {
            return null;
        }
        foreach ($this->speakers as $speaker) {
            if ((int) ($speaker['speaker_id'] ?? 0) === $speakerId) {
                return $speaker;
            }
        }

        return null;
    }

    public function createSpeaker(int $activityId, array $attributes): int
    {
        if ($activityId <= 0) {
            return 0;
        }
        $newId = $this->nextId($this->speakers, 'speaker_id');
        $this->speakers[] = array_merge(
            $attributes,
            array('speaker_id' => $newId, 'activity_id' => $activityId),
        );

        return $newId;
    }

    public function updateSpeaker(int $speakerId, array $attributes): void
    {
        if ($speakerId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->speakers as $i => $speaker) {
            if ((int) ($speaker['speaker_id'] ?? 0) === $speakerId) {
                $this->speakers[$i] = array_merge($speaker, $attributes, array('speaker_id' => $speakerId));

                return;
            }
        }
    }

    public function deleteSpeaker(int $speakerId): void
    {
        if ($speakerId <= 0) {
            return;
        }
        $this->speakers = array_values(array_filter(
            $this->speakers,
            static fn (array $s): bool => (int) ($s['speaker_id'] ?? 0) !== $speakerId,
        ));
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
            foreach ($this->speakers as $i => $speaker) {
                if ((int) ($speaker['speaker_id'] ?? 0) === $id
                    && (int) ($speaker['activity_id'] ?? 0) === $activityId
                ) {
                    $this->speakers[$i]['sort_weight'] = $weight;
                }
            }
            $weight++;
        }
    }

    public function findAgenda(int $agendaId): ?array
    {
        if ($agendaId <= 0) {
            return null;
        }
        foreach ($this->agendas as $agenda) {
            if ((int) ($agenda['agenda_id'] ?? 0) === $agendaId) {
                return $agenda;
            }
        }

        return null;
    }

    public function createAgenda(int $activityId, array $attributes): int
    {
        if ($activityId <= 0) {
            return 0;
        }
        $newId = $this->nextId($this->agendas, 'agenda_id');
        $this->agendas[] = array_merge(
            $attributes,
            array('agenda_id' => $newId, 'activity_id' => $activityId),
        );

        return $newId;
    }

    public function updateAgenda(int $agendaId, array $attributes): void
    {
        if ($agendaId <= 0 || $attributes === array()) {
            return;
        }
        foreach ($this->agendas as $i => $agenda) {
            if ((int) ($agenda['agenda_id'] ?? 0) === $agendaId) {
                $this->agendas[$i] = array_merge($agenda, $attributes, array('agenda_id' => $agendaId));

                return;
            }
        }
    }

    public function deleteAgenda(int $agendaId): void
    {
        if ($agendaId <= 0) {
            return;
        }
        $this->agendas = array_values(array_filter(
            $this->agendas,
            static fn (array $a): bool => (int) ($a['agenda_id'] ?? 0) !== $agendaId,
        ));
    }

    /**
     * 下一个自增 id：现有行中该列最大值 + 1（无行从 1 起），模拟 DB AUTO_INCREMENT。
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function nextId(array $rows, string $idKey): int
    {
        $max = 0;
        foreach ($rows as $row) {
            $value = (int) ($row[$idKey] ?? 0);
            if ($value > $max) {
                $max = $value;
            }
        }

        return $max + 1;
    }

    /** 当前用户是否为该活动负责人。 */
    private function isOwner(int $activityId, int $userId): bool
    {
        foreach ($this->owners as $owner) {
            if ($owner['activity_id'] === $activityId && $owner['user_id'] === $userId) {
                return true;
            }
        }

        return false;
    }

    /**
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
}
