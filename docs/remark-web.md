# 项目说明（Web 端）

> **这是一份给 Claude Code 看的工程约束文档**，不是使用教程。
> 会话开始时请先读完本文档再动手。项目所有编码、结构、命名都应遵循这里的约定。
> 业务范围：面向 Web 浏览器（PC + 移动端 H5）的中英双语应用。

## 0. TL;DR（每次会话开始都要读）

- **技术栈已锁死**：Vue 3 + Vite + TS / PhalApi 2.x（PHP 8.1）/ MariaDB 10 + Redis 7。未经用户同意不得替换
- **项目状态**：会话开始时必须先盘点根目录，识别已有代码与无关文件（见第 1 节），未获授权不得删除、移动任何已有文件
- **国际化边界**：一期仅做"语言"（中英），**不做**多货币 / 多时区 / RTL / 地区合规
- **语言决定权**：前端持有（ADR-006），后端只认 `X-Lang` 请求头
- **API 契约**：统一响应 `{ ret, code, data, msg, traceId }`，`ret=0` 成功，HTTP 状态码只表传输层
- **遇到规范冲突或需要引入新依赖 / 新组件 / 新模式 时，必须先问用户**

## 1. 项目当前状态

本文档不预设项目根目录的路径与现状。**会话开始时，Claude Code 必须**：

1. 执行一次根目录盘点（列出所有一级文件与目录）
2. 对照第 8 章"目录约定"，识别：
   - 已符合约定的部分（`frontend/` / `backend/` / `sql/` 是否存在且可用）
   - 与本项目**无关的历史残留**（未知脚本、旧文档、遗留配置等）
3. 将盘点结果发给用户，询问每一项的处置（保留 / 忽略 / 清理 / 迁移）
4. **未获授权前，不得删除、移动或覆盖任何已有文件**

若根目录为空或仅含本文档，按下列顺序起步，每步完成让用户验收后再继续：

**初始化 git → 起 docker-compose（MariaDB + Redis）→ 后端骨架（PhalApi + ping 接口）→ 前端骨架（Vue 3 + Vite + 语言切换）→ 首个端到端 demo**

## 2. Claude Code 权限配置

配置文件：`.claude/settings.local.json`（若不存在则新建）。建议 `permissions.allow` 至少包含以下 Bash 项，以避免常用命令反复弹权限确认：

```json
"Bash(node:*)", "Bash(npm:*)", "Bash(npx:*)",
"Bash(pnpm:*)", "Bash(yarn:*)",
"Bash(php:*)", "Bash(composer:*)",
"Bash(mysql:*)", "Bash(mariadb:*)", "Bash(redis-cli:*)",
"Bash(docker:*)", "Bash(docker-compose:*)",
"Bash(git:*)"
```

`WebFetch` / `WebSearch` 默认不启用。涉及第三方库 API 不确定时，**明确告知用户**并让其决定是否临时放开；严禁凭记忆编造 API。

## 3. 已定 / 待定清单

**已定（不得擅自改动）**

- 前端：Vue 3 + Vite + TypeScript；UI 库 Element Plus（PC）/ Vant 4（H5），二选一
- 状态管理：Pinia（含持久化插件）；HTTP：Axios（拦截器注入 `X-Lang` / token / trace-id）
- 后端：PhalApi 2.x + PHP 8.1
- 数据库：MariaDB 10（`utf8mb4` + `utf8mb4_unicode_ci`）+ Redis 7
- 默认语言 `zh-CN`，备选 `en-US`；数据库 `lang` 字段为 `varchar(10)`，BCP 47 命名
- API 前缀 `/api/v1/`，统一响应结构见第 6.2 节
- 时间字段一律 `datetime` 存 UTC，不用 `timestamp`

**待定（需要时主动询问用户）**

- 部署环境（本地 / 云厂商 / 私有服务器）
- 域名与 SEO 策略（路径前缀 `/zh` vs 子域名）
- 内容审核 / 合规接入方（境内 vs 境外）
- 支付、短信、存储等第三方服务选型
- 业务模型（用户体系、商品 / 内容结构等）

---

## 4. 架构决策记录（ADR）

