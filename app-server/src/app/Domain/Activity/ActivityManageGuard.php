<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\Code;
use App\Common\Exception\BizException;

/**
 * 活动管理归属鉴权（US-074 · 活动 / 嘉宾 / 议程写复用）
 *
 * 与 US-073 读视图同口径：活动管理权限 = 该活动【负责人归属】（hc_activity_owner），不走角色（{@see \App\Common\Auth\PermissionGuard}）。
 * 但【写操作不可静默成功】——非负责人 / 活动不存在一律抛 {@see BizException}（FORBIDDEN），区别于读视图返回 null 门控态。
 *
 * 纯静态、无状态：归属事实由仓储 {@see ActivityRepository::findOwnedActivity} 查得（不泄露「活动存在但非本人负责」与
 * 「活动不存在」之别，统一 403 防探测），返回受管活动行供调用方复用（免二次查询）。
 */
final class ActivityManageGuard
{
    /**
     * 校验当前用户负责该活动，返回受管活动行；否则抛 403。
     *
     * @param int $activityId 活动 id
     * @param int $userId     当前用户 id（受限接口已确保 > 0）
     * @return array<string, mixed> 受管活动行（title/intro/location 已解码为数组）
     * @throws BizException 未登录（401）/ 非负责人 / 活动不存在（403）
     */
    public static function requireOwnedActivity(ActivityRepository $repository, int $activityId, int $userId): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $row = $activityId > 0 ? $repository->findOwnedActivity($activityId, $userId) : null;
        if ($row === null) {
            throw new BizException('无权限访问，仅活动负责人可操作', Code::FORBIDDEN);
        }

        return $row;
    }
}
