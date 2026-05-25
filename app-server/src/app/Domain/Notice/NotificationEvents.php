<?php

declare(strict_types=1);

namespace App\Domain\Notice;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 业务事件 → 站内通知草稿映射（US-101 AC#2 · 纯类）
 *
 * 把「报名结果 / 直播开始 / 门票 / 邀请成功 / 交流意向被转达 / 名片交换结果 / 系统公告」等业务事件，
 * 归一为一份通知草稿（type/title/content/tone + 可选 link/icon/related/sender/actionLabel/channels），
 * 交由 {@see NotificationService::emit} 写入 hc_notice 并按通道推送。
 *
 * 这是 US-101 提供的「业务事件自动生成通知」机制：各写路径（报名 / 直播 / 名片交换处理 US-094 /
 * 交流意向处理 US-109 等）在其处理路径调用 {@see NotificationService::emit}，无需内联拼通知，
 * 也无需各自重复类型/文案口径（与 progress 既有约定「结果走通知归通知域 US-101，不内联」一致）。
 *
 * 文案约定：
 *  - 事件自带默认【标题】与默认【标签色】（按 {@see NotificationType}）；
 *  - 【内容】为事件动态信息，由调用方经 context['content'] 注入（{zh,en} / 标量 / JSON 串均可），必填；
 *  - 调用方可经 context 覆盖 title/link/icon/tone/related/sender/actionLabel/channels。
 */
final class NotificationEvents
{
    /** 报名结果（已报名 / 候补 / 取消等）。 */
    public const SIGNUP_RESULT = 'signup_result';

    /** 直播开始提醒。 */
    public const LIVE_START = 'live_start';

    /** 门票通知（出票 / 升级 / 变更）。 */
    public const TICKET = 'ticket';

    /** 邀请成功（被邀请人完成注册 / 绑定，US-045）。 */
    public const INVITE_SUCCESS = 'invite_success';

    /** 交流意向被转达（US-109 处理触发）。 */
    public const INTENTION_DELIVERED = 'intention_delivered';

    /** 名片交换结果（同意 / 拒绝，US-050 / US-094）。 */
    public const CARD_EXCHANGE_RESULT = 'card_exchange_result';

    /** 系统公告。 */
    public const SYSTEM_ANNOUNCEMENT = 'system_announcement';

    /**
     * 事件定义：type（通知类型）+ 默认标题 {zh,en}。tone 默认按 {@see NotificationType::defaultTone}。
     *
     * @var array<string, array{type: string, title: array{zh: string, en: string}}>
     */
    private const DEFINITIONS = array(
        self::SIGNUP_RESULT => array(
            'type'  => NotificationType::SIGNUP,
            'title' => array('zh' => '报名结果通知', 'en' => 'Registration result'),
        ),
        self::LIVE_START => array(
            'type'  => NotificationType::LIVE,
            'title' => array('zh' => '直播开始提醒', 'en' => 'Live has started'),
        ),
        self::TICKET => array(
            'type'  => NotificationType::TICKET,
            'title' => array('zh' => '门票通知', 'en' => 'Ticket notice'),
        ),
        self::INVITE_SUCCESS => array(
            'type'  => NotificationType::INVITE,
            'title' => array('zh' => '邀请成功通知', 'en' => 'Invitation succeeded'),
        ),
        self::INTENTION_DELIVERED => array(
            'type'  => NotificationType::CONNECT,
            'title' => array('zh' => '交流意向已转达', 'en' => 'Your intention has been delivered'),
        ),
        self::CARD_EXCHANGE_RESULT => array(
            'type'  => NotificationType::CARD_REQUEST,
            'title' => array('zh' => '名片交换结果', 'en' => 'Card exchange result'),
        ),
        self::SYSTEM_ANNOUNCEMENT => array(
            'type'  => NotificationType::SYSTEM,
            'title' => array('zh' => '系统公告', 'en' => 'System announcement'),
        ),
    );

    /** 是否为已登记的业务事件。 */
    public static function isKnown(string $event): bool
    {
        return array_key_exists(trim($event), self::DEFINITIONS);
    }

    /**
     * 构造通知草稿。
     *
     * @param string $event   事件标识（见本类常量）
     * @param array<string, mixed> $context 动态上下文：必含 content（{zh,en}/标量/JSON 串），
     *        可选 title/link/icon/tone/related/sender/actionLabel/channels 覆盖默认
     * @return array<string, mixed> 草稿：{type, title:{zh,en}, content:{zh,en}, tone, [link], [icon],
     *         [related], [sender], [actionLabel], [channels]}
     * @throws BizException 未知事件 / 内容为空（400）
     */
    public static function build(string $event, array $context): array
    {
        $event = trim($event);
        if (!array_key_exists($event, self::DEFINITIONS)) {
            throw new BizException('未知的业务通知事件', Code::BAD_REQUEST);
        }

        $definition = self::DEFINITIONS[$event];
        $type = $definition['type'];

        $content = Lang::normalize($context['content'] ?? null);
        if ($content['zh'] === '' && $content['en'] === '') {
            throw new BizException('通知内容不能为空', Code::BAD_REQUEST);
        }

        // 标题：context 覆盖优先，否则事件默认。
        $title = Lang::normalize($context['title'] ?? null);
        if ($title['zh'] === '' && $title['en'] === '') {
            $title = $definition['title'];
        }

        // 标签色：context 覆盖优先，否则按类型默认。
        $tone = trim((string) ($context['tone'] ?? ''));
        if ($tone === '') {
            $tone = NotificationType::defaultTone($type);
        }

        $draft = array(
            'type'    => $type,
            'title'   => $title,
            'content' => $content,
            'tone'    => $tone,
        );

        $link = trim((string) ($context['link'] ?? ''));
        if ($link !== '') {
            $draft['link'] = $link;
        }

        $icon = trim((string) ($context['icon'] ?? ''));
        if ($icon !== '') {
            $draft['icon'] = $icon;
        }

        foreach (array('related', 'sender', 'actionLabel') as $optional) {
            if (isset($context[$optional]) && $context[$optional] !== array() && $context[$optional] !== '') {
                $draft[$optional] = $context[$optional];
            }
        }

        if (isset($context['channels']) && is_array($context['channels'])) {
            $draft['channels'] = $context['channels'];
        }

        return $draft;
    }

    private function __construct()
    {
        // 纯静态映射器，禁止实例化
    }
}
