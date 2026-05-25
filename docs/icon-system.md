# HICOOL 2026 图标系统规范 v1.0（草案）

> 配套 `docs/design-system-spec.md`。统一图标语言 = **Remix Icon（`ri`）**；两端交付方式不同。
> 关联组件：`app/components/Icon.vue`（语义名 → iconfont class 映射）。

---

## 1. 为什么这样选

**核心约束：微信小程序不支持 `<svg>` 标签。** 因此 `app/`（要跑微信小程序）不能用 inline SVG / `unplugin-icons`(SVG) / Iconify 运行时组件——它们在小程序里不渲染。

| 子工程 | 交付方式 | 渲染原理 |
|--------|---------|---------|
| `app/`（uni-app 四端） | **自建 iconfont 子集** + `Icon.vue` | 字体图标，四端（含微信小程序）均稳；单色、`currentColor` 友好 |
| `app-admin/`（Naive UI 桌面） | **unplugin-icons + `@iconify-json/ri`**（`~icons/ri/xxx`） | Web 端 SVG 组件，按需编译 |

两端同取 **Remix Icon（`ri`）** 源 → 视觉语言一致。Remix 选型理由：覆盖微信/分享/扫码/社交/支付等中国场景字形、线性+填充两套、Apache-2.0、收录于 Iconify（`ri`）便于两端共用一个源。

---

## 2. app/ iconfont 子集生成约定

**原则：按需子集**——只打包实际用到的图标，控制体积；新增图标走「加图标 → 重新生成 → 更新映射」。

### 2.1 图标来源
1. **Remix Icon (`ri`)**：UI chrome 与高频业务图标（见 `Icon.vue` 的 `NAME_MAP`）。
2. **原型自定义/品牌 SVG**：从 `E:\AI\summit_html_codex\*.html`（项目外独立目录）抽取的特有 inline SVG（保 1:1），一并纳入同一套字体。

### 2.2 生成流程（建议工具：fantasticon / iconfont-builder / svgtofont）
```
scripts/icons/svg/        放入选中的 .svg（ri 子集 + 原型自定义）
        → 生成 →
app/static/iconfont/iconfont.css   定义 .ri-xxx / .hc-xxx 字形类与 @font-face
app/static/iconfont/iconfont.woff(2)/.ttf
```
- `@font-face` 的字体文件用**本地路径**（`/static/iconfont/...`），不依赖 iconfont.cn CDN（小程序对远程字体有限制，本地最稳）。
- `iconfont.css` 在 `App.vue` 全局 `@import` 一次。

### 2.3 命名与映射
- 页面/组件**只用语义名**：`<Icon name="search" />`、`<Icon name="homeActive" :size="24" />`。
- 语义名 → 字形 class 的映射集中在 `app/components/Icon.vue` 的 `NAME_MAP`；换图标源/换字形只改这一处，不动业务页面。
- 字形 class 命名：Remix 沿用 `ri-*`，原型自定义用 `hc-*` 前缀区分。

### 2.4 用法
```vue
<Icon name="back" :size="20" />                     <!-- 继承父级文字色 -->
<Icon name="live" :size="16" color="#ef4444" />     <!-- 指定色 -->
<Icon :name="active ? 'homeActive' : 'home'" :size="24" />
```
- `size` 传 px（组件内转 rpx）；不传则随父级 `font-size`。
- `color` 不传则 `currentColor`，便于跟随按钮/标签文字色。

---

## 3. 不进 iconfont 的情况（走 `<image>` / `<AppImage>`）
- **多色图标 / 插画 / Logo**：字体图标只能单色，多色一律用图片。
- **CMS 配置的快捷入口、底部导航图标**：PRD 允许「SVG 代码或上传图片」，运营上传的图标按 URL 用 `<image>` 渲染，不进字体。
- **赞助商 / 合作伙伴 Logo**：用 `AppImage`，配合 PRD 的按端缩放配置。

---

## 4. app-admin/ 用法（同源 Remix）
```ts
// vite.config.ts：unplugin-icons + @iconify-json/ri
import Icons from 'unplugin-icons/vite'
// 组件内
import IconSearch from '~icons/ri/search-line'
// 或配合 Naive UI：<n-icon :component="IconSearch" />
```
- 桌面端无小程序约束，直接用 SVG 组件；图标名与 app/ 的语义映射保持对应，确保两端同款。

---

## 5. 落地checklist（并入 US-001）
- [ ] iconfont 子集生成脚本 + `app/static/iconfont/` 产物，`App.vue` 全局引入 `iconfont.css`
- [ ] `Icon.vue` 组件 + `NAME_MAP` 语义名映射（已起草）
- [ ] 底部 Tab、返回、搜索、筛选、分享、扫码、直播、收藏等高频图标先行纳入子集
- [ ] 多色/上传类图标走 `<image>`/`<AppImage>`，不进字体
- [ ] `app-admin/` 配 unplugin-icons + `@iconify-json/ri`，图标语言与 app/ 一致
