<?php

declare(strict_types=1);

namespace App\Domain\Notice;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 通知创建 / 发送服务（US-101 · 纯类）
 *
 * 通知域【写】的业务收口（与存储 / 第三方解耦，便于内存替身 + 记录式推送替身单测）：
 *  - {@see create()}：admin 通知推送（US-097）入口 —— 指定 类型/标题/内容/跳转/目标页/发送对象/
 *    发送时间/通道，向每个目标用户写一条站内通知（hc_notice）并按通道做站外推送（AC#1）；
 *  - {@see emit()}：业务事件入口 —— 报名结果 / 直播开始 / 门票 / 邀请成功 / 交流意向被转达 /
 *    名片交换结果 / 系统公告 经 {@see NotificationEvents} 归一为草稿后写通知并推送（AC#2）。各业务写路径
 *    在其处理路径调用 emit() 即可挂接通知，无需内联（与既有约定一致）。
 *
 * 主链路与旁路（AC#3）：站内通知写库为【主链路】（先写）；App Push / 微信订阅消息 / 短信为【旁路】，
 * 经 {@see NotificationPushSender} 走 feature flag + Mock 兜底，未配置即降级（视作已投递）、绝不抛异常、
 * 不阻塞站内通知。写入后即可被通知列表 / 详情（US-055）与前端通知页（US-057）消费（AC#4），无需新增读接口。
 */
final class NotificationService
{
    public function __construct(
        private readonly NoticeRepository $notices,
        private readonly NotificationPushSender $pusher,
    ) {
    }

    /**
     * 创建并发送通知（admin 通知推送 US-097 调用）。
     *
     * 入参（camelCase，系统边界传入）：
     *  - type*         ：通知类型（{@see NotificationType} 八类之一）；
     *  - title*        ：标题 {zh,en}（至少一语种非空）；
     *  - content*      ：内容 {zh,en}（至少一语种非空）；
     *  - targetUserIds*：发送对象用户 id 列表（去重正整数，至少一个）；
     *  - link          ：跳转链接（缺省时取 targetPage 作为目标页跳转）；
     *  - targetPage    ：目标页（link 为空时回退作为跳转目标）；
     *  - tone/icon     ：标签语义色 / 图标（缺省 tone 按类型补默认）；
     *  - actionLabel/sender/tip：可选 {zh,en} 文案；related：{target,object,status} 各 {zh,en}；
     *  - channels      ：投递通道（insite 恒含；可加 push/wechat_subscribe/sms）；
     *  - sendAt        ：发送时间（本期即时发送，原样回显；定时调度为 US-097 / 调度器范畴，不在本后端 story）。
     *
     * @param array<string, mixed> $input
     * @return array{created: int, noticeIds: int[], channels: string[], sent: bool, sendAt: string,
     *     delivery: array<int, array<int, array{channel: string, ok: bool, degraded: bool, message: string}>>}
     * @throws BizException 类型非法 / 标题或内容为空 / 缺少发送对象（400）
     */
    public function create(array $input): array
    {
        $type = trim((string) ($input['type'] ?? ''));
        if (!NotificationType::isValid($type)) {
            throw new BizException('未知的通知类型', Code::BAD_REQUEST);
        }

        $title = Lang::normalize($input['title'] ?? null);
        if ($title['zh'] === '' && $title['en'] === '') {
            throw new BizException('通知标题不能为空', Code::BAD_REQUEST);
        }

        $content = Lang::normalize($input['content'] ?? null);
        if ($content['zh'] === '' && $content['en'] === '') {
            throw new BizException('通知内容不能为空', Code::BAD_REQUEST);
        }

        $targets = $this->normalizeUserIds($input['targetUserIds'] ?? array());
        if ($targets === array()) {
            throw new BizException('缺少发送对象', Code::BAD_REQUEST);
        }

        $draft = array(
            'type'    => $type,
            'title'   => $title,
            'content' => $content,
            'tone'    => $this->resolveTone((string) ($input['tone'] ?? ''), $type),
        );

        // 跳转：link 优先，回退 targetPage（目标页）。
        $link = trim((string) ($input['link'] ?? ''));
        if ($link === '') {
            $link = trim((string) ($input['targetPage'] ?? ''));
        }
        if ($link !== '') {
            $draft['link'] = $link;
        }

        $icon = trim((string) ($input['icon'] ?? ''));
        if ($icon !== '') {
            $draft['icon'] = $icon;
        }

        $this->copyLangField($input, $draft, 'actionLabel');
        $this->copyLangField($input, $draft, 'sender');
        $this->copyLangField($input, $draft, 'tip');

        $related = $this->normalizeRelated($input['related'] ?? null);
        if ($related !== array()) {
            $draft['related'] = $related;
        }

        $channels = $this->normalizeChannels($input['channels'] ?? null);

        $noticeIds = array();
        $delivery = array();
        foreach ($targets as $userId) {
            $result = $this->dispatchToUser($userId, $draft, $channels);
            if ($result['noticeId'] > 0) {
                $noticeIds[] = $result['noticeId'];
            }
            if ($result['delivery'] !== array()) {
                $delivery[$userId] = $result['delivery'];
            }
        }

        return array(
            'created'  => count($noticeIds),
            'noticeIds' => $noticeIds,
            'channels' => $channels,
            'sent'     => $noticeIds !== array(),
            'sendAt'   => trim((string) ($input['sendAt'] ?? '')),
            'delivery' => $delivery,
        );
    }

