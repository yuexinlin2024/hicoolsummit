<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Ticket\TicketAdminService;

use function PhalApi\DI;

/**
 * 后台票种配置接口（票种 CRUD + 供应商映射 / 异常映射 · US-106 / admin US-087）
 *
 * service=App.Admin_Ticket.types              → ::types              （GET  /admin/ticket/types）
 * service=App.Admin_Ticket.saveType           → ::saveType           （POST /admin/ticket/type/save）
 * service=App.Admin_Ticket.toggleType         → ::toggleType         （POST /admin/ticket/type/toggle）
 * service=App.Admin_Ticket.supplierMaps       → ::supplierMaps       （GET  /admin/ticket/supplier-maps）
 * service=App.Admin_Ticket.supplierExceptions → ::supplierExceptions （GET  /admin/ticket/supplier-exceptions）
 * service=App.Admin_Ticket.saveSupplierMap    → ::saveSupplierMap    （POST /admin/ticket/supplier-map/save）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）：未登录由 {@see \App\Common\BaseApi::userCheck()} 抛 401。
 * 后台 RBAC 经 {@see BaseAdminApi::adminGuard()} 按【票种配置菜单（{@see AdminMenu::TICKET}）的 view/save 按钮】校验：
 * 读 → view、增改 / 启停 / 映射写入 → save；越权抛 403。票种【无硬删除】（门票实例关联票种），故 TICKET 菜单无 delete。
 * 业务规则（必填项 / 默认角色合法性 / 存在性）下沉纯类 {@see TicketAdminService}，本接口仅负责传输层 + 鉴权。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Ticket extends BaseAdminApi
{
    public function getRules(): array
    {
        $saveTypeRules = array(
            'id'                 => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'code'               => array('name' => 'code', 'type' => 'string', 'default' => ''),
            'supplierTicketCode' => array('name' => 'supplierTicketCode', 'type' => 'string', 'default' => ''),
            'nameZh'             => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
            'nameEn'             => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
            'descriptionZh'      => array('name' => 'descriptionZh', 'type' => 'string', 'default' => ''),
            'descriptionEn'      => array('name' => 'descriptionEn', 'type' => 'string', 'default' => ''),
            'benefitZh'          => array('name' => 'benefitZh', 'type' => 'string', 'default' => ''),
            'benefitEn'          => array('name' => 'benefitEn', 'type' => 'string', 'default' => ''),
            'defaultRoleCode'    => array('name' => 'defaultRoleCode', 'type' => 'string', 'default' => ''),
            'themePrimary'       => array('name' => 'themePrimary', 'type' => 'string', 'default' => ''),
            'themeGradientFrom'  => array('name' => 'themeGradientFrom', 'type' => 'string', 'default' => ''),
            'themeGradientTo'    => array('name' => 'themeGradientTo', 'type' => 'string', 'default' => ''),
            'themeTextColor'     => array('name' => 'themeTextColor', 'type' => 'string', 'default' => ''),
            'themeBadgeColor'    => array('name' => 'themeBadgeColor', 'type' => 'string', 'default' => ''),
            'price'              => array('name' => 'price', 'type' => 'string', 'default' => ''),
            'sortOrder'          => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
            'enabled'            => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
        );
        $toggleRules = array(
            'id'      => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'enabled' => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
        );
        $saveMapRules = array(
            'supplierTicketCode' => array('name' => 'supplierTicketCode', 'type' => 'string', 'default' => ''),
            'ticketTypeId'       => array('name' => 'ticketTypeId', 'type' => 'string', 'default' => ''),
            'remark'             => array('name' => 'remark', 'type' => 'string', 'default' => ''),
        );

        return array(
            'types'              => array(),
            'saveType'           => $saveTypeRules,
            'toggleType'         => $toggleRules,
            'supplierMaps'       => array(),
            'supplierExceptions' => array(),
            'saveSupplierMap'    => $saveMapRules,
        );
    }

    // ───────────────────────── 票种 ─────────────────────────

    /**
     * 全部票种（含停用）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function types(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::VIEW);

        return $this->service()->listTicketTypes();
    }

    /**
     * 保存票种（create / update）。
     *
     * @return array{id: string}
     */
    public function saveType(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::SAVE);

        return $this->service()->saveTicketType(trim((string) $this->id), array(
            'code'               => $this->code,
            'supplierTicketCode' => $this->supplierTicketCode,
            'nameZh'             => $this->nameZh,
            'nameEn'             => $this->nameEn,
            'descriptionZh'      => $this->descriptionZh,
            'descriptionEn'      => $this->descriptionEn,
            'benefitZh'          => $this->benefitZh,
            'benefitEn'          => $this->benefitEn,
            'defaultRoleCode'    => $this->defaultRoleCode,
            'themePrimary'       => $this->themePrimary,
            'themeGradientFrom'  => $this->themeGradientFrom,
            'themeGradientTo'    => $this->themeGradientTo,
            'themeTextColor'     => $this->themeTextColor,
            'themeBadgeColor'    => $this->themeBadgeColor,
            'price'              => $this->price,
            'sortOrder'          => $this->sortOrder,
            'enabled'            => $this->enabled,
        ));
    }

    /**
     * 票种启停。
     *
     * @return array{enabled: bool}
     */
    public function toggleType(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::SAVE);

        return $this->service()->toggleTicketType(trim((string) $this->id), (bool) $this->enabled);
    }

    // ───────────────────────── 供应商映射 / 异常映射 ─────────────────────────

    /**
     * 全部供应商映射记录（含已映射 + 异常）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function supplierMaps(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::VIEW);

        return $this->service()->listSupplierMaps();
    }

    /**
     * 异常映射记录查询（待补映射的供应商码）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function supplierExceptions(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::VIEW);

        return $this->service()->listSupplierExceptions();
    }

    /**
     * 写入 / 更新供应商内部标识 ↔ 票种映射。
     *
     * @return array{id: string}
     */
    public function saveSupplierMap(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::TICKET, AdminMenu::SAVE);

        return $this->service()->saveSupplierMap(
            (string) $this->supplierTicketCode,
            (string) $this->ticketTypeId,
            (string) $this->remark,
        );
    }

    private function service(): TicketAdminService
    {
        return new TicketAdminService(DI()->ticketAdminRepository);
    }
}
