<?php

declare(strict_types=1);

namespace App\Api;

use App\Common\BaseApi;

use function PhalApi\DI;

/**
 * 健康检查接口
 *
 * service=App.Health.index → \App\Api\Health::index()
 * 返回统一封装结构 {ret:200, data:{...}, msg:''}，用于探活与部署校验。
 * 不依赖数据库，避免探活因 DB 不可用而误报。
 */
class Health extends BaseApi
{
    /**
     * 已就绪的接口分组目录（与 src/app/Api/* 一致）
     *
     * @var string[]
     */
    private const API_GROUPS = array(
        'auth',
        'cms',
        'activity',
        'ticket',
        'invite',
        'social',
        'cooperation',
        'venue',
    );

    /**
     * 接口参数规则（系统边界校验示例）
     *
     * @return array<string, mixed>
     */
    public function getRules()
    {
        return array(
            'index' => array(
                'verbose' => array(
                    'name'    => 'verbose',
                    'type'    => 'boolean',
                    'default' => false,
                    'desc'    => '是否返回运行时详情',
                ),
            ),
        );
    }

    /**
     * 健康检查
     *
     * @var bool $verbose 是否返回运行时详情（PHP/模式/分组）
     * @return array<string, mixed> 服务状态信息
     */
    public function index(): array
    {
        $data = array(
            'status'      => 'ok',
            'service'     => 'hicool-app-server',
            'api_version' => PHALAPI_VERSION,
            'server_time' => date('c'),
        );

        if (!empty($this->verbose)) {
            $data['php_version'] = PHP_VERSION;
            $data['mode']        = defined('API_MODE') ? API_MODE : 'unknown';
            $data['debug']       = (bool) DI()->debug;
            $data['api_groups']  = self::API_GROUPS;
        }

        return $data;
    }
}
