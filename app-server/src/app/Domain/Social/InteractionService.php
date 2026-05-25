<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Code;
use App\Common\Exception\BizException;
use Closure;

/**
 * 互动埋点服务（名片曝光 / 发邮件点击 / 收藏事件记录 · 商务连接域 US-102）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - 记录互动事件（名片曝光 / 发邮件点击 / 收藏 / 取消收藏），写入 hc_interaction_event 作为
 *    商务连接 KPI（{@see BusinessConnectionKpiService}）的事件流水来源；
 *  - 曝光防刷量：card_exposure 按「会话 / 时间窗」去重 —— 登录用户按 actor_user_id、游客按
 *    session_id，在时间窗内同一目标只计一次（AC#4）；其余事件（发邮件点击 / 收藏）为用户主动
 *    动作，不去重逐次记录；
 *  - 幂等：去重命中时不重复写入、返回 recorded=false（调用方据此知晓被去重）。
 *
 * 「不阻塞主链路、异常仅记日志」由传输层（{@see \App\Api\Social\Interaction}）以 try/catch 兜底，
 * 本纯类专注校验与去重逻辑（非法入参抛 BizException 供单测断言）。注入时钟（Closure）保测试确定性，
 * 沿用 {@see \App\Domain\Auth\VerificationCodeService} 口径。
 */
final class InteractionService
{
    /** 名片曝光（进 contact-card / audience-card 计一次，按会话/时间窗去重）。 */
    public const EVENT_CARD_EXPOSURE = 'card_exposure';

    /** 发邮件点击。 */
    public const EVENT_EMAIL_CLICK = 'email_click';

    /** 收藏。 */
    public const EVENT_FAVORITE = 'favorite';

    /** 取消收藏。 */
    public const EVENT_UNFAVORITE = 'unfavorite';

    /** 合法事件类型白名单。 */
    private const EVENT_TYPES = array(
        self::EVENT_CARD_EXPOSURE,
        self::EVENT_EMAIL_CLICK,
        self::EVENT_FAVORITE,
        self::EVENT_UNFAVORITE,
    );

    /** 合法目标对象类型白名单。 */
    private const TARGET_TYPES = array('user', 'exhibitor', 'activity');

    /** 需要按会话 / 时间窗去重的事件（仅曝光防刷量）。 */
    private const DEDUP_EVENTS = array(self::EVENT_CARD_EXPOSURE);

    /** 曝光去重时间窗（秒）：同一会话 / 用户对同一目标在窗内只计一次。 */
    private int $dedupWindowSeconds;

    /** @var Closure(): int 当前时间戳来源（默认 time()，注入便于测试）。 */
    private Closure $clock;

    public function __construct(
        private readonly InteractionEventRepository $events,
        int $dedupWindowSeconds = 1800,
        ?Closure $clock = null,
    ) {
        $this->dedupWindowSeconds = $dedupWindowSeconds > 0 ? $dedupWindowSeconds : 1800;
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * 记录一条互动埋点事件。
     *
     * @param string $eventType   事件类型（见 EVENT_* 常量）
     * @param string $targetType  目标对象类型（user / exhibitor / activity）
     * @param int    $targetId    目标对象 id
     * @param int    $actorUserId 触发用户 id（0=游客，按 sessionId 去重）
     * @param string $sessionId   会话标识（游客曝光去重用，可空）
     * @return array{recorded: bool} recorded=true 已记录 / false 被去重跳过
     * @throws BizException 非法事件类型 / 目标类型 / 目标缺失（400）
     */
    public function track(
        string $eventType,
        string $targetType,
        int $targetId,
        int $actorUserId,
        string $sessionId = '',
    ): array {
        $eventType = trim($eventType);
        $targetType = trim($targetType) !== '' ? trim($targetType) : 'user';
        $sessionId = trim($sessionId);

        if (!in_array($eventType, self::EVENT_TYPES, true)) {
            throw new BizException('未知的互动事件类型', Code::BAD_REQUEST);
        }
        if (!in_array($targetType, self::TARGET_TYPES, true)) {
            throw new BizException('未知的互动目标类型', Code::BAD_REQUEST);
        }
        if ($targetId <= 0) {
            throw new BizException('缺少互动目标', Code::BAD_REQUEST);
        }

        $actorUserId = max(0, $actorUserId);

        if ($this->shouldDedup($eventType) && $this->isDuplicate($eventType, $targetType, $targetId, $actorUserId, $sessionId)) {
            return array('recorded' => false);
        }

        $this->events->insertEvent(array(
            'actor_user_id' => $actorUserId,
            'session_id'    => $sessionId,
            'event_type'    => $eventType,
            'target_type'   => $targetType,
            'target_id'     => $targetId,
        ));

        return array('recorded' => true);
    }

    private function shouldDedup(string $eventType): bool
    {
        return in_array($eventType, self::DEDUP_EVENTS, true);
    }

    /**
     * 去重判断：仅当有可识别的去重键（登录用户或带会话的游客）时才查重，
     * 匿名且无 session 的曝光无可靠去重键 → 直接写入（不全局误去重）。
     */
    private function isDuplicate(string $eventType, string $targetType, int $targetId, int $actorUserId, string $sessionId): bool
    {
        if ($actorUserId <= 0 && $sessionId === '') {
            return false;
        }

        $since = date('Y-m-d H:i:s', ($this->clock)() - $this->dedupWindowSeconds);

        return $this->events->existsRecent($eventType, $targetType, $targetId, $actorUserId, $sessionId, $since);
    }
}
