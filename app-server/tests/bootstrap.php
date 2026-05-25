<?php

declare(strict_types=1);

/**
 * 测试引导
 *
 * 仅加载 Composer 自动加载器即可：本仓库当前的单元测试均针对纯类
 * （AuthToken / Identity / Authenticator / Lang / Mask），不依赖 PhalApi DI / 数据库。
 * 涉及框架装配的集成测试如未来需要，可在此追加 src/bootstrap.php 的 DI 装配。
 */

// PhalApi 2.23 在 PHP 8.x 下声明期即触发 ArrayAccess 返回类型等 E_DEPRECATED 提示，
// 与 src/bootstrap.php 同口径在加载框架前屏蔽，保持测试输出纯净（真实错误/警告仍可见）。
error_reporting(E_ALL & ~E_DEPRECATED);

require_once dirname(__DIR__) . '/vendor/autoload.php';