| 编号 | 决策 | 理由 | 风险与应对 |
| --- | --- | --- | --- |
| 001 | 前端仅面向 Web 浏览器 | 业务只覆盖 PC + 移动端 H5，不做其他终端 | 若有其他终端需求，单独立项，不复用本仓库 |
| 002 | 前端选 Vue 3 + Vite + TS | 团队熟悉、生态齐全、SSR/SSG 可渐进引入 | 团队需熟悉 TS 严格模式，前期加培训 |
| 003 | 后端暂用 PhalApi 2.x | 项目初期已选定，短期不替换 | 生态与 SSE 薄弱，列入"技术债清单"，达阈值时替换为 Laravel 11 / Hyperf 3 |
| 004 | 数据库 MariaDB 10 + Redis 7 | 轻量成熟，生态齐全，团队熟悉 | 如遇大规模全文检索或向量检索，另接专用组件（Meilisearch / Qdrant），保持主库不变 |
| 005 | 一期国际化只做"语言" | 避免与货币、时区、合规耦合，减小首期交付风险 | 货币/时区/地区合规二期独立规划 |
| 006 | 前端为语言决定权的唯一持有者 | 避免前后端各自推断导致展示与返回不一致 | 后端严格只认 `X-Lang`，不再回退 `Accept-Language` 做业务判定 |

**技术债清单**（持续维护）

- PhalApi → Laravel 11 / Hyperf 3（触发条件：需要 SSE 流式响应、或团队扩张后招人困难）
- 全文检索：量级增长后引入 Meilisearch / Elasticsearch 作为外挂搜索引擎（主库仍为 MariaDB）

## 5. 技术架构

- **前端**：Vue 3 + Vite + TypeScript —— 仅面向 Web 浏览器（PC + 移动端 H5）
- **UI 框架**：**默认二选一**
  - 纯 PC 管理后台：Element Plus
  - 纯移动端 H5：Vant 4
  - 若同仓库承载 PC 站 + 移动站：按路由拆分两个入口独立打包，避免同页混用导致的样式冲突与包体膨胀
- **状态管理**：Pinia（含持久化插件）
- **HTTP**：Axios（通过请求拦截器注入 `X-Lang`、token、trace-id）
- **后端**：PhalApi 2.x（PHP 8.1）—— 详见 ADR-003
- **数据存储**：MariaDB 10（业务数据）+ Redis 7（缓存、分布式锁、限流计数）
- **部署**：Nginx 反向代理，前端静态资源走 CDN

## 6. 国际化方案

### 6.0 边界声明

**一期仅交付"语言"**：UI 文案、API 返回消息、业务字段多语言。

**一期不做**：

- **货币**：不做多币种。商品价格字段仅存一种币种（以业务侧实际币种为准），展示层不做汇率换算
- **时区**：数据库统一存 UTC，前端展示时按浏览器时区格式化；用户级时区偏好二期做
- **地区合规**：ICP 备案、GDPR、Cookie 同意等视目标市场单独设计
- **RTL 布局**：预留 `<html dir>` 切换钩子，但本期不做阿拉伯语等 RTL 语言

默认语言 `zh-CN`，备选 `en-US`，结构上不写死两种（数据库 `lang` 字段为 varchar、语言包目录按 BCP 47 命名）。

### 6.1 前端 i18n（Vue 3 + Vite）

**依赖**

- vue-i18n 9.x（Vue 3 兼容）
- `@intlify/unplugin-vue-i18n`：编译期优化语言包，支持 Tree-Shaking
- dayjs（含 `dayjs/locale/*`）：时间格式化
- `Intl.NumberFormat` / `Intl.DateTimeFormat`：原生数字、日期格式化，按语言传入 locale

**目录结构**

```
src/locale/
├── index.ts          # i18n 实例、默认语言判定、懒加载入口
├── zh-CN.ts          # 默认语言，内联打包到首屏 chunk
└── en-US.ts          # 其他语言，动态 import 按需加载
```

**语言包加载策略**

- 默认语言（zh-CN）内联打包进主 bundle，避免首屏白屏
- 其他语言通过 `import('./en-US.ts')` 动态加载，失败时回退默认语言
- 大型业务模块的长文案可拆分按路由懒加载

**语言识别与持久化（优先级从高到低）**

1. 用户手动切换：`localStorage.lang`
2. 登录后台偏好：登录响应返回 `user.preferredLang`，若与本地不同则覆盖并提示
3. URL 参数 `?lang=en-US`：**仅在首次进入时**用于初始化，之后不再覆盖用户选择
4. 浏览器语言：`navigator.languages[0]`（比 `navigator.language` 更准）
5. 默认 `zh-CN`

**前端是语言决定权的唯一持有者**（ADR-006）：语言切换只发生在前端，切换后才通知后端；后端不从浏览器信息推断，只认 `X-Lang`。

**切换语言的原子动作**

