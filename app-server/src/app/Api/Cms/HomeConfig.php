<?php

declare(strict_types=1);

namespace App\Api\Cms;

use App\Common\Auth\Role;
use App\Common\BaseApi;
use App\Common\Code;
use App\Common\Exception\BizException;
use App\Domain\Cms\HomeConfigService;

use function PhalApi\DI;

/**
 * 首页配置接口（读取 · CMS 域 · US-022）
 *
 * service=App.Cms_HomeConfig.index  → \App\Api\Cms\HomeConfig::index （前端 service：GET /home/config）
 * service=App.Cms_HomeConfig.module → \App\Api\Cms\HomeConfig::module（前端 service：GET /home/config/{module}）
 *
 * 公开接口（游客可访问）：业务规则下沉纯类 {@see HomeConfigService}，本接口仅负责传输层
 * （取参 / 多语言回显 / 缓存头）。返回前端 `HomeConfig` 契约（camelCase，模块 data 保留 {zh,en}）。
 *
 * 缓存（AC#4）：以配置 version 为 ETag、配合 Cache-Control 使响应可被 CDN / 边缘缓存，
 * version 变更即触发缓存失效（CDN 服务商选型见 Open Questions，不在本 story 绑定）。
 *
 * ⚠️ REST 路径（/home/config[/{module}]）→ service 的映射由部署层（Nginx 重写）承载，
 *    与既有 auth/user 接口同口径，不在本 story 收口范围。
 */
class HomeConfig extends BaseApi
{
    /** 缓存最大存活秒数（配合 ETag/version 由 CDN 边缘缓存与重新校验）。 */
    private const CACHE_MAX_AGE = 60;

    public function getRules(): array
    {
        return array(
            'module' => array(
                'module' => array('name' => 'module', 'type' => 'string', 'require' => true, 'min' => 1, 'max' => 32),
            ),
            'save' => array(
                'stage'     => array('name' => 'stage', 'type' => 'string', 'require' => true, 'min' => 1, 'max' => 16),
                'modules'   => array('name' => 'modules', 'type' => 'string', 'require' => true),
                'bottomNav' => array('name' => 'bottomNav', 'type' => 'string', 'require' => true),
            ),
        );
    }

    /**
     * 读取首页完整配置。
     *
     * @return array<string, mixed> 前端 HomeConfig 契约（version/stage/lang/modules/bottomNav）
     */
    public function index(): array
    {
        $config = $this->service()->config($this->lang());
        $this->applyCacheHeaders((string) $config['version']);

        return $config;
    }

    /**
     * 读取单个首页模块配置。
     *
     * @return array<string, mixed> 单模块（type/visible/sortOrder/data[/overrides]）
     * @throws BizException 未知 / 不存在模块（404）
     */
    public function module(): array
    {
        $service = $this->service();
        // version 取整体配置（缓存粒度与整页一致，模块随整份配置版本失效）。
        $this->applyCacheHeaders((string) $service->config($this->lang())['version']);

        return $service->module((string) $this->module, $this->lang());
    }

    /**
     * 保存首页完整配置（POST /home/config · 运营后台 US-085 调用）。
     *
     * 受限接口（仅工作人员/运营）：以功能权限校验 STAFF 角色——未登录抛 401、角色不足抛 403。
     * 复杂入参（modules/bottomNav）以 JSON 字符串经系统边界传入，本层解码为数组交由
     * {@see HomeConfigService::save} 校验「必填 + 多语言结构」并落库刷新 version。
     *
     * @return array<string, mixed> 保存后的前端 HomeConfig 契约（version 已刷新）
     * @throws BizException 未登录(401) / 无权限(403) / 参数非法(400)
     */
    public function save(): array
    {
        // 运营配置写入须工作人员及以上（§5.2 权限边界；未登录→401、角色不足→403）。
        $this->access()->requireRole(Role::STAFF);

        $saved = $this->service()->save(array(
            'stage'     => (string) $this->stage,
            'modules'   => $this->decodeJsonArray((string) $this->modules, 'modules'),
            'bottomNav' => $this->decodeJsonArray((string) $this->bottomNav, 'bottomNav'),
        ), $this->lang());

        $this->applyCacheHeaders((string) $saved['version']);

        return $saved;
    }

    private function service(): HomeConfigService
    {
        return new HomeConfigService(DI()->homeConfigRepository);
    }

    /**
     * 把 JSON 字符串入参解码为数组（系统边界校验：非合法 JSON 数组抛 400）。
     *
     * @return array<int|string, mixed>
     * @throws BizException JSON 非法 / 非数组（400）
     */
    private function decodeJsonArray(string $json, string $field): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw new BizException("参数 {$field} 不是合法的 JSON 数组", Code::BAD_REQUEST);
        }

        return $decoded;
    }

    /**
     * 设置可被 CDN / 边缘缓存的响应头：Cache-Control + ETag（=version）+ 版本头。
     * version 变更即改变 ETag，配合 CDN 重新校验实现缓存失效（AC#4）。
     */
    private function applyCacheHeaders(string $version): void
    {
        if (headers_sent()) {
            return;
        }

        header('Cache-Control: public, max-age=' . self::CACHE_MAX_AGE . ', must-revalidate');
        header('ETag: "' . $version . '"');
        header('X-Home-Config-Version: ' . $version);
    }
}
