<?php

declare(strict_types=1);

/**
 * 数据库迁移执行器（CLI）
 *
 * 约定：
 *  - 迁移文件位于 migrations/，命名 `NNN_描述.sql`（如 001_create_user.sql），按文件名升序执行。
 *  - 每条迁移内的 DDL 应使用 `CREATE TABLE IF NOT EXISTS` / `ALTER ... IF NOT EXISTS` 等幂等写法。
 *  - 已执行的迁移记录在 `<前缀>schema_migrations` 表中，重复执行不会重跑（满足「可重复执行」）。
 *
 * 用法：
 *   php migrations/migrate.php          # 执行全部未应用的迁移
 *   php migrations/migrate.php --status # 仅打印已应用 / 待应用列表，不执行
 *
 * 连接信息取自 config/dbs.php（servers.default），敏感项来自环境变量。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("migrate.php 仅允许在命令行执行\n");
}

/** @var \PhalApi\DependenceInjection $di */
$di = require_once dirname(__DIR__) . '/src/bootstrap.php';

$dbs = $di->config->get('dbs');
$server = $dbs['servers']['default'] ?? null;
if ($server === null) {
    fwrite(STDERR, "未找到数据库配置 servers.default\n");
    exit(1);
}

$prefix = (string) ($dbs['tables']['__default__']['prefix'] ?? '');
$charset = $server['charset'] ?? 'utf8mb4';

$dsn = sprintf(
    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
    $server['host'] ?? '127.0.0.1',
    (int) ($server['port'] ?? 3306),
    $server['name'] ?? '',
    $charset
);

try {
    $pdo = new PDO($dsn, $server['user'] ?? 'root', $server['password'] ?? '', array(
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ));
} catch (PDOException $ex) {
    fwrite(STDERR, '数据库连接失败：' . $ex->getMessage() . "\n");
    exit(1);
}

$migrationsTable = $prefix . 'schema_migrations';

// 迁移记录表（自身幂等）
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `{$migrationsTable}` ("
    . '`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
    . '`version` VARCHAR(255) NOT NULL,'
    . '`applied_at` DATETIME NOT NULL,'
    . 'PRIMARY KEY (`id`),'
    . 'UNIQUE KEY `uniq_version` (`version`)'
    . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$applied = $pdo->query("SELECT `version` FROM `{$migrationsTable}`")->fetchAll(PDO::FETCH_COLUMN);
$applied = array_flip($applied);

$files = glob(__DIR__ . '/*.sql') ?: array();
sort($files, SORT_STRING);

$statusOnly = in_array('--status', $argv, true);

$pending = array();
foreach ($files as $file) {
    $version = basename($file);
    if (!isset($applied[$version])) {
        $pending[] = $file;
    }
}

if ($statusOnly) {
    printf("已应用：%d 条；待应用：%d 条\n", count($applied), count($pending));
    foreach ($pending as $file) {
        printf("  [pending] %s\n", basename($file));
    }
    exit(0);
}

if ($pending === array()) {
    echo "没有待执行的迁移，数据库已是最新。\n";
    exit(0);
}

$insert = $pdo->prepare(
    "INSERT INTO `{$migrationsTable}` (`version`, `applied_at`) VALUES (:version, :applied_at)"
);

foreach ($pending as $file) {
    $version = basename($file);
    $sql = file_get_contents($file);
    if ($sql === false || trim($sql) === '') {
        printf("  [skip] %s（空文件）\n", $version);
        continue;
    }

    // 注意：MySQL 的 DDL（CREATE/ALTER TABLE 等）会触发【隐式提交】，
    // 执行 DDL 前会先提交当前事务，故 DDL 之后事务已不存在。
    // 因此 commit()/rollBack() 必须先用 inTransaction() 守卫，否则 DDL 迁移
    // 会在 commit/rollBack 处抛 "There is no active transaction" 致命错误。
    // 事务包裹仍保留，对（罕见的）纯 DML 迁移文件有效；幂等性主要靠
    // 文件级 schema_migrations 记录 + 各 DDL 的 IF NOT EXISTS 写法保证。
    $pdo->beginTransaction();
    try {
        $pdo->exec($sql);
        $insert->execute(array(':version' => $version, ':applied_at' => date('Y-m-d H:i:s')));
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
        printf("  [done] %s\n", $version);
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, sprintf("  [fail] %s：%s\n", $version, $ex->getMessage()));
        exit(1);
    }
}

echo "迁移完成。\n";
