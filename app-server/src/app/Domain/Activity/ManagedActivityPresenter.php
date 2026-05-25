<?php

declare(strict_types=1);

namespace App\Domain\Activity;

use App\Common\I18n\Lang;

/**
 * 活动管理首页序列化（DB 行 → 前端 ManagedActivity 契约 · US-073）
 *
 * 纯静态，前端 `types/activity.ts` 的 `ManagedActivity` 契约对位（camelCase）。
 *
 * ⚠️【多语言不降维】title/location 在前端契约里是 `LangText`（{zh,en}），由前端 pickText 客户端取值，
 *    故本 presenter 保留 {zh,en} 对象（与 {@see ActivityPresenter} 同口径）。
 *
 * 数据概览（AC#2）：viewCount（hc_activity.view_count 透传，前台不展示 / 仅管理可见）、signupCount（有效报名数，
 *    由 {@see ManagedActivityService} 经 signupCounts 派生传入，点击进报名观众视图 AC#3）、speakerCount、agendaCount
 *    （由 service 经计数派生传入）；【无签到数】（AC#2，管理概览不含签到统计）。
 *
 * signupEnabled = 活动是否开启开关（透传 hc_activity.signup_enabled，关闭后观众无法查看 / 报名）。
 *
 * status（运营状态徽标 ongoing/upcoming/ended）由活动排期（日期 + 起止时间）与当前时刻派生：
 *    now < 开始 → upcoming；now > 结束 → ended；其间 → ongoing；未排期（无日期）→ upcoming。
 *    与直播状态 live_status【独立】（live_status 仅描述直播流，活动状态描述排期态）。
 *
 * checkinReady（运营工具「签到码」入口副标）：当前 schema 无「签到码已生成」持久化字段，签到二维码由 US-081
 *    按需即时签发 → 对任意存在的受管活动入口恒可用，故 checkinReady=true（与前端 mock 一致）；未来若引入
 *    签到码生命周期存储再据实派生。
 */
final class ManagedActivityPresenter
{
    /**
     * 受管活动行 → 前端 ManagedActivity 契约。
     *
     * @param array<string, mixed> $row          hc_activity 行（title/location 已解码为数组）
     * @param int                  $signupCount  有效报名数（signupCounts 聚合）
     * @param int                  $speakerCount 嘉宾数
     * @param int                  $agendaCount  议程数
     * @param int                  $now          当前时刻 Unix 时间戳（派生 status）
     * @return array<string, mixed> 前端 ManagedActivity 契约
     */
    public static function present(
        array $row,
        int $signupCount,
        int $speakerCount,
        int $agendaCount,
        int $now,
    ): array {
        return array(
            'id'            => (string) ($row['activity_id'] ?? ''),
            'title'         => Lang::normalize($row['title'] ?? null),
            'status'        => self::deriveStatus($row, $now),
            'date'          => (string) ($row['activity_date'] ?? ''),
            'startTime'     => (string) ($row['start_time'] ?? ''),
            'endTime'       => (string) ($row['end_time'] ?? ''),
            'location'      => Lang::normalize($row['location'] ?? null),
            'viewCount'     => (int) ($row['view_count'] ?? 0),
            'signupCount'   => $signupCount,
            'speakerCount'  => $speakerCount,
            'agendaCount'   => $agendaCount,
            'signupEnabled' => (bool) (int) ($row['signup_enabled'] ?? 0),
            'checkinReady'  => true,
        );
    }

    /**
     * 运营状态派生：由活动日期 + 起止时间与当前时刻比较。
     *
     * @param array<string, mixed> $row hc_activity 行
     * @param int                  $now 当前 Unix 时间戳
     * @return string ongoing | upcoming | ended
     */
    private static function deriveStatus(array $row, int $now): string
    {
        $date = trim((string) ($row['activity_date'] ?? ''));
        if ($date === '') {
            return 'upcoming'; // 未排期视作即将开始
        }

        $start = self::timestamp($date, (string) ($row['start_time'] ?? ''), '00:00');
        $end   = self::timestamp($date, (string) ($row['end_time'] ?? ''), '23:59');
        if ($end < $start) {
            $end = $start; // 结束早于开始（异常 / 缺失）→ 收敛到开始时刻
        }

        if ($now < $start) {
            return 'upcoming';
        }
        if ($now > $end) {
            return 'ended';
        }

        return 'ongoing';
    }

    /**
     * 把「日期 + HH:mm」组装为 Unix 时间戳；时间为空回退给定兜底时间，解析失败回退 0。
     */
    private static function timestamp(string $date, string $time, string $fallbackTime): int
    {
        $t = trim($time);
        if ($t === '') {
            $t = $fallbackTime;
        }
        $ts = strtotime($date . ' ' . $t);

        return $ts === false ? 0 : $ts;
    }
}