语言切换必须同时完成以下五步，任一失败都要回滚：

1. 更新 Pinia `currentLang`
2. 写入 `localStorage.lang`
3. 更新 `<html lang>` 与 `document.title`
4. 若启用语言前缀路由（`/zh/...`、`/en/...`），`router.replace` 到对应前缀路径
5. 调用后端接口同步用户偏好（登录态下）

**Axios 注入方式**

- **不要**改 `axios.defaults.headers.common['X-Lang']`——在快速切换语言、并发请求场景下会有时序问题
- **正确做法**：请求拦截器中每次从 Pinia 动态读取 `currentLang` 注入

```ts
http.interceptors.request.use(cfg => {
  cfg.headers['X-Lang'] = useI18nStore().currentLang
  return cfg
})
```

**路由与 SEO**

- 面向 SEO 的站点走路径前缀 `/zh/xxx`、`/en/xxx`；管理后台无 SEO 需求可省略
- 子域名方案 `zh.xxx.com` / `en.xxx.com` 仅在多语言运营团队独立时采用
- 页面 meta 输出 `<link rel="alternate" hreflang="...">` 和 `<link rel="canonical">`
- 静态资源（含文字 banner 图等）按 `/static/{lang}/xxx.jpg` 组织，由 CDN 回源

**页面标题**

- 路由 `meta.titleKey` + 全局守卫 `t(meta.titleKey)` 写入 `document.title`
- 切换语言时触发一次守卫重算

**UI 组件国际化**

- Element Plus：`<el-config-provider :locale>` 跟随 `currentLang` 响应式切换
- Vant：`Locale.use()`，切换时重新调用
- 日期/时间：`dayjs.locale(currentLang)`，数据库统一 UTC 存储，展示时按浏览器时区转换
- 数字格式化：`Intl.NumberFormat(currentLang)`
- **货币**：由业务数据显式传入 currency code（如 `Intl.NumberFormat(lang, { style:'currency', currency: item.currency })`），严禁在工具函数里硬编码币种

### 6.2 后端 i18n（PhalApi 2.x）

**语言识别**

- **只认 `X-Lang`**，未携带时回退 `zh-CN`
- 不再读取 `Accept-Language` 做业务判断（由前端统一决策）
- URL 参数 `lang=...` 仅作为调试入口，生产环境中间件忽略
- 识别结果写入 `DI()->request->lang`，全链路可用；日志打印当前 `lang`，便于排障

**语言包目录**

```
src/app/Language/
├── zh-CN/
│   ├── common.php       # 通用提示（成功、失败、参数错误）
│   ├── error.php        # 业务错误码
│   └── module_xxx.php   # 按业务模块拆分
└── en-US/
    └── ...（与 zh-CN 对称）
```

**取文案**

- `\PhalApi\T('error.user.not_found')`
- 占位符：`\PhalApi\T('common.welcome', ['name' => $user->name])`
- 缺 key 时返回 key 本身并记录 WARN 日志，便于 CI 扫描

**API 契约（统一响应）**

```json
{ "ret": 0, "code": "OK", "data": { }, "msg": "操作成功", "traceId": "..." }
```

- **HTTP 状态码只表达传输层**：2xx 成功、4xx 客户端错、5xx 服务端错
- **业务状态码用 `ret`**：`0` 表示业务成功，非 `0` 表示业务失败（即便 HTTP 200）
- `code`：语义错误码字符串（如 `USER_NOT_FOUND`），前端据此覆盖文案，稳定不变
- `msg`：后端兜底文案，跟随当前 `X-Lang`
- `traceId`：每个请求一个，便于跨服务排障；前端由 Axios 生成，后端日志回写

**API 版本策略**

- URL 前缀 `/api/v1/...`；破坏性变更升 v2，旧版本至少保留 **6 个月**
- 新增字段视为兼容变更；字段删除、语义变更、必填改动视为破坏性变更
- 版本生命周期在 README 的"API 生命周期表"中跟踪，接近下线日提前 60 天邮件通知接入方

### 6.3 数据库 i18n（MariaDB 10）

多语言字段采用**副表方案**：避免主表字段膨胀、便于新增语种、利于全文索引。

**主表 `goods`**

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| id | bigint unsigned | 主键 |
| price | decimal(10,2) | 与语言无关的字段 |
| currency | char(3) | ISO 4217，如 CNY / USD |
| status | tinyint | 状态 |
| created_at | datetime | UTC 存储 |

