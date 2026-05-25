<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use App\Common\Auth\Role;

/**
 * 角色来源信号（不可变 DTO）
 *
 * 汇集 PRD §5.4 的多个角色升级来源，供 {@see RoleResolver} 解析唯一 effective_role_code：
 *  - ticketRoleCode      ：票种映射（hc_ticket_type.default_role_code，US-007），如 observer→audience / 嘉宾票→guest
 *  - adminRoleCode       ：后台指定（运营在后台直接赋予的角色）
 *  - internalStaffInvite ：内部邀请（hc_staff_account_relation 已关联内部员工，US-008）→ 工作人员
 *  - exhibitorBound      ：展商主体绑定（hc_exhibitor.bound_user_id，US-009）→ 展商
 *
 * 各来源的「如何从 DB 查得」由调用方（Model/Domain）负责，本 DTO 只承载已查得的信号，
 * 保持纯类、无 DI/无 DB，便于单元测试。
 */
final class RoleSources
{
    /**
     * @param string|null $ticketRoleCode      票种映射出的角色码（非法/缺失忽略）
     * @param string|null $adminRoleCode       后台指定的角色码（非法/缺失忽略）
     * @param bool        $internalStaffInvite 是否为已关联的内部员工（→ 工作人员）
     * @param bool        $exhibitorBound      是否已绑定展商主体（→ 展商）
     */
    public function __construct(
        public readonly ?string $ticketRoleCode = null,
        public readonly ?string $adminRoleCode = null,
        public readonly bool $internalStaffInvite = false,
        public readonly bool $exhibitorBound = false
    ) {
    }

    /**
     * 汇总各来源贡献的【合法业务】角色码（无效/缺失来源忽略）。
     *
     * @return string[]
     */
    public function candidateRoleCodes(): array
    {
        $codes = array();

        if ($this->ticketRoleCode !== null && Role::isBusinessRole($this->ticketRoleCode)) {
            $codes[] = $this->ticketRoleCode;
        }

        if ($this->adminRoleCode !== null && Role::isBusinessRole($this->adminRoleCode)) {
            $codes[] = $this->adminRoleCode;
        }

        if ($this->internalStaffInvite) {
            $codes[] = Role::STAFF;
        }

        if ($this->exhibitorBound) {
            $codes[] = Role::EXHIBITOR;
        }

        return $codes;
    }

    /** 是否存在任一有效升级来源。 */
    public function hasAnySource(): bool
    {
        return $this->candidateRoleCodes() !== array();
    }
}
