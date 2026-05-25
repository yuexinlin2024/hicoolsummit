# app-server — HICOOL 2026 峰会统一后端 API

PHP 8.3 + PhalApi 2.x + MySQL，为 `app/`（参会者端）与 `app-admin/`（运营后台）提供统一接口。

## 技术口径

- **框架**：PhalApi 2.x（token/session 鉴权 + NotORM/PDO 数据访问）。
- **响应封装**：统一 `{ ret, data, msg }`（前端 `ret ∈ {0,200}` 视为成功）。
- **账号主键**：统一 `user_id` 为业务主键，`mobile` 为跨端识别键。
- **多语言**：可翻译文本字段以 `{ "zh": "...", "en": "..." }` 结构存取。

## 目录结构

```
app-server/
├── public/index.php        # HTTP 统一入口（?service=Namespace.Api.action）
├── config/
│   ├── app.php             # 应用配置（debug / 公共参数规则 / 命名空间 / i18n）
│   ├── sys.php             # 系统配置（响应结构映射）
│   └── dbs.php             # MySQL 连接（敏感项走环境变量）
├── src/
│   ├── bootstrap.php       # DI 装配（入口 / CLI / 测试共享）
│   └── app/
│       ├── Api/            # 接口分组：Auth/Cms/Activity/Ticket/Invite/Social/Cooperation/Venue
│       │   └── Health.php  # 健康检查
│       ├── Common/         # BaseApi / Code / Exception
│       ├── Domain/         # 业务领域服务（瘦控制器，业务规则下沉于此）
│       └── Model/          # 数据访问
├── migrations/             # 数据库迁移（migrate.php + NNN_*.sql）
├── runtime/                # 运行时日志
└── vendor/                 # Composer 依赖
```

## 本地运行

```bash
composer install

# 启动开发服务器
php -S 127.0.0.1:8000 -t public

# 健康检查
curl "http://127.0.0.1:8000/?service=App.Health.index"
# => {"ret":200,"data":{"status":"ok",...},"msg":""}
```

环境变量：`APP_DEBUG`（1/0）、`API_MODE`（dev/test/prod）、`DB_HOST` `DB_PORT` `DB_NAME` `DB_USER` `DB_PASSWORD` `DB_CHARSET` `DB_PREFIX`。

## 数据库迁移

见 [`migrations/README.md`](migrations/README.md)。脚本幂等、可重复执行：

```bash
php migrations/migrate.php          # 应用未执行的迁移
php migrations/migrate.php --status # 查看状态
```

## 质量检查

```bash
# 语法检查（收口标准）
find src public config migrations -name '*.php' -print0 | xargs -0 -n1 php -l
```
