<?php

declare(strict_types=1);

namespace App\Domain\Exhibitor;

use App\Common\I18n\Lang;

/**
 * 展商域序列化（DB 行 → 前端契约）
 *
 * 纯静态，前端 `types/exhibitor.ts` 的 `Exhibitor` / `ExhibitorDetail` / `Product` 契约对位（camelCase）。
 *
 * ⚠️【多语言不降维】展商可翻译字段（name/intro/venueName/contactName/setupGuideDoc 及展品 name/description、
 *    二维码 label）在前端契约里是 `LangText`（{zh,en}），由前端 pickText 客户端取值——故本 presenter
 *    【保留 {zh,en} 对象】，不过 Lang::serializeRow 降维（与活动/票务/CMS 同例外，判断锚点 = 前端 types
 *    字段是 string 降维 / LangText 保留）。
 *
 * 可选字段（intro/boothNo/venueName/video/videoCover/website/email/contactName/contactPhone/qrs/
 * setupGuideDoc 等）值为空时【不输出该键】（对齐契约可选语义与「有值才展示、无值隐藏」AC）。
 *
 * setupGuideDoc 仅在【已绑定本展商主体 + 具备展商权限的本人】查看且文档已配置时输出（US-117 §5.3.3/§6.3，
 * 门控由 {@see ExhibitorService} 判定后以 $canSeeSetupGuide 传入）；venueName/boothNo 为公司头部公开字段
 * （US-061 原型「公司头部含展馆位置/展位」，全员可见，非门控字段）。
 */
final class ExhibitorPresenter
{
    /** 合法展商分类（前端 ExhibitorCategory）；未知/缺省回退首项。 */
    private const CATEGORIES = array('startup', 'investor', 'leading', 'government', 'university');

    /** 合法审核状态（前端 ExhibitorAuditStatus）；前台可见恒 approved。 */
    private const AUDIT_STATUSES = array('pending', 'approved', 'rejected');

    private function __construct()
    {
        // 纯静态序列化器，禁止实例化
    }

    /**
     * 展商行 → 前端 Exhibitor 契约（列表项 / 详情公司头部公共字段）。
     *
     * @param array<string, mixed> $row hc_exhibitor 行（JSON 列已解码为数组）
     * @return array<string, mixed> 前端 Exhibitor 契约
     */
    public static function summary(array $row): array
    {
        $exhibitor = array(
            'id'            => (string) ($row['exhibitor_id'] ?? ''),
            'name'          => Lang::normalize($row['name'] ?? null),
            'logo'          => trim((string) ($row['logo'] ?? '')),
            'category'      => self::category($row['category'] ?? null),
            'auditStatus'   => self::auditStatus($row['audit_status'] ?? null),
            'publishStatus' => (bool) (int) ($row['publish_status'] ?? 0),
            'sortOrder'     => (int) ($row['sort_order'] ?? 0),
        );

        self::putLang($exhibitor, 'intro', $row['intro'] ?? null);

        $boothNo = trim((string) ($row['booth_no'] ?? ''));
        if ($boothNo !== '') {
            $exhibitor['boothNo'] = $boothNo;
        }
        self::putLang($exhibitor, 'venueName', $row['venue_name'] ?? null);

        return $exhibitor;
    }

    /**
     * 展商行 → 前端 ExhibitorDetail 契约（公司头部 + 视频/官网/联系方式 + 展品 + 收藏态 + 布展须知门控）。
     *
     * @param array<string, mixed>            $row              hc_exhibitor 行（JSON 列已解码）
     * @param array<int, array<string,mixed>> $productRows      hc_product 行（已按排序）
     * @param bool                            $canSeeSetupGuide 当前查看者是否可见布展须知（绑定本主体 + 展商权限）
     * @param bool|null                       $isFollowed       当前用户是否已收藏（游客为 null → 不输出该键）
     * @return array<string, mixed> 前端 ExhibitorDetail 契约
     */
    public static function detail(
        array $row,
        array $productRows,
        bool $canSeeSetupGuide,
        ?bool $isFollowed,
        array $activityRows = array(),
    ): array {
        $detail = self::summary($row);

        $video = trim((string) ($row['video_url'] ?? ''));
        if ($video !== '') {
            $detail['video'] = $video;
        }
        $videoCover = trim((string) ($row['video_cover'] ?? ''));
        if ($videoCover !== '') {
            $detail['videoCover'] = $videoCover;
        }
        $website = trim((string) ($row['website'] ?? ''));
        if ($website !== '') {
            $detail['website'] = $website;
        }
        $email = trim((string) ($row['public_email'] ?? ''));
        if ($email !== '') {
            $detail['email'] = $email;
        }

        self::putLang($detail, 'contactName', $row['contact_name'] ?? null);
        $contactPhone = trim((string) ($row['contact_phone'] ?? ''));
        if ($contactPhone !== '') {
            $detail['contactPhone'] = $contactPhone;
        }

        $qrs = self::qrs($row['qr_code'] ?? null);
        if ($qrs !== array()) {
            $detail['qrs'] = $qrs;
        }

        $products = self::products($productRows);
        if ($products !== array()) {
            $detail['products'] = $products;
        }

        // 现场活动（仅审核通过 + 已开启的前台可见活动）；无活动则不输出该键（前端隐藏 Tab）。
        $activities = self::activities($activityRows, Lang::normalize($row['name'] ?? null));
        if ($activities !== array()) {
            $detail['activities'] = $activities;
        }

        // 布展须知下载链接：仅绑定本主体 + 展商权限本人可见，且文档已配置才输出（US-117）。
        if ($canSeeSetupGuide) {
            $guide = Lang::normalize($row['setup_guide_doc'] ?? null);
            if ($guide['zh'] !== '' || $guide['en'] !== '') {
                $detail['setupGuideDoc'] = $guide;
            }
        }

        // 收藏态：游客（null）不输出该键，登录用户输出真实布尔。
        if ($isFollowed !== null) {
            $detail['isFollowed'] = $isFollowed;
        }

        return $detail;
    }