**翻译表 `goods_i18n`**

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| id | bigint unsigned | 主键 |
| goods_id | bigint unsigned | 外键 → goods.id，`ON DELETE CASCADE` |
| lang | varchar(10) | BCP 47 语言标签 |
| name | varchar(200) | |
| description | text | |

- 联合唯一索引 `UNIQUE(goods_id, lang)`
- 查询：`LEFT JOIN goods_i18n ON ... AND lang = :lang`，缺失用 `COALESCE` 回退默认语言
- 模糊搜索：MariaDB FULLTEXT 对中文支持差，达到量级后考虑引入 Meilisearch / ES

**字符集 / 排序**

- 库/表/字段统一 `utf8mb4` + `utf8mb4_unicode_ci`（支持 emoji）
- `my.cnf`：`character-set-server=utf8mb4`、`collation-server=utf8mb4_unicode_ci`、`innodb_default_row_format=dynamic`
- 连接层 `SET NAMES utf8mb4`

**时间字段**

- 一律 `datetime` 存 UTC（应用层转换），**不用 `timestamp`**（受服务器时区影响）
- 展示层由前端按浏览器时区格式化

**后台管理**

- 编辑页按 Tab 展示多语言字段，保存时一次性写入所有语种
- 缺失语种允许为空，读取时由 `COALESCE` 兜底

### 6.4 Redis 缓存策略

**Key 规范（多语言隔离）**

```
goods:detail:{id}:{lang}
article:list:{page}:{lang}
config:site:{lang}
lock:goods:update:{id}
ratelimit:ai:{userId}:{yyyymmdd}
```

- 业务前缀 + 冒号分层，便于 `SCAN` 扫描
- 多语言数据的 key **必须**包含 `{lang}`，防止串语言

**缓存一致性（Cache-Aside）**

- 读：缓存命中返回；未命中查库回写，**设置随机 TTL**（如 `3600 + rand(0, 300)`）防缓存雪崩
- 写：**先更新数据库，再删除缓存**（非更新缓存）
- 删除缓存失败时进入重试队列（消息队列兜底），避免长期不一致
- 多语言字段更新时，删除所有语种的缓存（按 `SCAN` 前缀或维护 key 列表）

**防击穿 / 穿透**

- 热点 key 写操作加分布式锁 `lock:xxx`，`SET NX EX`，锁超时时间 > 最长业务耗时
- 不存在的 id 查询结果也缓存（值为空对象，短 TTL 60s），防穿透
- 极端热点走**本地缓存**（内存 LRU）+ Redis 二级，减少 Redis 压力

**操作规范**

- 生产禁用 `KEYS`，统一用 `SCAN` 迭代
- 大 key（>10KB）拆分，避免阻塞
- 批量操作用 Pipeline 或 Lua 脚本保证原子性

### 6.5 联调约定

- 请求头：`X-Lang`（语言）、`Authorization`（token）、`X-Trace-Id`（链路 ID）
- 响应头：`Content-Language`（回写当前语言，方便排障）
- 错误码表：后端维护权威版本，前端镜像一份；**前端优先本地文案，后端 `msg` 作兜底**
- 新增错误码走 PR 双方 review，避免前后端各自新增导致遗漏

## 7. 非功能性需求

### 7.1 安全（仅列项目特有决策，其余按 OWASP 默认做法）

- **登录态**：Access Token 15 分钟 + Refresh Token 存 HttpOnly Cookie
- **敏感接口**（支付、改密、导出）：强制二次验证 / 验证码
- **日志脱敏**：手机号、身份证、银行卡号落库前打码
- **CSRF**：走 SameSite Cookie + Token 双重校验
- **`v-html` 使用**：必须配合 DOMPurify 白名单清洗

### 7.2 性能目标

- 前端：首屏 LCP < 2.5s，单路由 JS 包 < 300KB（gzip）；大图懒加载 + WebP/AVIF
- 后端：P95 响应 < 500ms，慢查询阈值 200ms（触发告警）
- 热点接口缓存命中率 > 80%
- 静态资源走 CDN，开启 Brotli 压缩

### 7.3 可观测性

- **日志**：JSON 格式，按 `traceId` 串联全链路
- **指标**：QPS、P50/P95/P99、错误率、缓存命中率、DB 连接池使用率
- **告警**：5xx 突增、慢查询激增、Redis 内存水位、磁盘水位
- **埋点命名**：英文 snake_case（如 `click_buy_button`），文案翻译交展示层处理

### 7.4 配置与密钥

