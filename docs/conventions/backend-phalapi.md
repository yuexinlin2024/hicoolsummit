# app-server/ 后端约定（PhalApi + MySQL）

> 蒸馏自 `scripts/ralph/progress.txt`「Codebase Patterns」的 app-server/ 各域小节。逐 US 的取舍与 smoke 配方原文见该文件。

## 工程与收口

- 工程根 `app-server/`。PHP 8.2.9（PRD 写 8.3，`php -l` 兼容）+ Composer 2.5.5 + PhalApi 2.23 + notorm 2.13。
- **收口 = `php -l` 全绿 + `composer test` 退出码 0**。一键语法检查：`for f in $(find public config src migrations -name '*.php'); do php -l "$f"; done`。
- `composer test` = `php -d error_reporting=24575 vendor/.../phpunit`（24575 = `E_ALL & ~E_DEPRECATED`）。⚠️ 必须进程级 `-d`：PhalApi 经 composer `files` autoload 在 **autoload 期**即声明实现 `ArrayAccess` 但缺返回类型→PHP8 触发 `E_DEPRECATED`，早于 `tests/bootstrap.php`，会把 HTML 警告插进 JSON 破坏 `{ret,data,msg}`。直接跑 phpunit（不带 `-d`）测试仍全过，只是 stdout 混入噪声。
- **新增 `src/` 下的类后必须 `composer dump-autoload`**（PSR-4 `App\`→`src/app/`，`App\Tests\`→`tests/`）。
- PHPUnit 10.5；`phpunit.xml` 在根：bootstrap=`tests/bootstrap.php`、testsuite `unit`→`tests/Unit`、`failOnWarning/failOnRisky=true`、`beStrictAboutOutputDuringTests=true`。单测类放 `tests/Unit/`，`namespace App\Tests\Unit`，继承 `PHPUnit\Framework\TestCase`。
- **测试边界**：纯 Domain/Util 类写单测；**API 类 / Model / DI 闭包不写单测**，靠 `php -d error_reporting=24575 -r '$di=require "src/bootstrap.php"; ...'` 做 DI/服务联通 smoke + 真实 MySQL smoke（DB 行为不写单元测试，这是既有口径）。

## PhalApi 框架要点（头号坑）

- ⚠️ **`DI()`/`T()`/`SL()` 是 `namespace PhalApi` 下的【函数】不是类**。无命名空间/他域文件里调用必须 `use function PhalApi\DI;`（写成 `use PhalApi\DI;` 是类导入→`DI()` 解析成当前域未定义函数→Fatal）；或全限定 `\PhalApi\DI()`。
- ⚠️ **PHP8 弃用噪声须在加载框架前屏蔽**：`src/bootstrap.php` 顶部、`require vendor/autoload.php` **之前** `error_reporting(E_ALL & ~E_DEPRECATED);`（类声明期即触发，晚设无效）。
- **路由**：`service=Namespace.Api.action`，缺省命名空间 `App`；Api 段下划线 `_`→子命名空间（`Auth_Login.signin`→`\App\Api\Auth\Login::signin`）。健康检查 `?service=App.Health.index`。REST 路径→service 映射由部署层 Nginx 重写承载（不在 story 收口范围）。
- **统一响应**：业务方法 `return $dataArray`；`response` 在 bootstrap 注册 `new JsonResponse(JSON_UNESCAPED_UNICODE)`（中文不转义，适配 {zh,en}）。⚠️ `ret` 码进 body 不改 HTTP 状态（恒 200，未知 service 也是 body ret=404/HTTP 200）。
- **统一异常**：`throw new App\Common\Exception\BizException($msg, App\Common\Code::XXX)`（继承 `\PhalApi\Exception`，被 `PhalApi::response()` 自动捕获→ret=code、msg=message，**接口无需 try/catch**）。`public/index.php` 再兜底 `catch \Throwable`→记日志 + 返 500 不泄堆栈。
- **参数校验**：接口继承 `App\Common\BaseApi`(extends `\PhalApi\Api`)，`getRules()` 按 action 声明规则（name/type/require/default/min/max/regex），框架 `init()` 自动校验并注入为 `$this->字段`。多语言入参用 `BaseApi::lang()`。
- ⚠️ **复杂/嵌套 POST 体**：PhalApi `getRules` 不解析嵌套结构→复杂入参以 **JSON 字符串**经 getRules(type=string) 过边界，API 内 `decodeJsonArray()` 解码（非法→400）交 service 校验；或 `DI()->request->get($key, null)` 读后归一（数组原样 / JSON 串 decode / 缺失→空数组）。
- ⚠️ **PUT 局部更新**：patch **绝不**用 getRules 默认值（会把未传字段误覆盖为空）→用 `DI()->request->get($key, null)` 以 null 哨兵判存在，仅非 null 进 patch；纯类按 `array_key_exists` 分派。

### Code 错误码（集中 `App\Common\Code`）
HTTP 对齐码 200/400/401/403/404/422/429/500 与业务 4xxx 并存：
`CAPTCHA_FAILED=4001` `CODE_INVALID=4002` `CODE_EXPIRED=4003` `ACCOUNT_EXISTS=4004` `CREDENTIALS_INVALID=4005`（账密失败不区分，防枚举）`ACCOUNT_NOT_FOUND=4006`。

## 鉴权 / 角色 / 权限

- **鉴权统一落 `BaseApi::userCheck()`**（已实现）：解析 token→注入 `$this->userId`/`$this->effectiveRoleCode`/`$this->identity`。**受限接口只需重载 `protected function loginRequired(){ return true; }`**→未登录抛 401。子类用 `$this->currentUserId()`/`currentRoleCode()`/`isLoggedIn()`。**勿在各接口自己解析 token**。
- **令牌**：自包含 HMAC-SHA256 串（`App\Common\Auth\AuthToken`，离线可校验）。claims 键 `uid/erc/rcs/iat/exp`。签发/登录一律复用纯静态 `App\Domain\User\UserTokenIssuer::issue(secret,ttl,row)`（**勿内联签发**）。密钥走 env `APP_TOKEN_SECRET`（默认空=禁用→受限接口一律 401，**绝不静默放行、勿硬编码**）。token 来源：`Authorization: Bearer` 优先，回退 `?token=`，`$_SESSION` 兜底。
- ⚠️ **`'guest'` 三义坑**（见根 CLAUDE.md）：`Role::GUEST='guest'`=嘉宾(rank 2)，`Identity::GUEST_ROLE`=未登录默认（同字面量），`Role::VISITOR='visitor'`(rank 0)=未登录哨兵。**接口一律用 `$this->access($exhibitorBound)` 助手**（内部 `PermissionGuard::forIdentity($this->identity)`，按 userId 而非角色串区分访客），**勿** `new PermissionGuard($this->effectiveRoleCode)`（未登录默认 erc='guest' 会被当嘉宾→越权）。
- **角色等级**（高阶继承低阶）：staff 4 > exhibitor 3 > guest(嘉宾) 2 > audience 1 > visitor 0。继承用 `Role::atLeast($code,$min)`；`PermissionGuard::hasRole($min)`。
- **多来源解析**：`RoleResolver::resolve(RoleSources, floor=AUDIENCE)` 从 票种映射/后台指定/内部邀请→staff/展商绑定→exhibitor 汇总取最高，无来源回退观众。`RoleSources` 只承载已查得信号，「怎么查 DB」由调用方负责（保持纯类可测）。登录签发时把 erc/rcs 写进 token，后续请求无需重算。
- **权限校验**：`Permission` 注册表 = 权限码→[最低角色, 是否需展商绑定]（ACTIVITY_SIGNUP/INTENTION_SUBMIT/CARD_VIEW_SIGNED→观众；CARD_PUBLISH/CARD_EXCHANGE_HANDLE→嘉宾；EXHIBITOR_MANAGE→展商+绑定；STAFF_CHECKIN/STAFF_GIFT_VERIFY→工作人员）。用法：`$this->access()->requireRole(Role::STAFF)` / `$this->access($bound)->requireExhibitorManage()` / `if($this->access()->can(Permission::X))`。
- **越权错误码**：未登录→401「请先登录」；已登录角色不足→403「无权限访问」；展商角色够但未绑定→403「请先绑定展商主体」。
- **同类含公开读+受限写**：`loginRequired()` 是 class 级（置 true 会误锁读）→写动作不靠它，在动作内 `$this->access()->requireRole(...)`（同 CMS HomeConfig.save）。

## 数据访问 / 仓储模式

- **分层**：控制器 `src/app/Api/`（瘦）→ 业务规则 `src/app/Domain/`（纯类，可单测）→ 数据访问 `src/app/Model/`（NotORM/MySQL）。每域一组「Domain 仓储接口 + Model 生产实现 + `tests/Support/InMemory*` 测试替身」。**新增接口方法时生产 Model 与 InMemory 替身必须同步实现**（否则 implements Fatal）。
- **同域读写同表一律在同一仓储扩方法，勿另起仓储**（如 US-050 名片交换写复用 US-048 的 `AudienceCardRepository`；票务集章/礼品/门票同属 `TicketRepository`）。
- **行数据单一形态**：仓储读写的「行」=关联数组、键=列名(snake_case)，数组/JSON 列在契约层**一律 PHP 数组**，JSON 编解码**只在 Model 边界**完成（`encodeRow`/`decodeRow`）。
- ⚠️ **取自增 id 一律按唯一列回查**：`dbs` 全局配 `key=id` 与各表真实 PK（`user_id`/`ticket_type_id` 等）不一致→`insert()` 返回的自增键不可靠。有业务唯一键的表插入后 `where(唯一列)->fetch()['真实PK列']`；**纯流水写入表（无唯一键，如 `hc_intention`/`hc_cooperation_application`）直接 insert 不回查**（API 只需 `{success:true}`）。
- **NotORM upsert**（无 `ON DUPLICATE`）：先 `where(唯一键)->fetch()` 判存在→update / insert，末尾统一回查完整行。
- **NotORM 无 JOIN → 多步 IN 查询装配**：① 查主表收外键 id 数组 → ② `where('fk', $idsArray)`（数组值触发 IN）批量取从表 → ③ 关联表按主键建索引 `$map[id]=row` → ④ 遍历主行嵌套装配（缺失置空数组降级）。**勿用 NotORM 关系遍历（脆弱），不加硬 FK，仅建索引列**。
- **计数**：`signupCounts`/`countUnread` 等迭代 select 主键计数，不依赖 NotORM `count()` 实现差异（`count('*')` 已 smoke 验可用，简单计数可用）。
- **派生不存冗余列**：`register_count`=`COUNT(signup status=1)` 派生；`user_signup_status` 不存列由应用层派生；`view_count` 是存的标量（前台不展示）。

## 迁移（schema story）

- `migrations/` 放 `NNN_动词_对象.sql`（升序执行），表名硬编码前缀 `hc_`。统一 `CREATE TABLE IF NOT EXISTS ... ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`。
- `php migrations/migrate.php`：PDO 连库、自动建 `hc_schema_migrations` 记已应用版本、只跑未应用、`--status` 看状态、无库友好报错 exit 1。
- ⚠️ **DDL 隐式提交坑**（已修勿回退）：MySQL DDL 触发隐式提交→执行后 `inTransaction()` 已 false。migrate.php 用 `if($pdo->inTransaction()){commit/rollBack}` 守卫。幂等靠【文件级 schema_migrations 记录 + 每条 DDL `IF NOT EXISTS`】双保险，事务对 DDL 无意义。
- ⚠️ **MySQL 5.7 不支持 `ADD COLUMN IF NOT EXISTS`**（MariaDB 语法）→ 加列用存储过程查 `information_schema.COLUMNS` 条件化（`DROP PROCEDURE IF EXISTS p; CREATE PROCEDURE p() BEGIN IF NOT EXISTS(...) THEN ALTER TABLE ... ADD COLUMN ...; END IF; END; CALL p(); DROP PROCEDURE ...`，过程名按 story 唯一、体内无需 DELIMITER）。验证一律走 `php migrations/migrate.php`（`mysql.exe < file.sql` 管道会 ERROR 1064），测列级幂等用 `DELETE FROM hc_schema_migrations WHERE version='...'` 后重跑。
- **MySQL 5.7 JSON 列**：不能设 DEFAULT（连 DEFAULT NULL 都报错），可设 NOT NULL。**必填多语言列（title/name/location）用 `JSON NOT NULL`；可空多语言/数组列用 `JSON DEFAULT NULL`**，应用层写 `{zh,en}`/`[]`。`DATETIME DEFAULT CURRENT_TIMESTAMP [ON UPDATE ...]` 可用。可空长文本可用 `VARCHAR(N) DEFAULT NULL`。
- **多语言判定锚点**：前台可翻译业务文本→`JSON {zh,en}`；内部运营录入/标量偏好（员工姓名/部门/工号、lang 语种码、备注）→`VARCHAR`（单语言）。前端 types 字段 `string`→VARCHAR / `LangText`→JSON。
- schema story **不能只看 `php -l`**（.sql 非 PHP）→ 收口须真跑 migrate 验「可执行 + 文件级幂等 + 列级幂等」。本机 MySQL 已在运行（root/root），**复用未重启未 shutdown**（非本 agent 启动的服务不动）。

## Presenter / 序列化

- DB 行→前端契约统一经纯静态 Presenter（`final` + 私有构造 + `toApi`/`toApiList`）：snake_case→camelCase、id `(string)` 化、手机/邮箱过 `App\Common\Util\Mask` **脱敏出参**（展示处后端脱敏，与前端契约一致；明文仅在交换已授权时下发）。
- **可选字段空值不输出该键**（对齐前端 `?:` + truthy 判显隐）。**降维锚点**：前端 types `string`→`Lang::serializeRow` 降维 / `LangText`→`Lang::normalize` 保留 {zh,en}（CMS/活动/票种/通知/场馆保留）。
- 派生字段（cardPublic / badge / meta 文案）经可选参注入同一 presenter，**勿另造 presenter**。日期用 `TicketDateFormatter::range` 等纯静态生成 {zh,en} 文案。

## 多语言 / 校验工具（`App\Common`）

- `I18n\Lang`：`pick($field,$lang)`（回退 lang→zh→任意非空→''）/`normalize`（数组/JSON 串/标量/null 归一为 {zh,en}）/`make`/`serializeRow`（一行多字段批量降维）。
- `Util\Mask::mobile`（前 3+后 4）/`email`（首字符+域名）。`Util\AccountFormat::matches(channel,account)`（mobile 可选+前缀 6~15 位 / email FILTER_VALIDATE_EMAIL）。
- **多语言结构校验**（写接口）：`assertLangTextStructure` 递归按字段名锚点（`LANGTEXT_KEYS` 取自前端 types 的 LangText 字段名）+ 命中即停（不深入 zh/en）。新域按其前端 types 扩 KEYS。
- **纯类内随机/时钟注入 Closure 保测试确定性**：验证码/兑换码生成器、`time()` 时钟都构造注入（默认随机/真实，单测注入固定值），勿类内直接 `random`/`time` 致不可断言。

## 第三方适配层（`App\Common\Adapter`）

- 落点 `src/app/Common/Adapter/`：契约接口 `Contract/`（Live/Ticket/ExhibitorSync/Messaging/Captcha/OAuth/Push/WechatSubscribe/ObjectStorage/AiImport，共 10 个集成），Mock 实现 `Mock/`，统一入口 `ThirdPartyManager`，开关 `FeatureFlags`，返回值 `AdapterResult`(不可变 VO)，日志契约 `AdapterLoggerInterface`（Null/InMemory/PhalApi 三实现）。全部纯类。
- 调用：`DI()->thirdParty->captcha()->verify($token)` 等。Mock 兜底 `degraded` 默认放行/不阻塞主链路（如开发期滑动验证 passed=true、短信返 message_id=mock-*）。AC 行为由 adapter 结果驱动，**勿在 API 内硬编码放行/拒绝**。
- 异常/未映射记日志但**不抛**（如票种供应商码未映射→记 error + 回退默认主题）。

## 各域 API 落点速查（service 命名）

| 域 | Api 落点 | 代表 service |
|---|---|---|
| Auth | `Api/Auth/*` | `App.Auth_Login.login`、`App.Auth_*.send` |
| User | `Api/User/*` | `App.User_Profile.index/update` |
| CMS | `Api/Cms/*` | `App.Cms_HomeConfig.index/module/save`（写动作 access→STAFF） |
| Activity | `Api/Activity/*` | `App.Activity_Schedule.stages/index`、`App.Activity_Managed.index`（负责人门控） |
| Ticket | `Api/Ticket/*` | `App.Ticket_Catalog.types`、`Ticket_MyTicket.mine`、`Ticket_Stamp/Gift.*` |
| Social | `Api/Social/*` | `App.Social_Card.index`、`Social_CardExchange.request/withdraw/respond`、`Social_Intention/Favorite/Message/Badge.*` |
| Invite | `Api/Invite/Invite.php` | `App.Invite_Invite.staffRelation/generate/records` |
| Cooperation | `Api/Cooperation/*` | `App.Cooperation_Entries.index`、`Cooperation_Apply.submit`（统一汇集表 application_type+payload） |
| Venue | `Api/Venue/Config.php` | `App.Venue_Config.index`（多态单表读） |
| Notice | `Api/Notice.php`（扁平） | `App.Notice.index/detail` |
| Admin | `Api/Admin/*` | 登录 RBAC（US-082）+ 各运营写域（US-105~111，读写同表分仓储 + 显式映射注册表 + 异常累计） |

**关键域语义**：
- **活动管理类**：可访问 = **负责人归属**（`hc_activity_owner` 命中）**非角色门控**——`loginRequired()=true` + 归属过滤下沉仓储，非负责人/写场景抛 403、读场景返 null（前端 `ManagedActivity|null` 据 null 渲染门控态）。管理视图**不过滤** `signup_enabled`（可管理已关闭活动）；前台读**过滤** `signup_enabled=1`。
- **名片可见性四态**（`CardService::resolveScope`）：`card_status + publish_status + card_visibility_scope` 归一为 disabled/private/signed_only/public。嘉宾由「公开我的名片」开关主导；private/disabled→404、signed_only+游客→401、public→任意可看。完整联系方式仅交换已授权（`hasActiveContactAccess`）时下发明文。
- **「目录×用户记录派生」**（集章等）：前端有全集目录但 DB 只存用户增量→纯静态 `Default*Config` 提供目录，进度由目录映射用户记录派生，目录外记录不计入集齐。无配置表的运营文案同走 `Default*` 静态兜底（待 CMS 接入换数据源）。
- **防重写入**：「确认发放/核销/领取」靠 service 先查标志 + DB 条件更新 `WHERE id=? AND delivered=0` 兜底竞态（受影响行数判 `!== false && >=1`）。