    /**
     * 展品行列表 → 前端 Product[]。
     *
     * @param array<int, array<string,mixed>> $rows
     * @return array<int, array<string,mixed>>
     */
    public static function products(array $rows): array
    {
        $products = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $product = array(
                'id'   => (string) ($row['product_id'] ?? ''),
                'name' => Lang::normalize($row['name'] ?? null),
            );
            $image = trim((string) ($row['image'] ?? ''));
            if ($image !== '') {
                $product['image'] = $image;
            }
            self::putLang($product, 'description', $row['description'] ?? null);

            $products[] = $product;
        }

        return $products;
    }

    /**
     * 展商活动行列表 → 前端 ExhibitorActivity[]（exhibitorName 由调用方传入展商名称）。
     *
     * @param array<int, array<string,mixed>>      $rows          hc_exhibitor_activity 行（已排序、JSON 已解码）
     * @param array{zh: string, en: string}        $exhibitorName 所属展商名称（{zh,en}）
     * @return array<int, array<string,mixed>>
     */
    public static function activities(array $rows, array $exhibitorName): array
    {
        $activities = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $activities[] = self::activity($row, $exhibitorName);
        }

        return $activities;
    }

    /**
     * 单条展商活动行 → 前端 ExhibitorActivity。
     *
     * status 由 audit_status + enabled 在展示层派生（pending / rejected / approved+enabled=open / approved+!enabled=closed）。
     * title/exhibitorName/location 为必填 LangText（保留 {zh,en}）；summary/images 为可选，空则省略键。
     *
     * @param array<string,mixed>           $row           hc_exhibitor_activity 行
     * @param array{zh: string, en: string} $exhibitorName 所属展商名称（{zh,en}）
     * @return array<string,mixed>
     */
    public static function activity(array $row, array $exhibitorName): array
    {
        $activity = array(
            'id'            => (string) ($row['exhibitor_activity_id'] ?? ''),
            'exhibitorId'   => (string) ($row['exhibitor_id'] ?? ''),
            'title'         => Lang::normalize($row['title'] ?? null),
            'cover'         => trim((string) ($row['cover_image'] ?? '')),
            'exhibitorName' => Lang::normalize($exhibitorName),
            'startTime'     => self::formatDateTime($row['start_at'] ?? ''),
            'endTime'       => self::formatDateTime($row['end_at'] ?? ''),
            'location'      => Lang::normalize($row['location'] ?? null),
            'status'        => self::activityStatus($row),
        );

        self::putLang($activity, 'summary', $row['summary'] ?? null);

        $images = self::images($row['gallery_images'] ?? null);
        if ($images !== array()) {
            $activity['images'] = $images;
        }

        return $activity;
    }

    /**
     * 展商活动前台状态派生：pending / rejected / open（approved+enabled）/ closed（approved+!enabled）。
     *
     * @param array<string,mixed> $row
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
     * DATETIME → 前端 'YYYY-MM-DD HH:mm'（裁去秒；空值返回空串）。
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

    /**
     * 现场图片数组归一：剔除非字符串 / 空串项。
     *
     * @param mixed $value
     * @return array<int, string>
     */
    private static function images(mixed $value): array
    {
        if (!is_array($value)) {
            return array();
        }

        $images = array();
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $url = trim((string) $item);
            if ($url !== '') {
                $images[] = $url;
            }
        }

        return $images;
    }

    /**
     * 联系信息二维码配置 → 前端 ExhibitorQr[]（每项 label{zh,en} + 可选 image；label 全空的项丢弃）。
     *
     * @param mixed $qrCode hc_exhibitor.qr_code（已解码数组：list of {label, image?}，或空）
     * @return array<int, array<string,mixed>>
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
            $label = Lang::normalize($item['label'] ?? null);
            if ($label['zh'] === '' && $label['en'] === '') {
                continue;
            }
            $qr = array('label' => $label);
            $image = trim((string) ($item['image'] ?? ''));
            if ($image !== '') {
                $qr['image'] = $image;
            }
            $qrs[] = $qr;
        }

        return $qrs;
    }

    /**
     * 展商分类归一：合法编码原样，未知/缺省回退首项（前端 ExhibitorCategory 为必填枚举）。
     *
     * @param mixed $category
     */
    private static function category(mixed $category): string
    {
        $value = trim((string) ($category ?? ''));

        return in_array($value, self::CATEGORIES, true) ? $value : self::CATEGORIES[0];
    }

    /**
     * 审核状态归一：合法值原样，未知/缺省回退 approved（前台可见展商恒已审核通过）。
     *
     * @param mixed $status
     */
    private static function auditStatus(mixed $status): string
    {
        $value = trim((string) ($status ?? ''));

        return in_array($value, self::AUDIT_STATUSES, true) ? $value : 'approved';
    }

    /**
     * 把可翻译字段写入目标数组：归一为 {zh,en}，全空则不写入该键（可选 LangText 字段统一口径）。
     *
     * @param array<string, mixed> $target
     * @param mixed                $value
     */
    private static function putLang(array &$target, string $key, mixed $value): void
    {
        $lang = Lang::normalize($value);
        if ($lang['zh'] !== '' || $lang['en'] !== '') {
            $target[$key] = $lang;
        }
    }
}
