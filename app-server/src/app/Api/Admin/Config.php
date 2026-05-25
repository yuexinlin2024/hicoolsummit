<?php

declare(strict_types=1);

namespace App\Api\Admin;

use App\Domain\Admin\AdminMenu;
use App\Domain\Config\ConfigService;

use function PhalApi\DI;

/**
 * 后台配置接口（分舞台 / 议程分类 CRUD · US-105 / admin US-086）
 *
 * service=App.Admin_Config.stages         → ::stages         （前端 service：GET  /admin/config/stages）
 * service=App.Admin_Config.saveStage      → ::saveStage      （前端 service：POST /admin/config/stage/save）
 * service=App.Admin_Config.toggleStage    → ::toggleStage    （前端 service：POST /admin/config/stage/toggle）
 * service=App.Admin_Config.deleteStage    → ::deleteStage    （前端 service：POST /admin/config/stage/delete）
 * service=App.Admin_Config.categories     → ::categories     （前端 service：GET  /admin/config/agenda-categories）
 * service=App.Admin_Config.saveCategory   → ::saveCategory   （前端 service：POST /admin/config/agenda-category/save）
 * service=App.Admin_Config.toggleCategory → ::toggleCategory （前端 service：POST /admin/config/agenda-category/toggle）
 * service=App.Admin_Config.deleteCategory → ::deleteCategory （前端 service：POST /admin/config/agenda-category/delete）
 *
 * 受限接口（继承 {@see BaseAdminApi}，loginRequired()=true）：未登录由 {@see \App\Common\BaseApi::userCheck()} 抛 401。
 * 后台 RBAC 经 {@see BaseAdminApi::adminGuard()} 按【活动管理菜单（{@see AdminMenu::ACTIVITY}）的 view/save/delete 按钮】校验
 * （分舞台 / 议程分类是活动域字典，归属活动管理菜单）：读 → view、增改 / 启停 → save、删除 → delete；越权抛 403。
 * 业务规则（名称必填 / 引用校验 / 存在性）下沉纯类 {@see ConfigService}，本接口仅负责传输层 + 鉴权。
 *
 * ⚠️ REST 路径 → service 的映射由部署层（Nginx 重写）承载，与既有接口同口径。
 */
class Config extends BaseAdminApi
{
    public function getRules(): array
    {
        $saveStageRules = array(
            'id'        => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'nameZh'    => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
            'nameEn'    => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
            'sortOrder' => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
            'enabled'   => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
            'remark'    => array('name' => 'remark', 'type' => 'string', 'default' => ''),
        );
        $saveCategoryRules = array(
            'id'        => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'nameZh'    => array('name' => 'nameZh', 'type' => 'string', 'default' => ''),
            'nameEn'    => array('name' => 'nameEn', 'type' => 'string', 'default' => ''),
            'sortOrder' => array('name' => 'sortOrder', 'type' => 'int', 'default' => 0),
            'enabled'   => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
        );
        $toggleRules = array(
            'id'      => array('name' => 'id', 'type' => 'string', 'default' => ''),
            'enabled' => array('name' => 'enabled', 'type' => 'boolean', 'default' => true),
        );
        $idRule = array(
            'id' => array('name' => 'id', 'type' => 'string', 'default' => ''),
        );

        return array(
            'stages'         => array(),
            'saveStage'      => $saveStageRules,
            'toggleStage'    => $toggleRules,
            'deleteStage'    => $idRule,
            'categories'     => array(),
            'saveCategory'   => $saveCategoryRules,
            'toggleCategory' => $toggleRules,
            'deleteCategory' => $idRule,
        );
    }

    // ───────────────────────── 分舞台 ─────────────────────────

    /**
     * 全部分舞台（含停用）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function stages(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::VIEW);

        return $this->service()->listStages();
    }

    /**
     * 保存分舞台（create / update）。
     *
     * @return array{id: string}
     */
    public function saveStage(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::SAVE);

        return $this->service()->saveStage(trim((string) $this->id), array(
            'nameZh'    => $this->nameZh,
            'nameEn'    => $this->nameEn,
            'sortOrder' => $this->sortOrder,
            'enabled'   => $this->enabled,
            'remark'    => $this->remark,
        ));
    }

    /**
     * 分舞台启停。
     *
     * @return array{enabled: bool}
     */
    public function toggleStage(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::SAVE);

        return $this->service()->toggleStage(trim((string) $this->id), (bool) $this->enabled);
    }

    /**
     * 删除分舞台（被活动引用则拒删）。
     *
     * @return array{deleted: true}
     */
    public function deleteStage(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::DELETE);

        return $this->service()->deleteStage(trim((string) $this->id));
    }

    // ───────────────────────── 议程分类 ─────────────────────────

    /**
     * 全部议程分类（含停用）。
     *
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::VIEW);

        return $this->service()->listAgendaCategories();
    }

    /**
     * 保存议程分类（create / update）。
     *
     * @return array{id: string}
     */
    public function saveCategory(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::SAVE);

        return $this->service()->saveAgendaCategory(trim((string) $this->id), array(
            'nameZh'    => $this->nameZh,
            'nameEn'    => $this->nameEn,
            'sortOrder' => $this->sortOrder,
            'enabled'   => $this->enabled,
        ));
    }

    /**
     * 议程分类启停。
     *
     * @return array{enabled: bool}
     */
    public function toggleCategory(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::SAVE);

        return $this->service()->toggleAgendaCategory(trim((string) $this->id), (bool) $this->enabled);
    }

    /**
     * 删除议程分类（被议程引用则拒删）。
     *
     * @return array{deleted: true}
     */
    public function deleteCategory(): array
    {
        $this->adminGuard()->requireAction(AdminMenu::ACTIVITY, AdminMenu::DELETE);

        return $this->service()->deleteAgendaCategory(trim((string) $this->id));
    }

    private function service(): ConfigService
    {
        return new ConfigService(DI()->configRepository);
    }
}
