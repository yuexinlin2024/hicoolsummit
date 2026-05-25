<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\User\UserRepository;

/**
 * 名片交换服务（发起 / 撤回 / 同意 / 拒绝 + 联系方式授权生成 · 商务连接域 US-050）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - 发起：仅可向【已公开名片的嘉宾】发起（effective_role_code=guest + 名片 active + publish_status=1 +
 *    可见范围非 private/disabled）；不可向自己发起；同对至多一条 pending，已 pending/agreed 幂等返回当前态，
 *    撤回/拒绝后允许再次发起（§3.8）；
 *  - 撤回：申请人可撤回自己的 pending 申请（→withdrawn）；无待处理申请可撤回时报业务错误；
 *  - 同意/拒绝：仅【被申请的嘉宾本人】可处理（别人发我的申请仅嘉宾可见，§US-056），仅 pending 可处理；
 *    同意 → status=agreed 并生成 hc_contact_access 长期授权（speaker=嘉宾、viewer=申请人，
 *    申请人据此查看嘉宾完整联系方式，不做字段级部分公开）；拒绝 → status=rejected，不生成授权。
 *
 * 状态对齐前端 CardExchangeStatus（app/types/social.ts）：none/pending/agreed/rejected/withdrawn
 * （none 为无记录态，不入库）。读路径（嘉宾名片页交换态 / 同意后完整联系方式）见 {@see CardService}（US-048）；
 * 本服务只负责写（发起/撤回/同意/拒绝/授权生成）。
 *
 * 说明：「结果走通知」（同意/拒绝触发站内通知）归通知域 US-101（其 AC 明列 US-050 名片交换结果为通知事件源），
 * 本 story 不内联通知创建，待 US-101 落地后在处理路径挂接，不阻塞主链路。
 */
final class CardExchangeService
{
    /** 无记录态（不入库，仅作返回值）。 */
    public const STATUS_NONE = 'none';

    /** 待处理。 */
    public const STATUS_PENDING = 'pending';

    /** 已同意。 */
    public const STATUS_AGREED = 'agreed';

    /** 已拒绝。 */
    public const STATUS_REJECTED = 'rejected';

    /** 已撤回。 */
    public const STATUS_WITHDRAWN = 'withdrawn';

    /** 处理决定：同意。 */
    public const DECISION_AGREE = 'agree';

    /** 处理决定：拒绝。 */
    public const DECISION_REJECT = 'reject';

    public function __construct(
        private readonly UserRepository $users,
        private readonly AudienceCardRepository $cards,
    ) {
    }

    /**
     * 发起名片交换申请（仅向已公开名片嘉宾）。
     *
     * @param int         $applicantUserId 申请人（当前登录用户）id
     * @param int         $targetUserId    目标嘉宾用户 id
     * @param string|null $applyMessage    申请留言（可空）
     * @return array{status: string} 当前交换状态（pending / 已存在的 agreed）
     * @throws BizException 未登录（401）、目标缺失/向自己发起（400）、对方不存在（404）、非已公开嘉宾（422）
     */
    public function request(int $applicantUserId, int $targetUserId, ?string $applyMessage = null): array
    {
        if ($applicantUserId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }
        if ($targetUserId <= 0) {
            throw new BizException('请选择交换对象', Code::BAD_REQUEST);
        }
        if ($applicantUserId === $targetUserId) {
            throw new BizException('不能向自己发起名片交换', Code::BAD_REQUEST);
        }

        // 仅可向【已公开名片的嘉宾】发起（AC#1）。
        $this->assertPublishedGuest($targetUserId);

        // 已有 pending / agreed → 幂等返回当前态，不重复创建（同对至多一条 pending）。
        $latest = $this->cards->findLatestExchangeRequest($applicantUserId, $targetUserId);
        $current = $latest !== null ? (string) ($latest['status'] ?? '') : '';
        if ($current === self::STATUS_PENDING || $current === self::STATUS_AGREED) {
            return array('status' => $current);
        }

        // none / withdrawn / rejected → 允许（再次）发起。
        $row = $this->cards->createExchangeRequest(
            $applicantUserId,
            $targetUserId,
            $this->normalizeMessage($applyMessage),
        );

        return array('status' => $this->statusOf($row, self::STATUS_PENDING));
    }

