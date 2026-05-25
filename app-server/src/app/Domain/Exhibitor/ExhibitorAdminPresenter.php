<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\I18n\Lang;

/**
 * 展商域【后台运营】序列化（DB 行 → 后台编辑契约）
 *
 * 纯静态。与 C 端展示序列化 {@see ExhibitorPresenter}「未配则省略键、由前端回退」相反，
 * 后台编辑契约【始终输出键】（缺失给空串 / 空 {zh,en} / 空数组），便于 admin 表单双向绑定
 * （沿用 US-106 {@see \App\Domain\Ticket\TicketAdminPresenter} 的 admin 超集口径）。
 *
 * 多语言字段【不降维】保留 {zh,en}（name/intro/venueName/contactName/setupGuideDoc 及活动 title/summary/location、
 * 二维码 label、权益文案），与 C 端展示同例外。
 */
final class ExhibitorAdminPresenter
{
    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 展商主体行 → 后台编辑契约（始终输出全部键）。
     *
     * @param array<string, mixed> $row hc_exhibitor 行（JSON 列已解码为数组）
     * @return array<string, mixed>
     */
    public static function exhibitor(array $row): array
    {
        $boundUserId = (int) ($row['bound_user_id'] ?? 0);

        return array(
            'id'                => (string) ($row['exhibitor_id'] ?? ''),
            'sourceExhibitorId' => trim((string) ($row['source_exhibitor_id'] ?? '')),
            'name'              => Lang::normalize($row['name'] ?? null),
            'logo'              => trim((string) ($row['logo'] ?? '')),
            'intro'             => Lang::normalize($row['intro'] ?? null),
            'category'          => trim((string) ($row['category'] ?? '')),
            'venueName'         => Lang::normalize($row['venue_name'] ?? null),
            'boothNo'           => trim((string) ($row['booth_no'] ?? '')),
            'auditStatus'       => self::auditStatus($row['audit_status'] ?? null),
            'publishStatus'     => (int) ($row['publish_status'] ?? 0) === 1,
            'featured'          => (int) ($row['featured'] ?? 0) === 1,
            'sortOrder'         => (int) ($row['sort_order'] ?? 0),
            'boundUserId'       => $boundUserId > 0 ? (string) $boundUserId : '',
            'video'             => trim((string) ($row['video_url'] ?? '')),
            'videoCover'        => trim((string) ($row['video_cover'] ?? '')),
            'website'           => trim((string) ($row['website'] ?? '')),
            'email'             => trim((string) ($row['public_email'] ?? '')),
            'contactName'       => Lang::normalize($row['contact_name'] ?? null),
            'contactPhone'      => trim((string) ($row['contact_phone'] ?? '')),
            'qrs'               => self::qrs($row['qr_code'] ?? null),
            'benefits'          => self::benefits($row['benefit_list'] ?? null),
            'setupGuideDoc'     => Lang::normalize($row['setup_guide_doc'] ?? null),
            'createdAt'         => trim((string) ($row['created_at'] ?? '')),
            'updatedAt'         => trim((string) ($row['updated_at'] ?? '')),
        );
    }

    /**
     * 成为展商申请行 → 后台审核契约（始终输出全部键）。
     *
     * @param array<string, mixed> $row hc_exhibitor_application 行
     * @return array<string, mixed>
     */
    public static function application(array $row): array
    {
        $applicantUserId = (int) ($row['applicant_user_id'] ?? 0);
        $boundExhibitor  = (int) ($row['bound_exhibitor_id'] ?? 0);

        return array(
            'id'                 => (string) ($row['application_id'] ?? ''),
            'applicationType'    => trim((string) ($row['application_type'] ?? 'become_exhibitor')),
            'applicantUserId'    => $applicantUserId > 0 ? (string) $applicantUserId : '',
            'contactName'        => trim((string) ($row['contact_name'] ?? '')),
            'mobile'             => trim((string) ($row['mobile'] ?? '')),
            'email'              => trim((string) ($row['email'] ?? '')),
            'company'            => trim((string) ($row['company'] ?? '')),
            'position'           => trim((string) ($row['position'] ?? '')),
            'intendedArea'       => trim((string) ($row['intended_area'] ?? '')),
            'businessDirection'  => trim((string) ($row['business_direction'] ?? '')),
            'message'            => trim((string) ($row['message'] ?? '')),
            'auditStatus'        => self::applicationStatus($row['audit_status'] ?? null),
            'rejectReason'       => trim((string) ($row['reject_reason'] ?? '')),
            'boundExhibitorId'   => $boundExhibitor > 0 ? (string) $boundExhibitor : '',
            'createdAt'          => trim((string) ($row['created_at'] ?? '')),
            'updatedAt'          => trim((string) ($row['updated_at'] ?? '')),
        );
    }

