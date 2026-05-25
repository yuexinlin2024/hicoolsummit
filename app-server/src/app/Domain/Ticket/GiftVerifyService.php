<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\Auth\Role;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;

/**
 * 礼品核验 / 发放服务（工作人员 · US-040）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - verify()  ：按兑换码查询，返回用户 / 兑换码 / 集章进度 / 打卡记录 / 是否已发放（AC#2）。
 *  - deliver() ：确认发放并记录时间与状态；无效 / 不足 / 已发放禁止发放（AC#3）。
 *
 * 工作人员鉴权（仅工作人员可操作）由接口层 {@see \App\Api\Ticket\Gift} 经 PermissionGuard 把关；
 * 本服务专注业务校验。多语言【不降维】保留 {zh,en}（打卡记录展台名 / 徽标由前端 pickText 取值）。
 * 返回前端 `GiftVerifyResult` / `{delivered}` 契约（见 app/types/ticket.ts、app/services/ticket.ts）。
 */
final class GiftVerifyService
{
    /** 兑换码无效（空 / 查无）。 */
    private const MSG_INVALID = '兑换码无效，请重新输入';

    /** 集章未集齐，禁止发放。 */
    private const MSG_NOT_ENOUGH = '集章未集齐，暂不可发放';

    /** 已发放，禁止重复发放（防重）。 */
    private const MSG_ALREADY = '该礼品已发放，请勿重复发放';

    /** 生效角色码 → 身份徽标 {zh,en}（核验结果 visitor-badge；未知角色不展示徽标）。 */
    private const ROLE_BADGE = array(
        Role::STAFF     => array('zh' => '工作人员', 'en' => 'Staff'),
        Role::EXHIBITOR => array('zh' => '展商', 'en' => 'Exhibitor'),
        Role::GUEST     => array('zh' => '嘉宾', 'en' => 'Guest'),
        Role::AUDIENCE  => array('zh' => '观众', 'en' => 'Audience'),
    );

    public function __construct(private readonly TicketRepository $repository)
    {
    }

    /**
     * 礼品核验查询（前端 GiftVerifyResult）。
     *
     * @param string $redeemCode 兑换码（工作人员扫描/输入）
     * @return array<string, mixed>
     * @throws BizException 兑换码无效（404）
     */
    public function verify(string $redeemCode): array
    {
        $redeem = $this->requireRedeem($redeemCode);

        $userId  = (int) ($redeem['user_id'] ?? 0);
        $user    = $userId > 0 ? $this->repository->findUserBrief($userId) : null;
        $records = $userId > 0 ? $this->repository->listStampRecords($userId) : array();

        return $this->present($redeem, $user, $records);
    }

    /**
     * 确认发放礼品（前端 {delivered}）：记录时间与状态；无效 / 不足 / 已发放禁止发放（防重）。
     *
     * @param string $redeemCode  兑换码
     * @param int    $staffUserId 发放工作人员 user_id
     * @return array{delivered: bool}
     * @throws BizException 兑换码无效（404）、集章不足（422）、已发放（422）
     */
    public function deliver(string $redeemCode, int $staffUserId): array
    {
        $redeem = $this->requireRedeem($redeemCode);

        if ((int) ($redeem['delivered'] ?? 0) === 1) {
            throw new BizException(self::MSG_ALREADY, Code::BIZ_ERROR);
        }

        $collected = (int) ($redeem['collected_count'] ?? 0);
        $total     = (int) ($redeem['total_count'] ?? 0);
        if ($total <= 0 || $collected < $total) {
            throw new BizException(self::MSG_NOT_ENOUGH, Code::BIZ_ERROR);
        }

        // DB 层条件更新（仅 delivered=0 才置位）兜底防重：竞态下二次发放返回 false → 视作已发放。
        $marked = $this->repository->markGiftDelivered((int) ($redeem['redeem_id'] ?? 0), $staffUserId);
        if (!$marked) {
            throw new BizException(self::MSG_ALREADY, Code::BIZ_ERROR);
        }

        return array('delivered' => true);
    }

    /**
     * 按兑换码取兑换记录；无效（空 / 查无）抛 404。
     *
     * @return array<string, mixed>
     * @throws BizException
     */
    private function requireRedeem(string $redeemCode): array
    {
        $redeem = $this->repository->findGiftRedeemByCode($this->normalizeCode($redeemCode));
        if ($redeem === null) {
            throw new BizException(self::MSG_INVALID, Code::NOT_FOUND);
        }

        return $redeem;
    }

    /**
     * 组装核验结果（前端 GiftVerifyResult）。
     *
     * @param array<string, mixed>             $redeem
     * @param array<string, mixed>|null        $user
     * @param array<int, array<string, mixed>> $records
     * @return array<string, mixed>
     */
    private function present(array $redeem, ?array $user, array $records): array
    {
        $result = array(
            'userName'   => $user !== null ? trim((string) ($user['real_name'] ?? '')) : '',
            'redeemCode' => (string) ($redeem['redeem_code'] ?? ''),
            'progress'   => array(
                'collected' => (int) ($redeem['collected_count'] ?? 0),
                'total'     => (int) ($redeem['total_count'] ?? 0),
            ),
            'records'    => $this->records($records),
            'delivered'  => (int) ($redeem['delivered'] ?? 0) === 1,
        );

        $badge = $this->badge($user);
        if ($badge !== null) {
            $result['badge'] = $badge;
        }

        $deliveredAt = trim((string) ($redeem['delivered_at'] ?? ''));
        if ($result['delivered'] && $deliveredAt !== '') {
            $result['deliveredAt'] = $deliveredAt;
        }

        return $result;
    }

    /**
     * 打卡记录 → 前端 GiftStampRecord[]（展台名 {zh,en} + 打卡时间）。
     *
     * @param array<int, array<string, mixed>> $records
     * @return array<int, array{name: array{zh: string, en: string}, time: string}>
     */
    private function records(array $records): array
    {
        $out = array();
        foreach ($records as $record) {
            $out[] = array(
                'name' => Lang::normalize($record['booth_name'] ?? null),
                'time' => trim((string) ($record['stamped_at'] ?? '')),
            );
        }

        return $out;
    }

    /**
     * 身份徽标 {zh,en}（按 effective_role_code 映射；未知角色 / 无用户 → null 不展示）。
     *
     * @param array<string, mixed>|null $user
     * @return array{zh: string, en: string}|null
     */
    private function badge(?array $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $role = trim((string) ($user['effective_role_code'] ?? ''));

        return self::ROLE_BADGE[$role] ?? null;
    }

    /** 兑换码归一：去空白 + 转大写（与生成口径一致，前端亦做 trim+toUpperCase）。 */
    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }
}
