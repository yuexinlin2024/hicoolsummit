<?php
/**
 * MySQL 数据库连接配置（PhalApi NotORMDatabase 约定）
 *
 * - servers：可用 DB 服务器集群，default 为缺省连接。
 * - tables.__default__.prefix：统一表前缀（建表与迁移脚本须遵循同一前缀）。
 *
 * 安全：敏感连接信息（host/库名/账号/密码）一律从环境变量读取，禁止硬编码到仓库。
 * 本地开发可在部署环境设置以下环境变量，或复制本文件为 dbs_dev.php 覆盖（已被 .gitignore 忽略）：
 *   DB_HOST DB_PORT DB_NAME DB_USER DB_PASSWORD DB_CHARSET DB_PREFIX
 */

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return $value !== false ? $value : $default;
};

return array(
    'servers' => array(
        'default' => array(
            'host'     => $env('DB_HOST', '127.0.0.1'),
            'name'     => $env('DB_NAME', 'hicool_summit'),
            'user'     => $env('DB_USER', 'root'),
            'password' => $env('DB_PASSWORD', ''),
            'port'     => $env('DB_PORT', '3306'),
            'charset'  => $env('DB_CHARSET', 'utf8mb4'),
        ),
    ),

    'tables' => array(
        '__default__' => array(
            'prefix' => $env('DB_PREFIX', 'hc_'),
            'key'    => 'id',
            'map'    => array(
                array('db' => 'default'),
            ),
        ),
    ),
);