    /**
     * 展商活动行 → 后台审核契约（始终输出全部键；status 由 audit_status + enabled 派生）。
     *
     * @param array<string, mixed> $row hc_exhibitor_activity 行（JSON 列已解码）
     * @return array<string, mixed>
     */
    public static function activity(array $row): array
    {
        $publisher = (int) ($row['publisher_user_id'] ?? 0);

        return array(
            'id'              => (string) ($row['exhibitor_activity_id'] ?? ''),
            'exhibitorId'     => (string) ($row['exhibitor_id'] ?? ''),
            'title'           => Lang::normalize($row['title'] ?? null),
            'summary'         => Lang::normalize($row['summary'] ?? null),
            'cover'           => trim((string) ($row['cover_image'] ?? '')),
            'images'          => self::stringList($row['gallery_images'] ?? null),
            'location'        => Lang::normalize($row['location'] ?? null),
            'startTime'       => self::formatDateTime($row['start_at'] ?? ''),
            'endTime'         => self::formatDateTime($row['end_at'] ?? ''),
            'auditStatus'     => self::auditStatus($row['audit_status'] ?? null),
            'enabled'         => (int) ($row['enabled'] ?? 0) === 1,
            'status'          => self::activityStatus($row),
            'sortOrder'       => (int) ($row['sort_order'] ?? 0),
            'publisherUserId' => $publisher > 0 ? (string) $publisher : '',
            'createdAt'       => trim((string) ($row['created_at'] ?? '')),
            'updatedAt'       => trim((string) ($row['updated_at'] ?? '')),
        );
    }

    /**
     * 同步日志行 → 后台契约（始终输出全部键）。
     *
     * @param array<string, mixed> $row hc_exhibitor_sync_log 行
     * @return array<string, mixed>
     */
    public static function syncLog(array $row): array
    {
        return array(
            'id'           => (string) ($row['sync_log_id'] ?? ''),
            'cursorFrom'   => trim((string) ($row['cursor_from'] ?? '')),
            'nextCursor'   => trim((string) ($row['next_cursor'] ?? '')),
            'status'       => trim((string) ($row['status'] ?? '')),
            'totalCount'   => (int) ($row['total_count'] ?? 0),
            'createdCount' => (int) ($row['created_count'] ?? 0),
            'updatedCount' => (int) ($row['updated_count'] ?? 0),
            'skippedCount' => (int) ($row['skipped_count'] ?? 0),
            'failedCount'  => (int) ($row['failed_count'] ?? 0),
            'message'      => trim((string) ($row['message'] ?? '')),
            'createdAt'    => trim((string) ($row['created_at'] ?? '')),
        );
    }

    /**
     * 联系信息二维码配置 → 后台契约 list（每项 label{zh,en} + image，始终含 image 键）。
     *
     * @param mixed $qrCode 已解码数组（list of {label, image?}）
     * @return array<int, array<string, mixed>>
     */
    private static function qrs(mixed $qrCode): array
    {
        if (!is_array($qrCode)) {
            return array();
        }

        $qrs = array();
        foreach ($qrCode as $item) {
            if (!is_array($item)) {
                continue;
            }
            $qrs[] = array(
                'label' => Lang::normalize($item['label'] ?? null),
                'image' => trim((string) ($item['image'] ?? '')),
            );
        }

        return $qrs;
    }

    /**
     * 权益文案列表 → 后台契约（逐项归一为 {zh,en}；剔除非数组项）。
     *
     * @param mixed $benefitList 已解码数组（list of {zh,en} 或标量）
     * @return array<int, array{zh: string, en: string}>
     */
    private static function benefits(mixed $benefitList): array
    {
        if (!is_array($benefitList)) {
            return array();
        }

        $benefits = array();
        foreach ($benefitList as $item) {
            $benefits[] = Lang::normalize($item);
        }

        return $benefits;
    }

    /**
     * 现场图片 / URL 数组归一：剔除非字符串 / 空串项。
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return array();
        }

        $list = array();
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $url = trim((string) $item);
            if ($url !== '') {
                $list[] = $url;
            }
        }

        return $list;
    }

    /**
     * 展商 / 活动审核状态归一：合法 pending/approved/rejected 原样，未知 / 缺省回退 pending。
     *
     * @param mixed $status
     */
    private static function auditStatus(mixed $status): string
    {
        $value = trim((string) ($status ?? ''));

        return in_array($value, array('pending', 'approved', 'rejected'), true) ? $value : 'pending';
    }

    /**
     * 申请审核状态归一：pending/following/approved/rejected/closed 原样，未知回退 pending。
     *
     * @param mixed $status
     */
    private static function applicationStatus(mixed $status): string
    {
        $value = trim((string) ($status ?? ''));

        return in_array($value, array('pending', 'following', 'approved', 'rejected', 'closed'), true)
            ? $value
            : 'pending';
    }

    /**
     * 展商活动前台状态派生：pending / rejected / open（approved+enabled）/ closed（approved+!enabled）。
     *
     * @param array<string, mixed> $row
     */
    private static function activityStatus(array $row): string
    {
        $audit = trim((string) ($row['audit_status'] ?? ''));
        if ($audit === 'rejected') {
            return 'rejected';
        }
        if ($audit !== 'approved') {
            return 'pending';
        }

        return (int) ($row['enabled'] ?? 0) === 1 ? 'open' : 'closed';
    }

    /**
     * DATETIME → 'YYYY-MM-DD HH:mm'（裁去秒；空值返回空串）。
     *
     * @param mixed $value
     */
    private static function formatDateTime(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return '';
        }
        $text = str_replace('T', ' ', $text);

        return strlen($text) >= 16 ? substr($text, 0, 16) : $text;
    }
}