    /**
     * 业务事件自动生成站内通知（各业务写路径在处理路径调用）。
     *
     * @param string $event   业务事件标识（{@see NotificationEvents} 常量）
     * @param int    $userId  接收用户 id（<=0 视作无有效接收人，跳过不写）
     * @param array<string, mixed> $context 动态上下文（必含 content；可覆盖 title/link/tone/channels 等）
     * @return array{noticeId: int, type?: string, sent: bool, skipped?: bool, channels?: string[],
     *     delivery?: array<int, array{channel: string, ok: bool, degraded: bool, message: string}>}
     * @throws BizException 未知事件 / 内容为空（400）
     */
    public function emit(string $event, int $userId, array $context = array()): array
    {
        // 业务事件先解析草稿（事件非法 / 内容为空即抛，便于调用方在开发期发现）。
        $draft = NotificationEvents::build($event, $context);

        if ($userId <= 0) {
            return array('noticeId' => 0, 'sent' => false, 'skipped' => true);
        }

        $channels = $this->normalizeChannels($draft['channels'] ?? null);
        $result = $this->dispatchToUser($userId, $draft, $channels);

        return array(
            'noticeId' => $result['noticeId'],
            'type'     => $draft['type'],
            'sent'     => $result['noticeId'] > 0,
            'channels' => $channels,
            'delivery' => $result['delivery'],
        );
    }

    /**
     * 向单个用户落地一份草稿：先写站内通知（主链路），再按外部通道做旁路推送（不阻塞）。
     *
     * @param array<string, mixed> $draft
     * @param string[] $channels
     * @return array{noticeId: int, delivery: array<int, array{channel: string, ok: bool, degraded: bool, message: string}>}
     */
    private function dispatchToUser(int $userId, array $draft, array $channels): array
    {
        $noticeId = $this->notices->create($this->toAttributes($userId, $draft));

        $delivery = array();
        $external = array_values(array_intersect($channels, NotificationPushSender::EXTERNAL));
        if ($external !== array()) {
            // 推送实现保证绝不抛异常（旁路通知）；即使全部降级，站内通知已写入不受影响。
            $delivery = $this->pusher->deliver($userId, $external, $this->pushPayload($draft));
        }

        return array('noticeId' => $noticeId, 'delivery' => $delivery);
    }

