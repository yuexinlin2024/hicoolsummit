<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 活动详情读取服务（US-031）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）。组装前端 `ActivityDetail` 契约：
 *  - 活动基础信息（活动卡片同字段）+ 介绍富文本 + 议程分类库 + 议程 + 嘉宾 + 报名观众 + 直播房间号；
 *  - register_count（有效报名数）与 user_signup_status（当前用户报名态）派生方式与日程列表
 *    {@see ScheduleService} 完全一致（三层状态独立不混用）；
 *  - 报名观众仅返回【已填写姓名】的报名用户（AC#3；展示层 {@see ActivityPresenter::audience} 返回 null 即过滤）。
 *
 * 副作用（AC#2）：进入详情即累计浏览量 PV（incrementViewCount，原子自增），前台不展示（FR-12）。
 * 仅累计【可见且存在】的活动——活动不存在 / 已关闭（signup_enabled=0）一律 404，不累计 PV。
 */
final class ActivityDetailService
{
    public function __construct(
        private readonly ActivityRepository $repository,
    ) {
    }

    /**
     * 活动详情（前端 ActivityDetail）。
     *
     * @param string $activityId 活动 id（前端传入的字符串 id）
     * @param int    $userId     当前用户 id（游客传 0；用于派生 user_signup_status）
     * @return array<string, mixed> 前端 ActivityDetail 契约
     * @throws BizException 活动不存在 / 已关闭（404）
     */
    public function detail(string $activityId, int $userId): array
    {
        $id = $this->normalizeActivityId($activityId);
        if ($id === null) {
            throw new BizException('活动不存在', Code::NOT_FOUND);
        }

        $row = $this->repository->findVisibleActivity($id);
        if ($row === null) {
            throw new BizException('活动不存在', Code::NOT_FOUND);
        }

        // 进入详情累计浏览量 PV（前台不展示）。仅对可见活动累计。
        $this->repository->incrementViewCount($id);

        // register_count / user_signup_status：与日程列表同口径派生（三层状态独立）。
        $counts        = $this->repository->signupCounts(array($id));
        $registerCount = (int) ($counts[$id] ?? 0);
        $signed        = $this->repository->signedActivityIds($userId, array($id)) !== array();
        $userStatus    = $this->deriveUserSignupStatus(
            $signed,
            (string) ($row['live_status'] ?? 'not_started'),
        );

        $categories = array();
        foreach ($this->repository->listAgendaCategories() as $categoryRow) {
            $categories[] = ActivityPresenter::agendaCategory($categoryRow);
        }

        $agenda = array();
        foreach ($this->repository->listAgendas($id) as $agendaRow) {
            $agenda[] = ActivityPresenter::agenda($agendaRow);
        }

        $speakers = array();
        foreach ($this->repository->listSpeakers($id) as $speakerRow) {
            $speakers[] = ActivityPresenter::speaker($speakerRow);
        }

        // 报名观众：仅已填写姓名者（presenter 返回 null 即跳过）。
        $audiences = array();
        foreach ($this->repository->listSignupAudiences($id) as $audienceRow) {
            $audience = ActivityPresenter::audience($audienceRow);
            if ($audience !== null) {
                $audiences[] = $audience;
            }
        }

        return ActivityPresenter::detail(
            $row,
            $registerCount,
            $userStatus,
            $categories,
            $agenda,
            $speakers,
            $audiences,
        );
    }

    /**
     * 派生当前用户报名状态（与 {@see ScheduleService::deriveUserSignupStatus} 同规则）。
     *
     * @param bool   $signed     当前用户是否已对该活动有效报名
     * @param string $liveStatus 活动直播状态（not_started/living/ended）
     * @return string not_signed | signed | ended
     */
    private function deriveUserSignupStatus(bool $signed, string $liveStatus): string
    {
        if (!$signed) {
            return 'not_signed';
        }

        return $liveStatus === 'ended' ? 'ended' : 'signed';
    }

    /**
     * 活动 id 归一：非正整数 / 非数字 → null（视作不存在 → 404）。
     */
    private function normalizeActivityId(string $activityId): ?int
    {
        $trimmed = trim($activityId);
        if ($trimmed === '' || !ctype_digit($trimmed)) {
            return null;
        }
        $value = (int) $trimmed;

        return $value > 0 ? $value : null;
    }
}
