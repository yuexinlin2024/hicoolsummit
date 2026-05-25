# app/ 前端约定（uni-app + Vue3 + TS）

> 蒸馏自 `scripts/ralph/progress.txt`「Codebase Patterns」的 app/ 各小节。各页 1:1 还原取舍原文见该文件。输出 H5 / 微信小程序 / iOS / Android 多端。

## 工程结构与收口

- 工程根 = 输入目录：`main.ts`/`App.vue`/`pages.json`/`manifest.json`/`uni.scss` 均在 `app/` 根。npm 脚本用 `cross-env UNI_INPUT_DIR=.`；`@` 别名 → `app/` 根。
- **收口 = `npm run typecheck`（vue-tsc --noEmit）+ `npm run build:h5` / `build:mp-weixin` 全绿**。⚠️ vue-tsc 不校验构建期解析，必须另跑 build 暴露。sass legacy-js-api / @import 弃用告警非致命可忽略。
- **依赖装版坑**：`@dcloudio/*` 用 npmmirror 已同步的日期版（官方比 mirror 新约 3 天，用最新日期版会 ETARGET）；vue 锁 3.4.21、vite 锁 5.2.8。`.npmrc` 设 registry=npmmirror + `legacy-peer-deps=true`。
- ⚠️ **easycom 构建解析坑**（已修勿回退）：`UNI_INPUT_DIR=.` + 自定义 `@` 别名下，easycom 注入的 import 落成裸路径 `components/Xxx.vue`，Rollup 当 npm 包找不到。修法：`vite.config.ts` `resolve.alias` 增 `components: path.resolve(__dirname,'components')`。typecheck 不暴露，须 `build:h5`。改 `vite.config` 后清 `node_modules/.vite` 再 build。
- ⚠️ **`.vite` 清理边界**：**只在改了 `vite.config` 时**才 `rm -rf node_modules/.vite`；纯加页/组件别清（会删空正在运行的 dev:h5 的 `.vite/deps` → 404 → 整页空白）。误清后 kill 占 5180 的进程重起 dev:h5。

## 设计系统 / 组件 / 样式

- 一切走 token 禁裸值；间距取 4 的倍数、左右边距 16。完整 token 见 `docs/design-system-spec.md`。
- **布局/字号走 `rpx()`**（375 基准），屏宽 >430px 根容器封顶居中。发丝线/1px 边框走 px。⚠️ **`rpx($px)` 入参就是原型设计 px**（`rpx(40)` = 头像 40px），**切勿原型 px ×2 再喂**（曾全量翻倍被打回）；token（`$space-*`/`$fs-*`/`$radius-*`）内部已包 rpx，引用即可勿再包。
- **基础组件全在 `components/`（扁平 .vue），页面只组合不裸写样式**：AppButton（`gradient` opt-in 渐变、按压态 hover-class）/SectionCard/StatusTag/FormField+InlineError/AppImage/Avatar/Skeleton/EmptyState/ErrorState/Toast/Modal/ActionSheet/Tabs/DateTabs(`underline`/`pill`)/FilterChips(`collapsible`/`allowDeselect`)/QrCode/AppNavBar(`variant` brand/plain、`showBack`、`#right` 插槽)。easycom 规则 `^([A-Z][a-zA-Z0-9]+)$`→`@/components/$1.vue`，页面直接 `<AppButton>` 无需 import。
- **动效只用 transform/opacity**；小程序不支持 `<transition>`→Toast/Modal/ActionSheet 用 `v-show` + `.is-visible` class 的 CSS 过渡；可点元素按压态用 `hover-class`（非 `:active`）。
- **三态必备**：列表/详情首屏用骨架屏（非转圈）、空态（图标+引导+CTA）、错误态（可重试）。纯表单页/静态结果页（register-success/gift-verify）**豁免三态**（三态仅约束「列表/详情首屏」）。
- ⚠️ **透明 PNG logo/插画别用 AppImage**（容器底色是灰，透明区透灰）→用原生 `<image mode="aspectFit">` 锁 width+height（rpx 防 CLS）。
- **图标**：自建按需 iconfont 子集（本地 @font-face）+ `Icon.vue` 语义名→class（`NAME_MAP`，换源只改这里）。⚠️ **微信小程序不支持 `<svg>`**，禁止 inline svg / unplugin-icons。多色/CMS 上传图标走 image。详见 `docs/icon-system.md`。
- **逐项多彩配色**（quickNav/身份徽标/票面/印章等原型装饰色无全局 token）：集中为组件 `<style>` 内具名 SCSS 常量 + `&--<type>` 选择器（有意局部取舍，不污染 uni.scss）。若恰为 token 语义色则 `:class="'prefix--'+type"` 映射 token 更优。
- ⚠️ **`:class="\`prefix--${字段}\`"` 的 SCSS `&--xxx` 必须与字段【原值字面量】完全一致**（含复数 s，如 `--tags` 非 `--tag`）——typecheck/build 不报，验证时按原值查询。