    /**
     * 草稿（camelCase） → hc_notice 行属性（snake_case 列名，与 {@see NoticeRepository} 读契约同形态）。
     *
     * @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    private function toAttributes(int $userId, array $draft): array
    {
        $attributes = array(
            'user_id' => $userId,
            'type'    => (string) $draft['type'],
            'title'   => Lang::normalize($draft['title'] ?? null),
            'content' => Lang::normalize($draft['content'] ?? null),
            'is_read' => 0,
        );

        if (isset($draft['link']) && (string) $draft['link'] !== '') {
            $attributes['link'] = (string) $draft['link'];
        }
        if (isset($draft['tone']) && (string) $draft['tone'] !== '') {
            $attributes['tone'] = (string) $draft['tone'];
        }
        if (isset($draft['icon']) && (string) $draft['icon'] !== '') {
            $attributes['icon'] = (string) $draft['icon'];
        }
        if (isset($draft['actionLabel'])) {
            $attributes['action_label'] = Lang::normalize($draft['actionLabel']);
        }
        if (isset($draft['sender'])) {
            $attributes['sender'] = Lang::normalize($draft['sender']);
        }
        if (isset($draft['tip'])) {
            $attributes['tip'] = Lang::normalize($draft['tip']);
        }
        if (isset($draft['related']) && is_array($draft['related']) && $draft['related'] !== array()) {
            $attributes['related'] = $draft['related'];
        }

        return $attributes;
    }

    /**
     * 推送载荷（供外部通道适配器消费；title/content 保留 {zh,en}）。
     *
     * @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    private function pushPayload(array $draft): array
    {
        return array(
            'type'    => (string) ($draft['type'] ?? NotificationType::SYSTEM),
            'title'   => Lang::normalize($draft['title'] ?? null),
            'content' => Lang::normalize($draft['content'] ?? null),
            'link'    => (string) ($draft['link'] ?? ''),
        );
    }

    /** tone 解析：显式优先，否则按类型补默认。 */
    private function resolveTone(string $tone, string $type): string
    {
        $tone = trim($tone);

        return $tone !== '' ? $tone : NotificationType::defaultTone($type);
    }

    /**
     * 把一个可翻译入参写入草稿：仅当 {zh,en} 至少一项非空才写入（否则省略）。
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $draft
     */
    private function copyLangField(array $input, array &$draft, string $key): void
    {
        $lang = Lang::normalize($input[$key] ?? null);
        if ($lang['zh'] !== '' || $lang['en'] !== '') {
            $draft[$key] = $lang;
        }
    }

    /**
     * 归一发送对象用户 id：数组 / JSON 串 → 去重正整数列表。
     *
     * @param mixed $value
     * @return int[]
     */
    private function normalizeUserIds($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }

        $out = array();
        foreach ($value as $item) {
            $id = (int) $item;
            if ($id > 0 && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * 归一投递通道：insite 恒含，追加合法外部通道（push/wechat_subscribe/sms），去重保序。
     *
     * @param mixed $value
     * @return string[]
     */
    private function normalizeChannels($value): array
    {
        $out = array(NotificationPushSender::CHANNEL_INSITE);
        if (!is_array($value)) {
            return $out;
        }

        foreach ($value as $channel) {
            $channel = trim((string) $channel);
            if (in_array($channel, NotificationPushSender::EXTERNAL, true) && !in_array($channel, $out, true)) {
                $out[] = $channel;
            }
        }

        return $out;
    }

    /**
     * 归一详情「关联信息」：target/object/status 各 {zh,en}，仅保留非空子键。
     *
     * @param mixed $value
     * @return array<string, array{zh: string, en: string}>
     */
    private function normalizeRelated($value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }

        $out = array();
        foreach (array('target', 'object', 'status') as $key) {
            if (!array_key_exists($key, $value)) {
                continue;
            }
            $lang = Lang::normalize($value[$key]);
            if ($lang['zh'] !== '' || $lang['en'] !== '') {
                $out[$key] = $lang;
            }
        }

        return $out;
    }
}
