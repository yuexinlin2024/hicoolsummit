# app-admin/ 前端约定（Vue3 + Naive UI 桌面后台）

> 蒸馏自 `scripts/ralph/progress.txt`「Codebase Patterns」的 app-admin/ 各小节。部署 `admin-summit.hc-cup.com`。**无原型，按 Naive UI 后台范式新设计**（业务规则仍以 PRD 为准）。

## 工程与收口

- **独立工程**（自带 package.json/node_modules/vite/tsconfig，与 app/ 完全解耦）。收口 = `cd app-admin && npm run typecheck`（vue-tsc --noEmit）；`npm run build`（typecheck + vite build）作更强验证（验 unplugin-icons 虚拟模块解析）。dev 端口 **5174**（避开 app/ 的 5180）。
- ⚠️ **npm registry 必须 `--registry https://registry.npmmirror.com`**（本机默认废弃的 taobao 源会 fail/超慢）。
- ⚠️ **依赖版本与 app/ 不同**：vue **^3.5.13**（非 app/ 钉的 3.4.21，独立 node_modules 解耦；pinia/vue-router peer 已要求 ^3.5，强钉 3.4 必 ERESOLVE）。配套 vue-tsc ^2.1.10 / naive-ui ^2.40 / vue-i18n ^9.13(legacy:false) / vue-router ^4.4 / pinia ^2.2 / unplugin-icons ^0.19 + @iconify-json/ri / vite 5.2.8 / typescript ~5.4.5。**勿改回 3.4.x**。
- ⚠️ **陷阱**：① 从 `.vue` export type 在 vue-tsc 下易碎→共享类型放独立 `.ts`（如 `@/types/ui`）。② tsconfig include 不含 `vite.config.ts`（避 node/process 类型纠缠），只查 src+env.d.ts。③ unplugin-icons：env.d.ts 加 `/// <reference types="unplugin-icons/types/vue" />` 后 `import X from '~icons/ri/xxx'` 过 typecheck；菜单/下拉图标用 `renderIcon(comp)=()=>h(NIcon,null,{default:()=>h(comp)})`，按钮 `<NIcon :component="X"/>`。④ strict 下模板内联事件 handler 参数显式标类型（`@update:show="(v:boolean)=>..."`）。

## 底座接线（已建，勿各页重复）

- **Naive 全局 Provider**：App.vue `NConfigProvider(:theme-overrides + :locale 跟 app store 语言)` 包 `NLoadingBar>NDialog>NNotification>NMessage Provider`，内层 `NaiveRegister.vue` 在 Provider 上下文调 `useMessage/useDialog/...`→写 `@/utils/naive` 注册表，使**组件外**（请求层/路由守卫）也能 `naive.message?.error()`（可选链安全降级，单实例不用 createDiscreteApi）。`<NGlobalStyle/>` 全局重置。
- **主题**（决策 B）：复用 `src/theme/tokens.ts`+`naive-theme-overrides.ts`（同源品牌色 #4f46e5）注入 Naive；自定义样式**只引 `tokens.css` 的 CSS 变量**（--brand-primary/--text-*/--space-N(4px 栅格)/--radius-*/--shadow-*），禁裸值。Naive 组件色彩全由 themeOverrides 承载。
- **请求层** `src/utils/request.ts`(fetch)：`http<T>({url,method,data,params,loading,silent,mock})`——token 注入（Bearer，从 storage）、401→clearAuth+`router.replace(login)`、解封装 `{ret,data,msg}`(ret 0/200 成功)、错误经 naive.message（silent 静默）、loadingBar 进度。Mock 分流同 app/（`VITE_USE_MOCK=true`+`mock()`→fixture 150-350ms）。持久化 `src/utils/storage.ts`（localStorage 键 `hc_admin_token`/`hc_admin_user`/`hc_admin_locale`/`hc_admin_perms`）。错误文案走 `i18n.global.t(...)`（组件外，request→@/i18n 无循环）。
- **api 层** `src/api/<域>.ts`：页面/store 只调 api 函数，内部 `http<T>`。契约从 `@/types`（barrel common/auth/ui）引入，多语言 `LangText` 用 `pickText`。
- **路由** `src/router`：`createWebHistory(BASE_URL)`；meta 声明在 `src/types/vue-router.d.ts`（requiresAuth/titleKey/permission/menu/menuKey）。业务页挂 `DefaultLayout` children。
- **状态** Pinia `src/stores`：`auth`(token/user/permissions·login/fetchProfile/fetchSession/logout·`isLoggedIn`/`hasPermission`('*'通配)/`hasMenu`/`canAction`)、`app`(sidebarCollapsed/locale)。main.ts `use(pinia)` 先于 router/i18n。
- **i18n**（vue-i18n legacy:false）：UI 固定文案走 `src/i18n/locales/{zh,en}.ts` 的 `t()`；**业务数据双语录入走 `BilingualInput`（v-model LangText，每次发新对象不可变）**，二者别混。组件外切换 `setI18nLocale()`。**用户可见文案一律走 i18n 词典，勿硬编码中文串**。
- **布局** `DefaultLayout.vue`：NLayout has-sider（左 NLayoutSider 可折叠 + NMenu 由 menuMeta 经 `hasPermission` 过滤、顶 Header 折叠开关+语言+用户下拉含登出、内容区 NBreadcrumb 取 route.matched + RouterView）。
- **部署**：vite `base: process.env.VITE_BASE||'/'`；`.env.production` `VITE_API_BASE_URL` 走 CI/CD env 注入（**勿硬编码内网/密钥**）。

