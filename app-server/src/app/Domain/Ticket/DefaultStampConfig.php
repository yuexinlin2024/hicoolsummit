<?php

declare(strict_types=1);

namespace App\Domain\Ticket;

/**
 * 展台集章基础配置（兜底 · US-040）
 *
 * 集章「展台目录」（应集章的全部展台 + 名称）与「活动规则」为运营文案，当前无独立配置表
 * （hc_stamp_record 只存【用户已打卡记录】、hc_gift_redeem 只存【兑换码】，均无展台目录/规则表）。
 * 故以基础配置兜底（同 {@see DefaultTicketPurchaseInfo} / {@see \App\Domain\Cms\DefaultHomeConfig} 范式），
 * 待后续 CMS 配置接入后在此一处替换数据来源。
 *
 * 形态严格对齐前端 `app/types/ticket.ts`：
 *  - 展台 {boothId, name:{zh,en}}（StampBooth 的 stamped/stampedAt 由用户打卡记录派生，非目录字段）；
 *  - 规则 LangText[]（前端 pickText 客户端取值，故后端【不降维】保留 {zh,en}）。
 *  - 应集章总数 total = 展台目录条数（集齐判定 collected >= total）。
 *
 * 纯静态、无副作用。
 */
final class DefaultStampConfig
{
    /**
     * 展台目录：应集章的全部展台（boothId + 名称 {zh,en}）。
     *
     * @return array<int, array{boothId: string, name: array{zh: string, en: string}}>
     */
    public static function booths(): array
    {
        return array(
            array('boothId' => 'b1', 'name' => self::lt('A01 海创汇', 'A01 HICOOL')),
            array('boothId' => 'b2', 'name' => self::lt('A02 智造未来', 'A02 SmartMfg')),
            array('boothId' => 'b3', 'name' => self::lt('A03 绿能科技', 'A03 GreenEnergy')),
            array('boothId' => 'b4', 'name' => self::lt('B01 云数据', 'B01 CloudData')),
            array('boothId' => 'b5', 'name' => self::lt('B02 新材料', 'B02 NewMaterials')),
        );
    }

    /**
     * 应集章总数（= 展台目录条数；集齐判定 collected >= total）。
     */
    public static function total(): int
    {
        return count(self::booths());
    }

    /**
     * 按展台标识取名称快照（打卡时写入 hc_stamp_record.booth_name 快照）。
     *
     * 命中返回 {zh,en}；目录外展台返回 null（调用方以展台标识自身兜底名称）。
     *
     * @return array{zh: string, en: string}|null
     */
    public static function boothName(string $boothId): ?array
    {
        $id = trim($boothId);
        foreach (self::booths() as $booth) {
            if ($booth['boothId'] === $id) {
                return $booth['name'];
            }
        }

        return null;
    }

    /**
     * 活动规则条目（LangText[]，原型「活动规则」有序列表）。
     *
     * @return array<int, array{zh: string, en: string}>
     */
    public static function rules(): array
    {
        return array(
            self::lt('到展台扫描二维码即可打卡', 'Scan the QR code at a booth to check in'),
            self::lt('每个展台仅可打卡一次', 'Each booth can be checked in only once'),
            self::lt('集齐 5 个章后可到票务中心领取精美礼品', 'Collect all 5 stamps to redeem a gift at the ticketing center'),
            self::lt('每人限领一份，先到先得', 'One gift per person, while supplies last'),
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