## 数据契约 / 服务层 / Mock

- 三层：`types/`(契约，先定) + `services/`(类型化函数) + `mock/`(fixtures)。页面**只调 service 不碰 request/mock**：`import { getScheduleList } from '@/services/activity'`。翻 `VITE_USE_MOCK=false` 接真后端、签名不变。
- 契约从 `@/types`（barrel）引入；多语言字段 `LangText={zh,en}`，取值 `import { pickText } from '@/utils/lang'`。已建域：common/user/activity/ticket/exhibitor/social/notice/cooperation/venue/cms/invite/mine。
- **Mock 机制**：`utils/request.ts` 读 `VITE_USE_MOCK`，开则服务层 mock（150-400ms 延迟 + 可模拟错误），关则走真接口解封装 `{ret,data,msg}`（ret 0/200 成功否则抛 ApiError）。**严禁在 app/ 用 MSW/vite-plugin-mock**（多端不可靠）。
- **边界态切换**走 env `VITE_MOCK_SCENARIO`（normal/empty/error，`_shared.ts` 的 `getMockScenario`/`isScenario`/`failIfErrorScenario`），**不改 service/页面签名**。dev 预览也可走页面 onLoad query（`?scene=`/`?stage=`/`?state=`/`?preview=1`，**放 HASH 段**）。
- **可选字段「缺失」**：契约用 `field?: T`（非 `T|null`），mock 表达缺失用**省略 key**（赋 null 会 TS 报错）；前端「有值才展示」据此判断。
- **静态参考数据**（区号字典/搜索别名/选项常量）落 `app/data/<域>.ts`（非 services/mock，无需 Mock 分流）。
- 新增域：`types/<域>.ts` → barrel `export *` → `mock/<域>.mock.ts`（`clone()` 防 mutate、`maybeFail`/`alwaysFail`）→ `services/<域>.ts` 每函数 `http<T>({url,method,data,mock:()=>xxxMock()})` → `services/index.ts` 命名空间导出。env 新增项同步声明到 `env.d.ts` ImportMetaEnv。

## 页面范式

- 新页落 `pages/<域>/<页>.vue` 并在 `pages.json` `pages[]` 注册；非 tabBar 页用 `navigationStyle:"custom"` 自绘顶栏。⚠️ **改 `pages.json` 任何字段（新增页/改 style）必须重启 dev:h5 才生效**（HMR 不注册新路由）。
- 顶栏统一 `<AppNavBar>`（渐变/白底 variant、iOS 状态栏安全区、内置返回兜底）。tabBar 根页传 `:show-back="false"`，原型右侧无功能的 更多/信息装饰图标**不渲染**。
- **表单错误一律页面内 InlineError 红边**（ref 存 errorMsg + 输入框 `is-error` + `@input` 清错）；**严禁 `uni.showModal`/原生弹窗**。提交**结果**（成功/网络错误）才走 Toast（瞬时轻提示，不冲突 InlineError）。
- 登录链路：页面调 `@/services/user` 的 `login`/`sendCode`，成功 `useUserStore().setToken` 再 `uni.switchTab`（清非 tab 栈）；catch 用 `err instanceof ApiError ? err.message : t('common.networkError')`。
- 固定 UI 文案进 `locale/zh.ts`+`en.ts` 同名 key；业务可翻译文本才走后端 `{zh,en}`+pickText。
- **未就绪跳转优雅降级**：统一 `utils/nav.ts` 的 `navigateToLink(link, comingSoonText)`（navigateTo→失败 switchTab→再失败 showToast「敬请期待」），兼容普通页/tab 页/未建页。第三方（保利威直播·回放/地图导航/分享/支付/扫码/第三方登录）本期统一 comingSoon Toast 降级。
- **端能力降级用条件编译**：`// #ifdef H5` window/document（mailto/window.open/scrollIntoView/原生 file input） `// #ifndef H5` uni API（setClipboardData/downloadFile/openDocument/scanCode）。⚠️ vue-tsc 不处理条件编译、**两分支都类型检查**（dom lib 已在 tsconfig）；两块**并列非 return 接码**（避 unreachable 误判）。
- **跨页选择回传**：被调页 `uni.$emit(EVENT,payload)`+`navigateBack`；调用页 navigateTo 前 `uni.$off(EVENT); uni.$once(EVENT,cb)` + onUnmounted `$off`。事件名常量同放 `data/<域>.ts`。
- **有意偏离原型（已决策）**：原型每页底部的 4 项假底栏（纯脚手架）**不渲染**（非 tab 页加假底栏与原生 tabBar 冲突）；原型 demo 状态切换 chips、无功能装饰图标**不渲染**。原型与文档 `<title>` 矛盾时取语义自洽者。

