<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use Closure;

/**
 * 活动管理首页读取服务（US-073）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）。组装前端 `ManagedActivity` 契约：
 *  - 负责人过滤（AC#1）：仅【被配置为活动负责人】的用户可访问；未指定 id 时默认取本人负责的【首个】活动；
 *    指定 id 时仅当本人负责该活动才返回（不可越权访问他人活动）。非负责人 / 无负责活动 → 返回 null
 *    （门控态：前端据 null 渲染「仅活动负责人可访问」）。
 *  - 数据概览（AC#2）：浏览量（view_count 透传）/ 报名数（signupCounts 聚合）/ 嘉宾数 / 议程数；【无签到数】。
 *  - 报名数项（AC#3）：signupCount，前端点击进入当前活动报名观众视图（仅前端跳转，本服务只产出计数）。
 *
 * status 运营状态由排期与当前时刻派生（注入时钟 Closure 默认 time()，保测试确定性，同 VerificationCodeService）。
 */
final class ManagedActivityService
{
    private readonly Closure $clock;

    /**
     * @param callable|null $clock 返回当前 Unix 时间戳的时钟（默认 time()，仅测试注入固定时刻）
     */
    public function __construct(
        private readonly ActivityRepository $repository,
        ?callable $clock = null,
    ) {
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn (): int => time();
    }

    /**
     * 当前用户的受管活动（前端 ManagedActivity）；非负责人 / 无负责活动返回 null（门控态）。
     *
     * @param string $activityId 活动 id（前端传入字符串；空 / 非法 → 取默认首个负责活动）
     * @param int    $userId     当前用户 id（受限接口已确保 > 0；防御性 <=0 直接 null）
     * @return array<string, mixed>|null 前端 ManagedActivity 契约，或 null
     */
    public function managedActivity(string $activityId, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $id = $this->normalizeActivityId($activityId);
        if ($id === null) {
            // 未指定 / 非法 id → 默认取本人负责的首个活动。
            $id = $this->repository->firstOwnedActivityId($userId);
            if ($id === null) {
                return null; // 不负责任何活动 → 门控态
            }
        }

        // 负责人归属校验（指定 id 但非本人负责 → null，不可越权）。
        $row = $this->repository->findOwnedActivity($id, $userId);
        if ($row === null) {
            return null;
        }

        $counts       = $this->repository->signupCounts(array($id));
        $signupCount  = (int) ($counts[$id] ?? 0);
        $speakerCount = $this->repository->speakerCount($id);
        $agendaCount  = $this->repository->agendaCount($id);

        return ManagedActivityPresenter::present(
            $row,
            $signupCount,
            $speakerCount,
            $agendaCount,
            (int) ($this->clock)(),
        );
    }

    /**
     * 活动 id 归一：非正整数 / 非数字 → null（→ 取默认首个负责活动）。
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