## 会话重建 + 权限三态

- ⚠️ **会话重建已在 main.ts 接线，后续页面勿各自重建**：`bootstrap()` 在 `mount()` 前，若 `useAuthStore(pinia).isLoggedIn`（本地有 token）则 `await auth.fetchSession()`（GET /admin/session→重写 user/permissions+持久化）。失败容忍降级（401 由请求层清态跳登录，其余瞬时错误吞掉保留本地快照，绝不因网络抖动登出）。⚠️ 组件外、mount 前用 `useAuthStore(pinia)` **显式传 pinia 实例**。后续页面直接信任 `authStore.permissions`，勿在 onMounted 再调 fetchSession。
- **权限三态读法**：① 组件内菜单/按钮显隐用 store getter `hasMenu(code)`/`canAction('menu.action')`（响应式）；② **路由守卫 beforeEach 直接读 localStorage** `getStoredPermissions().actionCodes` 校验 `meta.permission`(=`<code>.view`)，**不碰 store/pinia**（避免 router→store→api→request→router 循环依赖）——故守卫看持久化快照，与内存态可短暂不同步（登录/fetchSession 同写两边）。
- **新增 admin 页**：routes.ts 的 `MODULE_COMPONENTS: Partial<Record<AdminMenuCode, ComponentLoader>>` 登记本码→真实组件（`moduleChildren` 里 `MODULE_COMPONENTS[code] ?? 占位页`）；菜单/守卫（`meta.permission=<code>.view` 已批量挂好）/面包屑零改。

## 通用业务组件（`src/components` barrel）

页面**只组合不裸写样式**：
- **DataTable**（包 NDataTable·分页/排序/筛选/loading·remote 默认·行 `Record<string,unknown>`·空态 EmptyState）。本地列表用 `:remote="false" :show-pagination="false" row-key-field="id"`；columns 用 `computed<DataTableColumns<...>>`（依赖 locale+权限），render 内 `(row as unknown as 域类型)`；data 传 `items as unknown as Record<string,unknown>[]`（接口无隐式索引签名需 cast）。本地增删/上移下移/sortOrder=i+1 归一用不可变更新。
- **FilterBar**（slot+查询/重置）、**FormDrawer**（NDrawer 新增/编辑·v-model:show+@submit·确定 loading）、**ConfirmDialog**（受控 NModal）或 `composables/useConfirm`（命令式 dialog 返 `Promise<boolean>`）二选一、**StatusTag**（状态→{label,type}，类型 `@/types/ui`）、**BilingualInput**、**ContentSkeleton/EmptyState/ErrorState** 三态。
- **ImageUpload**（NUpload :show-file-list=false + @before-upload 校验 + :custom-request 调 api.uploadImage 得 URL）；校验 `utils/upload.ts validateImageFile`（类型 ∈ png/jpeg/svg+xml/webp、≤5MB）。mock 用 `URL.createObjectURL`。
- **ModuleListEditor**（`views/cms/` + `listEditor.ts`）：schema 驱动的「增删/上移下移/显隐/双语/图片/文本/开关/下拉」列表编辑器（fields `ListFieldDef[]` + v-model `ListItem[]`），内部 DataTable+FormDrawer+useConfirm，**只 emit 列表数组不自带保存**（保存由所属面板统一持久化、sortOrder 归一 i+1）。嵌套用 NCard/NCollapse 包顶层 + 每项内嵌一个实例（id-prefix 带 index 防撞）。
- **ModuleVisibility**（`views/cms/` + `overrideUtils.ts`）：模块开关 + 三阶段勾选式显隐（对位 C 侧 `overrides[stage].visible`，保留既有 data 覆盖不丢）。需字段级 data 覆盖的模块（Hero/领票通知）沿用 HeroPanel 勾选式 `OverrideDraft`（每字段「是否覆盖」勾选 + 覆盖值，保存只编译已勾选字段回 `overrides[stage]={visible?,data?:Partial<T>}`）。