### Composable 范式
- **列表页**（useSchedule/useAudienceList）：一次拉全量 + 字典，holds loading/loadError/keyword/activeTag，computed 链客户端过滤；三态（Skeleton/ErrorState 可重试/EmptyState 全量空 + 过滤后内联空态）。关键词跨 zh+en：`[name,company?.zh,...].some(s=>s?.toLowerCase().includes(kw))`（`LangText.en` 可选必须 `s?.` 否则 TS18048）。
- **单对象详情页**（useContactCard/useActivityDetail）：拉单条 + 按需字典，loading/loadError 两态（无全量空）+ needLogin/blocked 门控。顺序：`loading → needLogin → loadError → (!data||blocked) → 正常`；**未登录不拉数据**只渲染引导 EmptyState。
- **登录态门控**（§3.8.7）：`const {isLoggedIn}=storeToRefs(useUserStore())`；signed_only 仅登录可见、private/disabled 由 service 排除。
- **tabBar 根页用 `onShow(()=>load())` 重载**（登录态/计数离开期间会变），非 onLoad；onLoad 仅读一次 dev 预览 query。
- **乐观更新**不可变 map 新数组（report markSigned/收藏 toggle/删除移除），失败回滚到操作前快照。
- **多步向导**：单 `step=ref` + `v-show` 切面板（保留各面板 DOM/状态）；进度动画与异步识别 `Promise.all` 并发（动画必跑满）；AI 识别结果=草稿态逐字段 v-model + 逐项删除（未落库草稿即时删不二次确认，区别删持久数据的底部确认弹层）。

## agent-browser 验证（uni-app H5，比 admin 复杂）

- CDP 9222 就绪，dev:h5 在 5180。H5 hash 路由 `http://localhost:5180/#/pages/<域>/<页>`。
- ⚠️ **二进制真实路径**：`D:/Program Files/nodejs/node_global/node_modules/agent-browser/bin/agent-browser-win32-x64.exe`（shim/.cmd 不可执行），无需设 AGENT_BROWSER_HOME。取 ws：`WS_URL=$(curl -s http://localhost:9222/json/version|tr -d '\r\n '|sed 's/.*webSocketDebuggerUrl":"//;s/".*//')`，每条命令 `--cdp "$WS_URL"`。
- ⚠️ **每条命令必须重定向 + 关 stdin**：`agent-browser --cdp "$WS_URL" <cmd> > /tmp/x 2>&1 </dev/null` 再 cat（否则 daemon 占住 stdout 让 Bash 卡死）。
- ⚠️ **uni @tap 的 `<view>` 经 CDP click 不稳**→关键交互用 `eval "document.querySelector('.类名').click()"` 合成 DOM click。
- ⚠️ **uni keep-alive：再 open 同 hash 不重新挂载**（state 残留、改的 JS 不生效）→加载新代码必须**整页全量刷新**：`open "http://localhost:5180/?r=$(date +%s)#/pages/<域>/<页>"`（改 search 段触发 reload；dev 预览 query 仍放 hash 段 `#/...?key=val`）。
- ⚠️ **`eval` 只吃单表达式**（IIFE 报 SyntaxError）→复杂断言用对象字面量 `eval "JSON.stringify({k: ....innerText})"`。Vue `:class/:style` nextTick 异步刷 DOM→**改状态后分两次 call**（先 click 后断言）。
- ⚠️ **给 uni `<input>` 输入要打到内层 `.uni-input-input`**：`document.querySelector('.x input').value='…'; dispatchEvent(new Event('input',{bubbles:true}))`（外壳 `<uni-input>` 上 set 无效）；textarea 同理打 `.x textarea`。读值也查 `.x input`。
- ⚠️ **Toast 选择器分两种时序**：① 自定义 `Toast` 组件 `.toast.is-visible`/`.toast__text`（duration~2000ms）；② `uni.showToast`→`.uni-simple-toast__text`。**瞬时 Toast + 随后跳转**（提交成功页）：点击与首批断言塞**同一条 bash**内 for 循环快速轮询（无 sleep）；**异步触发 Toast**（navigateToLink 降级链）：点击与查 toast **跨两条 call**（第二条进程启动 ~0.5s 给足 fail 链时间）。
- ⚠️ **uni `onPageScroll` 在本 H5 不监听文档滚动**（`uni-page-body.scrollTop` 恒 0）→scroll-spy 改 `// #ifdef H5` `window.addEventListener('scroll',spy,{passive,capture})` + onUnmounted 移除。**`agent-browser scroll` 不派发 JS scroll 事件**→定位后 `eval "window.dispatchEvent(new Event('scroll'))"` 手动派发再读。
- ⚠️ **锚点滚动 H5 最稳** = `document.querySelector('#id').scrollIntoView({block:'start'})`，**必须去掉 `behavior:'smooth'`**（uni-page-body 静默忽略 smooth 不滚）；mp 走 `createSelectorQuery().boundingClientRect + selectViewport().scrollOffset → pageScrollTo`。
- **设登录态**：`eval "localStorage.setItem('token','xxx')"` + 整页全量刷新；测完 `removeItem('token')` 复原勿污染后续验证。
