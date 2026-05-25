# HICOOL 2026 峰会 · 全栈单体仓库

面向 HICOOL 创业者峰会的三端应用：C 端参会者 + 移动就地管理（uni-app）、桌面运营后台（Vue3 + Naive UI）、统一后端 API（PHP + PhalApi + MySQL）。三端各自独立工程、各自收口，通过类型化数据契约 + `{zh,en}` 多语言 + `{ret,data,msg}` 响应封装解耦。

> 本文件是**精简索引**（始终加载）。详细约定按需加载 `docs/conventions/*`，逐 US 的完整实测笔记见 `scripts/ralph/progress.txt` 的「Codebase Patterns」段。

## 子工程（三端独立）

| 目录 | 职责 | 技术栈 | 收口命令 | dev |
|---|---|---|---|---|
| `app/` | C 端参会者 + 移动就地管理页 | uni-app + Vue3 + TS + Vite（H5/微信小程序/iOS/Android） | `npm run typecheck` **+** `npm run build:h5` / `build:mp-weixin` 全绿 | `npm run dev:h5` :5180 |
| `app-admin/` | 桌面重运营后台 | Vue3 + Vite + Naive UI 2 + Pinia + vue-router 4 + TS strict | `cd app-admin && npm run typecheck`（`npm run build` 更强） | `npm run dev` :5174 |
| `app-server/` | 统一后端 API | PHP 8.3（本机 8.2.9）+ PhalApi 2.23 + MySQL 5.7 | `php -l` 全绿 **+** `composer test` 退出码 0 | — |

**环境要点**
- npm registry 必须用 `https://registry.npmmirror.com`（本机默认是已废弃的 taobao 源，会失败）。`app/` 钉 vue 3.4.21 / vite 5.2.8 + `legacy-peer-deps`；`app-admin/` 独立 node_modules，用 vue ^3.5.13（生态 peer 要求，**勿改回 3.4**）。
- MySQL：`D:/phpEnv/server/mysql/mysql-5.7`，库 `hicool_summit`，本地 dev 凭据 `root/root`（生产走 env/密管，勿硬编码）。迁移：`DB_PASSWORD=root php migrations/migrate.php`（`--status` 看状态）。
- `composer test` = `php -d error_reporting=24575 ...phpunit`（`-d` 屏蔽 PhalApi 在 autoload 期触发的 PHP8 弃用噪声，否则污染 `{ret,data,msg}`）。

## 黄金法则（违背即返工）

1. **原型即真相**：实现任何 `app/` 页面前，先通读对应原型 HTML（`E:\AI\summit_html_codex\<file>.html`，在项目根**之外**），逐一清点【区块/元素/控件/状态/交互/文案】并 1:1 还原。**布局/元素看原型，业务行为/规则看 PRD**；AC 文本是补充不是替代。`app-admin/` 无原型，按 Naive UI 后台范式新设计。原型 `alert()`/`showToast` 校验一律改为页面内 `InlineError` 红边，**严禁原生弹窗**。
2. **多语言**：可翻译业务文本统一 `{zh,en}` 对象；取值 `pickText`（前端）/ `Lang::pick`（后端）= `field[lang] || field.zh || ''`。固定 UI 文案走本地 i18n 词典，**不进后端**。**降维口径见下表**。
3. **后端统一封装**：业务方法直接 `return $dataArray`，框架封 `{ret,data,msg}`（中文不转义）。业务异常 `throw new BizException($msg, Code::XXX)` 自动捕获→`ret=code`。⚠️ `ret` 码进 **body**，HTTP 恒 200（前端读 `body.ret` 判成功，勿误判为 bug）。
4. **设计系统 token 化**：颜色/间距/字号/圆角/阴影/动效/z-index 只引 token，**禁裸值**；间距取 4 的倍数。主色 `#4f46e5`。三端同源品牌色。详见 `docs/design-system-spec.md`。
5. **第三方走适配层**：保利威/票务/老展商同步/短信邮件/滑动验证/第三方登录/Push/微信订阅 等一律 `adapter 接口 + feature flag + Mock 兜底`，degraded 不阻塞主链路。前端未就绪交互统一 `comingSoon` Toast 降级。
6. **前端先行 + 服务层 Mock**：`types/`(契约) + `services/`(类型化函数) + `mock/`(fixtures)；页面只调 service，翻 `VITE_USE_MOCK=false` 即接真后端、签名不变。详见 `docs/frontend-mock-strategy.md`。
7. **收口即测试门**：纯 Domain/Util 类写单测；API 类 / Model / DI 闭包不写单测，靠真实 MySQL + DI 运行时 smoke 验证（约定如此，勿强行给它们补单测）。

**不可违背的业务规则**（高频踩坑）见 `docs/conventions/business-rules-and-contracts.md` —— 角色优先级、报名人数口径、三层活动状态、名片四态、展商双字段、一账号一展商等。

## 多语言降维口径（最高频混淆）

> 判断锚点固定：**前端 `types` 字段是 `string` → 后端 `Lang::serializeRow` 降维为单语言；是 `LangText`({zh,en}) → 保留 {zh,en} 对象原样返回。**

多数接口降维；**CMS 首页配置 / 活动域 / 票种 / 通知·联系记录 / 场馆**等出参保留 `{zh,en}`（前端 `pickText` 客户端取值）。勿对 CMS/活动误用 `serializeRow`。

## 已知命名冲突（务必区分）

- ⚠️ **`'guest'` 三义**：`Role::GUEST='guest'`=**嘉宾**(speaker, rank 2)；`Identity::GUEST_ROLE`=未登录默认（同字面量）；前端 `RoleCode 'guest'`=嘉宾；原型 `?state=guest`=未登录。**鉴权一律走 `$this->access()`→`PermissionGuard::forIdentity()` 按 userId 区分访客**（`Role::VISITOR='visitor'` rank 0 = 未登录哨兵），勿直接 `new PermissionGuard($effectiveRoleCode)`。
- **`Stage`**：活动域 `Stage`=分舞台；CMS 运营阶段已改名 `OperatingStage`（promotion/recruitment/sprint），勿再用 cms 的 Stage。
- **身份标签集合**以 §5.1.2 标准 8 项为准（创业者/投资机构/政府/大企业/媒体/高校/观众/其他），非原型里含「嘉宾」的旧六项（嘉宾是角色不是身份）。

## 仓库状态

⚠️ **仓库尚未初始化 git**（环境报 not a git repository），全部 ~117 个 story 均未 commit。需版本管理时先 `git init` 并建分支 `ralph/hicool-2026-summit-fullstack`。执行序/阶段划分（前端先行 A→B→C→D）与 PRD 审查轮次记录见 `scripts/ralph/prd.json` 与 `progress.txt`。

## 详细约定（按需加载）

- @docs/conventions/backend-phalapi.md — app-server/ PhalApi 全部约定（DI/响应/异常/迁移/仓储/适配层/各域 API 范式）
- @docs/conventions/frontend-app.md — app/ uni-app 全部约定（工程/页面/组件/样式/agent-browser 验证/各页范式）
- @docs/conventions/frontend-admin.md — app-admin/ Naive UI 全部约定（底座/请求层/权限/组件/各页范式）
- @docs/conventions/business-rules-and-contracts.md — 不可违背业务规则 + 数据契约/服务层约定 + schema 已建表清单
- 设计系统 `docs/design-system-spec.md` · Mock 策略 `docs/frontend-mock-strategy.md` · 图标 `docs/icon-system.md`