## 数据形态 / Mock 持久化

- **C 侧契约镜像**：admin 各配置域 types 镜像 app/ 端 C 侧 types 子集，保证后台录入形态 = 前台消费契约。
- **api 层 mock 进程内持久化**：模块级 `const store={...}` 模拟持久化，读返深拷贝（`JSON.parse(JSON.stringify)`）隔离引用，保存即不可变替换 + `bumpVersion()`（版本号 `yyyy.MM.dd-N` 控前台缓存失效）。⚠️ navigate（整页刷新）=新 JS 上下文→store 重置初值，验证保存连续性要在同一页会话内。

## Naive 实战坑

- ⚠️ **NDatePicker formatted-value 空串崩溃**：`type="datetime"`+`value-format` 下传 `""` 在 setup 期解析崩溃白屏→computed get/set 把 `""↔null` 互转，绑 `string|null`。
- ⚠️ **NTabs animated 子面板数据加载不要靠 onMounted**（过渡里 mount 钩子不稳→loading 永真卡骨架）→setup 内直接 `void load()`；务必确认 load 真被调用（遗漏触发表现同卡骨架，易误判崩溃）。
- ⚠️ **animated 多面板同存**（已访问面板留 DOM v-show）→断言/点击限定活动面板，或用 header（version 标签）变化间接验证。

## agent-browser 验证（标准 Vue + Naive，比 uni-app 简单）

- **标准原生 DOM**（`<button>/<input>` 有 a11y role）→`snapshot -i` 直接列 textbox/button ref，可直接 `fill @e4 / click @e2`，无 uni 内层坑、无 hash 路由（history 路由 `http://localhost:5174/<path>`）。CDP/二进制同 app/：`AB`/`WS_URL`/每条 `--cdp "$WS_URL" <cmd> >/tmp/ab.out 2>&1 </dev/null` 后 cat。
- ⚠️ **Naive 确认弹窗点确定的 eval 坑**：必须**绑定调用** `[...document.querySelectorAll('.n-dialog .n-button')].find(b=>b.innerText.includes('确定'))?.click()`——勿把 `.click` 提取成裸函数引用（丢 `this`→`Illegal invocation`）。断言用 `.n-tag`/`.n-menu-item-content-header`/`.n-breadcrumb-item`/`.n-statistic`。
- **受守卫页验证走会话重建**：`fill` 不触发 Naive v-model→改 `eval localStorage.setItem('hc_admin_token','x')` 后整页 navigate→bootstrap fetchSession(mock 返 super_admin 全权限)→守卫放行。
- **负向权限测试**：eval 改 `localStorage['hc_admin_perms']` actionCodes 删某 `<code>.view`，再**SPA 内点菜单跳转**（不 reload，否则 bootstrap 重拉满权限）→守卫读 localStorage 即时见删后快照拦截。验完 `storage local clear` 复原。
- **page errors 噪声**：`A listener indicated an asynchronous response... message channel closed`（url:null）= Chrome 扩展信道噪声非应用错误，看 `console`（应仅 `[vite] connecting/connected`）判真错。