    /**
     * 撤回我发起的待处理申请。
     *
     * @param int $applicantUserId 申请人（当前登录用户）id
     * @param int $targetUserId    目标嘉宾用户 id
     * @return array{status: string} 撤回后状态（withdrawn）
     * @throws BizException 未登录（401）、目标缺失（400）、无待处理申请可撤回（422）
     */
    public function withdraw(int $applicantUserId, int $targetUserId): array
    {
        if ($applicantUserId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }
        if ($targetUserId <= 0) {
            throw new BizException('请选择交换对象', Code::BAD_REQUEST);
        }

        $latest = $this->cards->findLatestExchangeRequest($applicantUserId, $targetUserId);
        if ($latest === null || (string) ($latest['status'] ?? '') !== self::STATUS_PENDING) {
            throw new BizException('没有待处理的名片交换申请可撤回', Code::BIZ_ERROR);
        }

        $row = $this->cards->updateExchangeStatus(
            (int) ($latest['request_id'] ?? 0),
            self::STATUS_WITHDRAWN,
            $applicantUserId,
        );

        return array('status' => $this->statusOf($row, self::STATUS_WITHDRAWN));
    }

    /**
     * 嘉宾处理一条名片交换申请（同意 / 拒绝）。
     *
     * @param int    $responderUserId 处理人（当前登录嘉宾）id
     * @param int    $requestId       名片交换申请 id
     * @param string $decision        agree | reject
     * @return array{status: string} 处理后状态（agreed / rejected）
     * @throws BizException 未登录（401）、参数非法（400）、申请不存在（404）、非本人申请（403）、已处理（422）
     */
    public function respond(int $responderUserId, int $requestId, string $decision): array
    {
        if ($responderUserId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }
        if ($requestId <= 0) {
            throw new BizException('请选择要处理的申请', Code::BAD_REQUEST);
        }
        $decision = strtolower(trim($decision));
        if ($decision !== self::DECISION_AGREE && $decision !== self::DECISION_REJECT) {
            throw new BizException('不支持的处理方式', Code::BAD_REQUEST);
        }

        $request = $this->cards->findExchangeRequest($requestId);
        if ($request === null) {
            throw new BizException('名片交换申请不存在', Code::NOT_FOUND);
        }
        // 别人发我的申请仅嘉宾本人可处理（AC#3）。
        if ((int) ($request['target_user_id'] ?? 0) !== $responderUserId) {
            throw new BizException('无权处理该名片交换申请', Code::FORBIDDEN);
        }
        if ((string) ($request['status'] ?? '') !== self::STATUS_PENDING) {
            throw new BizException('该名片交换申请已处理', Code::BIZ_ERROR);
        }

        if ($decision === self::DECISION_AGREE) {
            $row = $this->cards->updateExchangeStatus($requestId, self::STATUS_AGREED, $responderUserId);
            // 同意后生成长期联系方式授权：speaker=被申请嘉宾（处理人本人）、viewer=申请人。
            $this->cards->grantContactAccess(
                $responderUserId,
                (int) ($request['applicant_user_id'] ?? 0),
                $requestId,
            );

            return array('status' => $this->statusOf($row, self::STATUS_AGREED));
        }

        $row = $this->cards->updateExchangeStatus($requestId, self::STATUS_REJECTED, $responderUserId);

        return array('status' => $this->statusOf($row, self::STATUS_REJECTED));
    }

    /**
     * 校验目标为【已公开名片的嘉宾】（账号存在 + 嘉宾 + 名片 active + publish_status=1 + 可见范围非 private/disabled）。
     *
     * @throws BizException 对方不存在（404）、非嘉宾 / 未公开名片（422）
     */
    private function assertPublishedGuest(int $targetUserId): void
    {
        $user = $this->users->findById($targetUserId);
        if ($user === null) {
            throw new BizException('交换对象不存在', Code::NOT_FOUND);
        }
        if ((string) ($user['effective_role_code'] ?? '') !== Role::GUEST) {
            throw new BizException('仅可向嘉宾发起名片交换', Code::BIZ_ERROR);
        }

        $card = $this->cards->findByUserId($targetUserId) ?? array();
        $active = (string) ($card['card_status'] ?? 'active') === 'active';
        $scope = (string) ($card['card_visibility_scope'] ?? 'public');
        $published = (int) ($card['publish_status'] ?? 0) === 1;
        if (!$active || $scope === 'private' || $scope === 'disabled' || !$published) {
            throw new BizException('对方未公开名片，暂不可发起名片交换', Code::BIZ_ERROR);
        }
    }

    /** 归一申请留言：空白 → null（hc_card_exchange_request.apply_message 可空）。 */
    private function normalizeMessage(?string $message): ?string
    {
        if ($message === null) {
            return null;
        }
        $message = trim($message);

        return $message === '' ? null : $message;
    }

    /**
     * 从写入返回行提取 status，缺失回退期望状态（仓储应回写 status，回退仅作防御）。
     *
     * @param array<string, mixed> $row
     */
    private function statusOf(array $row, string $fallback): string
    {
        $status = trim((string) ($row['status'] ?? ''));

        return $status !== '' ? $status : $fallback;
    }
}
