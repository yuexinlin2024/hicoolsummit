# 数据库迁移（migrations/）

统一存放 MySQL 建表 / 变更脚本，由 `migrate.php` 按文件名顺序执行。

## 命名约定

```
NNN_<动词>_<对象>.sql
```

- `NNN`：三位递增序号（`001`、`002` …），决定执行顺序。
- 示例：`001_create_user.sql`、`002_create_activity.sql`、`010_alter_ticket_add_theme.sql`。

## 幂等要求（可重复执行）

每条迁移内的 DDL 必须可重复执行：

- 建表统一 `CREATE TABLE IF NOT EXISTS ...`。
- 加列 / 加索引使用条件化写法（`IF NOT EXISTS`，或在脚本内先查 `information_schema` 再变更）。
- 已执行的迁移会记录在 `<前缀>schema_migrations` 表，再次运行不会重跑同一文件。

## 可翻译字段约定

可翻译文本字段以 `{zh,en}` JSON 结构存储（列类型 `JSON` 或 `TEXT`），与前后端多语言契约一致。

## 表前缀

统一前缀来自 `config/dbs.php` 的 `tables.__default__.prefix`（默认 `hc_`，可用环境变量 `DB_PREFIX` 覆盖）。脚本内表名须带同一前缀。

## 运行

```bash
# 执行全部未应用的迁移
php migrations/migrate.php
# 或
composer migrate

# 仅查看状态（已应用 / 待应用），不执行
php migrations/migrate.php --status
```

连接信息取自 `config/dbs.php`，敏感项（host/库名/账号/密码）来自环境变量，详见该文件。
