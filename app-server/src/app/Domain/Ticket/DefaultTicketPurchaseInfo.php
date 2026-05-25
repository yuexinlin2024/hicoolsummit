<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 购票页基础信息（兜底 · US-038）
 *
 * 购票页（US-037）头部活动信息（标题/地点/日期）、购票须知、交通指引为运营文案，
 * 当前无独立存储表（非建表 story）→ 以基础配置兜底（同 {@see \App\Domain\Cms\DefaultHomeConfig} 范式），
 * 待后续 CMS 配置接入后在此替换数据来源。票种列表（ticketTypes）由 {@see TicketCatalogService}
 * 从 hc_ticket_type 读取后拼入，是本 story 的核心动态部分。
 *
 * 形态严格对齐前端 `app/types/ticket.ts` 的 `TicketPurchaseInfo`：
 *  - 可翻译文本统一 {zh,en}（前端 pickText 客户端取值，故后端【不降维】保留 {zh,en} 对象）；
 *  - transport 每项为 {label:{zh,en}, text:{zh,en}}。
 *
 * 纯静态、无副作用。
 */
final class DefaultTicketPurchaseInfo
{
    /**
     * 购票页完整信息：基础活动信息 / 须知 / 交通 + 传入的票种列表。
     *
     * @param array<int, array<string, mixed>> $ticketTypes 已 present 的票种列表（{@see TicketTypePresenter}）
     * @return array<string, mixed> 前端 TicketPurchaseInfo 契约
     */
    public static function withTicketTypes(array $ticketTypes): array
    {
        return array(
            'eventTitle'    => self::eventTitle(),
            'eventLocation' => self::eventLocation(),
            'eventDate'     => self::eventDate(),
            'ticketTypes'   => $ticketTypes,
            'notice'        => self::notice(),
            'transport'     => self::transport(),
        );
    }

    /**
     * 峰会标题（LangText·单一事实来源，购票页与门票面共用）。
     *
     * @return array{zh: string, en: string}
     */
    public static function eventTitle(): array
    {
        return self::lt('HICOOL 2026 全球创业者峰会', 'HICOOL 2026 Global Entrepreneurs Summit');
    }

    /**
     * 峰会地点（LangText）。门票实例无独立地点列 → 我的门票（US-039/041）票面地点回退此事件级地点。
     *
     * @return array{zh: string, en: string}
     */
    public static function eventLocation(): array
    {
        return self::lt('北京 · 首都国际会展中心', 'Beijing · Capital Intl Convention Center');
    }

    /**
     * 峰会日期（LangText）。我的门票（US-039）在门票实例缺 start_at 有效期时回退此事件级日期。
     *
     * @return array{zh: string, en: string}
     */
    public static function eventDate(): array
    {
        return self::lt('2026年8月27-29日', 'Aug 27-29, 2026');
    }

    /**
     * 购票须知条目（LangText[]）。
     *
     * @return array<int, array{zh: string, en: string}>
     */
    public static function notice(): array
    {
        return array(
            self::lt('每张门票仅限一人使用，不可转让', 'Each ticket is valid for one person and non-transferable'),
            self::lt('VIP票购买后如需退票，请在峰会开始7天前申请', 'VIP refunds must be requested at least 7 days before the summit'),
            self::lt('入场需出示电子票二维码，请提前准备', 'Show your e-ticket QR code at entry; please prepare in advance'),
            self::lt('峰会日程及权益内容以最终公告为准', 'Schedule and benefits are subject to the final announcement'),
        );
    }

    /**
     * 交通指引条目（TransportItem[]：{label,text} 均 {zh,en}）。
     *
     * @return array<int, array{label: array{zh: string, en: string}, text: array{zh: string, en: string}}>
     */
    public static function transport(): array
    {
        return array(
            array(
                'label' => self::lt('自驾', 'By car'),
                'text'  => self::lt(
                    '导航至「国家会议中心P2停车场」，从北四环中路辅路进入，沿大屯路东行至天辰东路右转即到，停车费 10元/小时',
                    'Navigate to "CNCC P2 Parking" via the N. 4th Ring Rd side road, head east on Datun Rd then turn right at Tianchen E. Rd. Parking ¥10/hour',
                ),
            ),
            array(
                'label' => self::lt('公共交通', 'Public transit'),
                'text'  => self::lt(
                    '地铁8号线/15号线奥林匹克公园站E出口，步行约8分钟；公交82路、538路至国家会议中心站下车',
                    'Subway Line 8/15 to Olympic Park, Exit E (~8 min walk); Bus 82 / 538 to the CNCC stop',
                ),
            ),
        );
    }

    /**
     * 构造 {zh,en} 可翻译文本。
     *
     * @return array{zh: string, en: string}
     */
    private static function lt(string $zh, string $en): array
    {
        return array('zh' => $zh, 'en' => $en);
    }
}
