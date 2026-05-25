<?php

declare(strict_types=1);

namespace App\Domain\Social;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Activity\ActivityRepository;
use App\Domain\User\UserRepository;

/**
 * 名片读取服务（contact-card 普通联系人 / audience-card 嘉宾共用 · US-048）
 *
 * 收口名片读取的业务规则（与存储解耦、纯类可测）：
 *  - 仅返回【已报名注册（账号存在）+ 已填姓名 + 允许对外展示】的名片；
 *  - 按 §3.8.7 四态归一可见范围并做可见性闸：
 *      已公开(public)        → 任何人可查看（含未登录）；
 *      仅报名可见(signed_only) → 仅【已登录的峰会注册用户】可查看，未登录抛 401（前端引导先登录）；
 *      不公开(private)/已禁用(disabled) → 一律不可查看（抛 404）；
 *  - 嘉宾（已公开名片）携带名片交换状态；仅在交换「已同意」（hc_contact_access 有效授权）后下发完整联系方式；
 *  - 非嘉宾携带「公开邮箱」（发邮件入口数据源）。
 *
 * ⚠️ 嘉宾名片可见性由「公开我的名片」开关（publish_status）主导：未公开 → 仅报名可见且不展示交换入口
 *    （对应 US-072/US-053：仅嘉宾且已开启公开我的名片才展示交换名片入口）。
 *
 * 鉴权由接口层放行游客（公开名片可匿名查看）；signed_only 的登录闸在本服务按 viewerUserId 判定，
 * 保证可独立单测。展示序列化统一经 {@see AudienceCardPresenter}。
 */
final class CardService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AudienceCardRepository $cards,
        private readonly ActivityRepository $activities,
    ) {
    }

    /**
     * 读取名片。
     *
     * @param int $targetUserId 名片归属用户 id
     * @param int $viewerUserId 当前查看者 user_id（游客为 0）
     * @return array<string, mixed> 前端 AudienceCard 契约
     * @throws BizException 不存在 / 不可查看（404）、仅报名可见但未登录（401）
     */
    public function card(int $targetUserId, int $viewerUserId): array
    {
        // 1) 目标必须为已注册账号（已报名注册）。
        if ($targetUserId <= 0) {
            throw $this->notFound();
        }
        $user = $this->users->findById($targetUserId);
        if ($user === null) {
            throw $this->notFound();
        }

        // 2) 已填姓名（未填姓名的用户不进入名片体系，§3.8）。
        if (trim((string) ($user['real_name'] ?? '')) === '') {
            throw $this->notFound();
        }

        $cardRow = $this->cards->findByUserId($targetUserId) ?? array();
        $isGuest = ($user['effective_role_code'] ?? '') === Role::GUEST;
        $scope   = $this->resolveScope($cardRow, $isGuest);

        // 3) 四态可见性闸。
        if ($scope === 'private' || $scope === 'disabled') {
            throw $this->notFound();
        }
        if ($scope === 'signed_only' && $viewerUserId <= 0) {
            throw new BizException('请先登录查看名片', Code::UNAUTHORIZED);
        }

        // 4) 嘉宾交换态 + 同意后完整联系方式（仅已公开嘉宾名片）；非嘉宾携带公开邮箱。
        $exchangeStatus = null;
        $contact        = null;
        if ($isGuest && $scope === 'public') {
            if ($viewerUserId > 0) {
                $exchangeStatus = $this->cards->latestExchangeStatus($viewerUserId, $targetUserId) ?? 'none';
                if ($this->cards->hasActiveContactAccess($targetUserId, $viewerUserId)) {
                    $contact = $this->fullContact($user, $cardRow);
                }
            } else {
                $exchangeStatus = 'none';
            }
        } elseif (!$isGuest) {
            $contact = $this->publicEmailContact($cardRow);
        }

        $agendaRefs = $this->activities->listAgendaRefsForUser($targetUserId);

        return AudienceCardPresenter::toApi(
            $user,
            $cardRow,
            $scope,
            $isGuest,
            $agendaRefs,
            $exchangeStatus,
            $contact,
        );
    }

    /**
     * 归一名片可见范围（card_status + publish_status + card_visibility_scope → 单一四态）。
     *
     * @param array<string, mixed> $card    名片控制行（空数组=无名片行，走表默认）
     * @param bool                 $isGuest 是否嘉宾
     * @return string public | signed_only | private | disabled
     */
    private function resolveScope(array $card, bool $isGuest): string
    {
        // card_status=disabled（用户/后台禁用名片功能）→ 一律已禁用。
        if ((string) ($card['card_status'] ?? 'active') !== 'active') {
            return 'disabled';
        }

        $scopeRaw = (string) ($card['card_visibility_scope'] ?? 'public');
        if ($scopeRaw === 'disabled') {
            return 'disabled';
        }
        if ($scopeRaw === 'private') {
            return 'private';
        }

        if ($isGuest) {
            // 嘉宾名片可见性由「公开我的名片」开关主导：公开→已公开；未公开→仅报名可见（不展示交换入口）。
            return (int) ($card['publish_status'] ?? 0) === 1 ? 'public' : 'signed_only';
        }

        // 非嘉宾：按 card_visibility_scope（private/disabled 已先行归一），仅 public / signed_only。
        return $scopeRaw === 'signed_only' ? 'signed_only' : 'public';
    }

    /**
     * 完整联系方式（嘉宾名片交换「已同意」后下发，明文不脱敏）。
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $card
     * @return array<string, string>|null
     */
    private function fullContact(array $user, array $card): ?array
    {
        $contact = array();

        $mobile = trim((string) ($user['mobile'] ?? ''));
        if ($mobile !== '') {
            $contact['mobile'] = $mobile;
        }

        // 优先公开邮箱，缺省回退账号邮箱（同意查看后开放完整邮箱）。
        $email = trim((string) ($card['public_email'] ?? ''));
        if ($email === '') {
            $email = trim((string) ($user['email'] ?? ''));
        }
        if ($email !== '') {
            $contact['email'] = $email;
        }

        return $contact === array() ? null : $contact;
    }

    /**
     * 非嘉宾公开邮箱（发邮件入口数据源；未配则不下发，前台提示「暂未公开邮箱」）。
     *
     * @param array<string, mixed> $card
     * @return array<string, string>|null
     */
    private function publicEmailContact(array $card): ?array
    {
        $email = trim((string) ($card['public_email'] ?? ''));

        return $email !== '' ? array('email' => $email) : null;
    }

    private function notFound(): BizException
    {
        return new BizException('名片不存在或不可查看', Code::NOT_FOUND);
    }
}
