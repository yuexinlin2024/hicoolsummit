<?php

declare(strict_types=1);

namespace App\Common\Auth;

/**
 * 角色分类法（纯常量 / 等级原语）
 *
 * 与前端契约 app/types/common.ts 的 RoleCode 字面量【完全一致】：
 *   audience（观众）/ guest（嘉宾·speaker）/ exhibitor（展商）/ staff（工作人员）。
 * ⚠️ guest = 嘉宾，不是「未登录访客」；未登录访客用单独的 {@see Role::VISITOR} 哨兵表达，
 *    其等级最低（低于观众），不属于任何业务角色——避免把游客误判为嘉宾（命名坑见 progress 笔记）。
 *
 * 固定优先级（PRD §5.2/§5.4）：工作人员 > 展商 > 嘉宾 > 观众。
 * 高阶角色继承低阶基础权限，统一以「等级（rank）数值比较」表达。
 */
final class Role
{
    /** 观众（注册账号的基础角色） */
    public const AUDIENCE = 'audience';

    /** 嘉宾（speaker；可公开名片、处理名片交换申请） */
    public const GUEST = 'guest';

    /** 展商（管理展商资料/活动/展品，需绑定展商主体） */
    public const EXHIBITOR = 'exhibitor';

    /** 工作人员（签到、礼品核验等运营工具） */
    public const STAFF = 'staff';

    /** 未登录访客：不属于任何业务角色，等级最低（无业务权限） */
    public const VISITOR = 'visitor';

    /**
     * 角色等级：数字越大越高。访客 0 < 观众 1 < 嘉宾 2 < 展商 3 < 工作人员 4。
     *
     * @var array<string, int>
     */
    private const RANKS = array(
        self::VISITOR   => 0,
        self::AUDIENCE  => 1,
        self::GUEST     => 2,
        self::EXHIBITOR => 3,
        self::STAFF     => 4,
    );

    private function __construct()
    {
        // 纯常量/原语类，禁止实例化
    }

    /**
     * 全部业务角色码（不含访客），按优先级升序。
     *
     * @return string[]
     */
    public static function all(): array
    {
        return array(self::AUDIENCE, self::GUEST, self::EXHIBITOR, self::STAFF);
    }

    /** 是否为合法业务角色码（不含访客哨兵）。 */
    public static function isBusinessRole(string $code): bool
    {
        return in_array($code, self::all(), true);
    }

    /** 角色等级；未知码/访客返回 0（最低，无业务权限）。 */
    public static function rank(string $code): int
    {
        return self::RANKS[$code] ?? 0;
    }

    /**
     * $code 是否「至少」具备 $minimum 的等级（高阶继承低阶基础权限）。
     *
     * 注意：访客（rank 0）对任意业务角色 minimum（rank ≥ 1）恒为 false。
     */
    public static function atLeast(string $code, string $minimum): bool
    {
        return self::rank($code) >= self::rank($minimum);
    }

    /**
     * 取一组候选角色码中优先级最高者；无任何合法业务角色时返回 null。
     *
     * 非字符串/非法/访客码一律忽略。
     *
     * @param array<int, mixed> $codes
     */
    public static function highest(array $codes): ?string
    {
        $best = null;
        $bestRank = 0;
        foreach ($codes as $code) {
            if (!is_string($code) || !self::isBusinessRole($code)) {
                continue;
            }
            $rank = self::rank($code);
            if ($rank > $bestRank) {
                $bestRank = $rank;
                $best = $code;
            }
        }

        return $best;
    }
}
