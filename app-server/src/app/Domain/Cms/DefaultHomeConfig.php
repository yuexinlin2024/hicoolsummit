<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * 首页基础配置（兜底）
 *
 * 当 hc_home_config 尚未配置（运营后台 US-085 未落数据 / 单元测试无库）时，
 * GET /home/config 以此基础配置兜底（AC#3「配置缺失按基础配置兜底」）。
 *
 * 形态严格对齐前端 `app/types/cms.ts` 的 `HomeConfig`：
 *  - 模块 camelCase 键：type / visible / sortOrder / data（+ 可选 overrides[stage]）；
 *  - 可翻译文本统一 {zh,en}（前端 pickText 客户端取值，故后端【不降维】，保留 {zh,en} 对象）；
 *  - 模块骨架顺序见 §4.3：hero → quickNav → highlights → impact → summitFormat
 *      → guests → media → sponsors → partners → assistantFab → ticketNotify；
 *  - bottomNav 固定 4 项（首页/日程/展商/我的，日程 Tab 支持 visible 开关）。
 *
 * 纯静态、无副作用；列表型模块基础态为空数组（由运营后台填充），仅 hero/quickNav/ticketNotify
 * 给出可直接渲染的基础文案。version 用 'default' 标记兜底来源（与 ETag/缓存失效配合）。
 */
final class DefaultHomeConfig
{
    /** 兜底配置版本号（区别于 DB 存储版本；作为 ETag 值参与缓存失效）。 */
    public const VERSION = 'default';

    /** 兜底默认运营阶段（招募期）。 */
    public const STAGE = 'recruitment';

    /**
     * 基础配置完整体（version/stage/modules/bottomNav；lang 由调用方按请求注入）。
     *
     * @return array{version: string, stage: string, modules: array<int, array<string, mixed>>, bottomNav: array<int, array<string, mixed>>}
     */
    public static function config(): array
    {
        return array(
            'version'   => self::VERSION,
            'stage'     => self::STAGE,
            'modules'   => self::modules(),
            'bottomNav' => self::bottomNav(),
        );
    }

    /**
     * 基础模块列表（§4.3 骨架顺序；列表型模块基础态为空数组）。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function modules(): array
    {
        return array(
            array(
                'type'      => 'hero',
                'visible'   => true,
                'sortOrder' => 1,
                'data'      => array(
                    'title'      => self::lt('HICOOL 2026 全球创业者峰会', 'HICOOL 2026 Global Entrepreneurship Summit'),
                    'subtitle'   => self::lt('GLOBAL ENTREPRENEUR SUMMIT', 'GLOBAL ENTREPRENEUR SUMMIT'),
                    'date'       => self::lt('2026年8月18日 - 19日', 'Aug 18-19, 2026'),
                    'location'   => self::lt('中国·北京 国家会议中心', 'CNCC, Beijing, China'),
                    'background' => 'linear-gradient(135deg,#4f46e5,#7c3aed)',
                ),
            ),
            array(
                'type'      => 'quickNav',
                'visible'   => true,
                'sortOrder' => 2,
                'data'      => array(
                    'items' => array(
                        self::navItem('qn-ticket', 'ticket', '我的门票', 'My Tickets', '/pages/ticket/my-ticket', 1),
                        self::navItem('qn-schedule', 'calendar', '日程', 'Schedule', '/pages/schedule/schedule', 2),
                        self::navItem('qn-exhibitor', 'shop', '展商', 'Exhibitors', '/pages/exhibitor/exhibitor-list', 3),
                        self::navItem('qn-cooperation', 'cooperation', '峰会合作', 'Cooperation', '/pages/cooperation/cooperation', 4),
                    ),
                ),
            ),
            array(
                'type'      => 'highlights',
                'visible'   => true,
                'sortOrder' => 3,
                'data'      => array('items' => array()),
            ),
            array(
                'type'      => 'impact',
                'visible'   => true,
                'sortOrder' => 4,
                'data'      => array('stats' => array(), 'tracks' => array()),
            ),
            array(
                'type'      => 'summitFormat',
                'visible'   => true,
                'sortOrder' => 5,
                'data'      => array('tabs' => array()),
            ),
            array(
                'type'      => 'guests',
                'visible'   => true,
                'sortOrder' => 6,
                'data'      => array('items' => array()),
            ),
            array(
                'type'      => 'media',
                'visible'   => true,
                'sortOrder' => 7,
                'data'      => array('cards' => array()),
            ),
            array(
                'type'      => 'sponsors',
                'visible'   => true,
                'sortOrder' => 8,
                'data'      => array('logos' => array()),
            ),
            array(
                'type'      => 'partners',
                'visible'   => true,
                'sortOrder' => 9,
                'data'      => array('groups' => array()),
            ),
            array(
                'type'      => 'assistantFab',
                'visible'   => true,
                'sortOrder' => 10,
                'data'      => array('icon' => 'robot', 'link' => '/pages/assistant/assistant'),
            ),
            array(
                'type'      => 'ticketNotify',
                'visible'   => true,
                'sortOrder' => 11,
                'data'      => array(
                    'title'      => self::lt('活动即将开始', 'The summit is coming'),
                    'text'       => self::lt('点击查看你的门票与日程安排', 'Tap to view your tickets and schedule'),
                    'icon'       => 'ticket',
                    'background' => 'linear-gradient(135deg,#1e3a5f,#1e40af)',
                ),
                // 阶段覆盖示例：宣传期不展示领票通知（§3.2.3）；招募/冲刺默认展示（US-116）。
                'overrides' => array(
                    'promotion' => array('visible' => false),
                ),
            ),
        );
    }

    /**
     * 底部导航（固定 4 项：首页/日程/展商/我的，无中间悬浮门票入口；日程 Tab 支持开关）。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function bottomNav(): array
    {
        return array(
            array('key' => 'home', 'label' => self::lt('首页', 'Home'), 'icon' => 'home', 'visible' => true),
            array('key' => 'schedule', 'label' => self::lt('日程', 'Schedule'), 'icon' => 'calendar', 'visible' => true),
            array('key' => 'exhibitor', 'label' => self::lt('展商', 'Exhibitors'), 'icon' => 'shop', 'visible' => true),
            array('key' => 'mine', 'label' => self::lt('我的', 'Mine'), 'icon' => 'user', 'visible' => true),
        );
    }

    /**
     * 构造一个快捷入口项。
     *
     * @return array<string, mixed>
     */
    private static function navItem(string $id, string $icon, string $zh, string $en, string $link, int $sortOrder): array
    {
        return array(
            'id'        => $id,
            'icon'      => $icon,
            'label'     => self::lt($zh, $en),
            'link'      => $link,
            'sortOrder' => $sortOrder,
            'visible'   => true,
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
