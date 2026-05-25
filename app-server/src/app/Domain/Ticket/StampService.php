<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

use App\Common\Code;
use App\Common\Exception\BizException;
use App\Common\I18n\Lang;
use Closure;

/**
 * 展台集章服务（集章进度查询 + 打卡 + 集齐生成兑换码 · US-040）
 *
 * 业务规则下沉的纯类（与存储解耦，便于以内存替身单测）：
 *  - progress() ：展台目录（{@see DefaultStampConfig}）+ 用户打卡记录派生进度（collected/total/booths/rules），
 *                 集齐（collected >= total）时生成/读取兑换码与二维码（AC#1「集齐生成兑换码+二维码」）。
 *  - stamp()    ：展台打卡，每个展台仅可打卡一次（AC#1）；本次打卡使集齐则顺带生成兑换码（幂等）。
 *
 * 多语言【不降维】保留 {zh,en}（展台名称 / 规则由前端 pickText 客户端取值）。
 * 返回前端 `StampProgress` / `{success}` 契约（见 app/types/ticket.ts、app/services/ticket.ts）。
 */
final class StampService
{
    /**
     * @param TicketRepository $repository    票务域仓储（集章 / 兑换码同属本仓储）
     * @param Closure|null     $codeGenerator 兑换码生成器 fn(int $userId): string（默认随机；注入以保测试确定性）
     */
    public function __construct(
        private readonly TicketRepository $repository,
        private readonly ?Closure $codeGenerator = null,
    ) {
    }

    /**
     * 集章进度（前端 StampProgress）。
     *
     * @param int $userId 当前用户 id（<=0 → 全未集 / 无兑换码，前端可渲染未登录态）
     * @return array<string, mixed>
     */
    public function progress(int $userId): array
    {
        $stampedMap = $this->stampedMap($userId);

        $booths    = array();
        $collected = 0;
        foreach (DefaultStampConfig::booths() as $catalog) {
            $boothId = $catalog['boothId'];
            $stamped = array_key_exists($boothId, $stampedMap);
            if ($stamped) {
                $collected++;
            }

            $booth = array(
                'boothId' => $boothId,
                'name'    => $catalog['name'],
                'stamped' => $stamped,
            );
            if ($stamped && $stampedMap[$boothId] !== '') {
                $booth['stampedAt'] = $stampedMap[$boothId];
            }
            $booths[] = $booth;
        }

        $total = DefaultStampConfig::total();

        $result = array(
            'total'     => $total,
            'collected' => $collected,
            'booths'    => $booths,
            'rules'     => DefaultStampConfig::rules(),
            'redeemed'  => false,
        );

        // 集齐 → 生成/读取兑换码 + 二维码（AC#1）。
        if ($userId > 0 && $total > 0 && $collected >= $total) {
            $result = array_merge($result, $this->redeemFields($this->ensureRedeem($userId, $collected, $total)));
        }

        return $result;
    }

    /**
     * 展台打卡（前端 {success}）。每个展台仅可打卡一次：新打卡 success=true，已打卡过 success=false。
     *
     * @param int    $userId  当前用户 id（受限接口已保证 >0；游客防御性 401）
     * @param string $boothId 展台标识
     * @return array{success: bool}
     * @throws BizException 未登录（401）、展台标识为空（400）
     */
    public function stamp(int $userId, string $boothId): array
    {
        if ($userId <= 0) {
            throw new BizException('请先登录', Code::UNAUTHORIZED);
        }

        $id = trim($boothId);
        if ($id === '') {
            throw new BizException('展台标识不能为空', Code::BAD_REQUEST);
        }

        $name  = DefaultStampConfig::boothName($id) ?? Lang::make($id, $id);
        $added = $this->repository->addStampRecord($userId, $id, $name);

        // 本次打卡使集齐 → 顺带生成兑换码（幂等：ensureRedeem 先查再建）。
        if ($added) {
            $collected = $this->countCatalogStamps($this->repository->listStampRecords($userId));
            $total     = DefaultStampConfig::total();
            if ($total > 0 && $collected >= $total) {
                $this->ensureRedeem($userId, $collected, $total);
            }
        }

        return array('success' => $added);
    }

    /**
     * 用户打卡记录 → boothId => stamped_at 映射（仅目录内展台计入进度）。
     *
     * @return array<string, string>
     */
    private function stampedMap(int $userId): array
    {
        if ($userId <= 0) {
            return array();
        }

        $map = array();
        foreach ($this->repository->listStampRecords($userId) as $record) {
            $boothId = trim((string) ($record['booth_id'] ?? ''));
            if ($boothId !== '') {
                $map[$boothId] = trim((string) ($record['stamped_at'] ?? ''));
            }
        }

        return $map;
    }

    /**
     * 统计【目录内】已集章数（目录外打卡不计入集齐判定）。
     *
     * @param array<int, array<string, mixed>> $records
     */
    private function countCatalogStamps(array $records): int
    {
        $stamped = array();
        foreach ($records as $record) {
            $boothId = trim((string) ($record['booth_id'] ?? ''));
            if ($boothId !== '') {
                $stamped[$boothId] = true;
            }
        }

        $count = 0;
        foreach (DefaultStampConfig::booths() as $catalog) {
            if (isset($stamped[$catalog['boothId']])) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * 取/建当前用户兑换记录（幂等：已生成则复用，user_id UNIQUE 防重复）。
     *
     * @return array<string, mixed>
     */
    private function ensureRedeem(int $userId, int $collected, int $total): array
    {
        $existing = $this->repository->findGiftRedeem($userId);
        if ($existing !== null) {
            return $existing;
        }

        $code = $this->generateCode($userId);

        // 约定二维码内容 = 兑换码（同前端 QrCode 以兑换码为内容渲染）。
        return $this->repository->createGiftRedeem($userId, $code, $code, $collected, $total);
    }

    /**
     * 兑换记录 → StampProgress 的兑换相关字段（redeemed/redeemCode/redeemQr/redeemedAt）。
     *
     * @param array<string, mixed> $redeem
     * @return array<string, mixed>
     */
    private function redeemFields(array $redeem): array
    {
        $code      = (string) ($redeem['redeem_code'] ?? '');
        $qr        = trim((string) ($redeem['redeem_qr'] ?? ''));
        $delivered = (int) ($redeem['delivered'] ?? 0) === 1;

        $fields = array(
            'redeemed'   => $delivered,
            'redeemCode' => $code,
            'redeemQr'   => $qr !== '' ? $qr : $code,
        );

        $deliveredAt = trim((string) ($redeem['delivered_at'] ?? ''));
        if ($delivered && $deliveredAt !== '') {
            $fields['redeemedAt'] = $deliveredAt;
        }

        return $fields;
    }

    /** 生成兑换码（注入生成器优先，保测试确定性；默认随机 16 位十六进制大写）。 */
    private function generateCode(int $userId): string
    {
        if ($this->codeGenerator !== null) {
            return (string) ($this->codeGenerator)($userId);
        }

        return 'HC-GIFT-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