- 分层：`config.default.php` → `config.{env}.php` → `.env`（环境变量优先级最高）
- 密钥（数据库密码、API Key、第三方 Token）**不入库不进 Git**，统一环境变量读取
- 生产密钥走 KMS / Vault，容器启动时注入
- 本地开发用 `.env.local`，必须进 `.gitignore`


## 8. 目录约定

> 以下是**目标结构**。落地时以根目录盘点结果（见第 1 节）为准，缺失部分按此结构新建。

```
project-root/
├── frontend/              # Vue 3 + Vite 源码
│   ├── src/
│   │   ├── api/           # 接口定义（按模块拆分）
│   │   ├── components/    # 通用组件
│   │   ├── locale/        # 语言包
│   │   ├── router/        # 路由，含 /zh、/en 前缀
│   │   ├── stores/        # Pinia
│   │   ├── utils/         # Axios 封装、格式化工具
│   │   └── views/         # 页面
│   ├── tests/             # 单元测试 + e2e
│   └── vite.config.ts
├── backend/               # PhalApi 源码
│   ├── src/app/
│   │   ├── Api/           # 接口层
│   │   ├── Domain/        # 业务逻辑
│   │   ├── Model/         # 数据层
│   │   ├── Language/      # 语言包
│   │   └── Middleware/    # 中间件（含语言识别）
│   └── tests/
├── sql/                   # 建表与迁移脚本（按版本号命名）
├── docs/                  # 架构文档、ADR、API 文档
└── remark-web.md          # 本说明
```

## 9. 开发与测试注意事项

- **字段评估**：新增业务字段时判断是否需要多语言，需要则同步建翻译表
- **语言包一致性**：新增文案时 zh-CN、en-US 同步补齐；CI 增加缺 key / 冗余 key 校验
- **联调验证**：切换 `X-Lang` 验证两套返回，重点关注错误提示、时间格式、列表排序
- **响应式测试**：覆盖 1920 / 1440 / 1280 / 768 / 414 / 375 六档宽度
- **浏览器兼容**：Chrome/Edge 最近 2 个大版本、Safari 15+、Firefox ESR 115+；不再兼容 IE
- **SEO 验证**：各语言页面 `<title>`、`<meta description>`、`hreflang`、`canonical` 随语言正确切换
- **可访问性**：关键路径过一遍 Lighthouse Accessibility，分数不低于 90
- **无硬编码中文**：CI 脚本扫描源码中的中文字符串（除注释），强制走 `t('...')`

## 10. 二期规划预留（不在当前范围）

| 主题 | 触发条件 | 方案草图 |
| --- | --- | --- |
| AI 能力接入 | 产品确认上线对话 / RAG | 外挂向量库（Qdrant / Milvus）；后端如需 SSE 流式响应则升级 Hyperf，主库仍为 MariaDB |
| 全文检索升级 | 商品 / 文章量级超过百万，FULLTEXT 扛不住 | 引入 Meilisearch 或 Elasticsearch，做异步索引同步 |
| 多货币 | 商品跨境销售 | 引入汇率服务 + `price_currency` 字段，展示层换算 |
| 多时区 | 用户分布跨时区 | 用户表加 `timezone` 字段，展示层按偏好转换 |
| RTL 语言 | 目标市场包含中东 | 切换 `<html dir>`，主题增加 RTL 镜像样式 |

## 11. 给 Claude Code 的工作约定

本节是执行层约束，编码 / 答复时必须遵守：

- **先读本文档再动手**。每次会话开始复述 TL;DR 要点再开工，确认理解一致
- **变更前列步骤**。超过 2 个文件的改动，先给出"改哪些文件 / 为什么 / 影响面"，等用户确认
- **逐文件解释**。每写入 / 修改一个文件，说明这一步做了什么、为什么这么做
- **不擅自引入依赖**。增加 npm / Composer 包、新中间件、新数据库组件前，先问
- **不擅自删除文件**。特别是根目录下 `docs/`、`scripts/`、`tasks/`、`cdp.lnk`
- **i18n 一致性**：新增任何文案必须**同时**写入 `zh-CN` 与 `en-US` 语言包，严禁硬编码中文
- **无断言式调用**：不确定 PhalApi / vue-i18n / MariaDB 的某个 API 时，**明确告知"未确认"**，让用户决定是否联网查证，不要凭记忆编造
- **提交节奏**：每完成一个可验收的小步骤建议 `git commit`，并给出 commit message 草稿
- **与规范冲突**：发现本文档与现状 / 用户指令冲突时，**停下来问**，不要自行偏离

