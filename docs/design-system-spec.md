# HICOOL 2026 前端设计系统与 UI 质量规范 v1.0

> 适用：`app/`（uni-app 多端）与 `app-admin/`（Naive UI 桌面后台）
> 状态：已定稿（决策 A、B 已拍板）。所有前端页面 story 须遵循本规范第 8 节质感验收清单。
> 关联：`tasks/prd-hicool-2026-summit-fullstack.md`、`scripts/ralph/progress.txt`（Codebase Patterns）

---

## 0. 设计原则
1. **白底为主，品牌色克制**——蓝紫只用于 Hero / 主 CTA / 状态强调；信息区用轻量卡片+分隔，不堆装饰容器。
2. **一切走 token，禁止裸值**——颜色/间距/字号/圆角/阴影/动效只能引用 token，页面禁写 `13px`、`#333`。
3. **1:1 还原是底线，质感在原型之外的层**——动效、状态（loading/empty/error）、像素精度、资源质量是提质感的空间。
4. **四端一致优先于炫技**——动画只用 `transform`/`opacity`，保证小程序/原生不掉帧不走样。

---

## 1. Design Tokens

### 1.1 色彩
```
品牌
  --color-brand-primary    #4f46e5
  --color-brand-secondary  #7c3aed
  --color-brand-accent     #2563eb
  --gradient-brand         linear-gradient(135deg,#4f46e5 0%,#7c3aed 50%,#2563eb 100%)
文本
  --color-text-title       #111827
  --color-text-secondary   #6b7280
  --color-text-tertiary    #9ca3af
  --color-text-inverse     #ffffff
表面/背景
  --color-bg-page          #f3f4f6
  --color-bg-subtle        #f9fafb
  --color-surface          #ffffff
  --color-divider          #e5e7eb
语义
  --color-success #10b981   --color-warning #f59e0b
  --color-error   #ef4444   --color-info    #2563eb
  // 票种色（如 VIP #d4af37）按票种后台配置注入，不写死在 token
```

### 1.2 字体与字阶
```
字体栈  system-ui, -apple-system, 'PingFang SC', 'Helvetica Neue', sans-serif
字阶（size / line-height / weight）
  display  32 / 40 / 700    h1 24 / 32 / 600    h2 20 / 28 / 600
  h3       16 / 24 / 600     body 14 / 22 / 400   caption 12 / 18 / 400
字重  regular 400 / medium 500 / semibold 600 / bold 700
约定  中文 letter-spacing 0；英文数字 0.2px；金额/统计数字 medium+
```

### 1.3 间距（4px 基准栅格）
```
--space-1 4  --space-2 8  --space-3 12  --space-4 16
--space-5 20 --space-6 24 --space-8 32  --space-10 40 --space-12 48
规则：padding/margin/gap 只能取上表值；页面左右安全边距统一 16。
```

### 1.4 圆角 / 阴影 / 层级
```
圆角  --radius-sm 8  --radius-md 12(卡片)  --radius-lg 16  --radius-pill 999  按钮 10–12
阴影  --elev-1 0 2px 12px rgba(0,0,0,.07)   卡片
      --elev-2 0 8px 24px rgba(0,0,0,.12)   弹层/底部 sheet
      --hairline 0.5px solid var(--color-divider)
z-index  base 0 · sticky 10 · header 100 · dropdown 1000 · modal 2000 · toast 3000
```

### 1.5 动效
```
时长  --motion-fast 150ms  --motion-base 250ms  --motion-slow 350ms
缓动  标准 cubic-bezier(.4,0,.2,1)  进入 cubic-bezier(0,0,.2,1)  退出 cubic-bezier(.4,0,1,1)
按压  scale(.98)+opacity .9，120ms —— 所有可点元素必加
约束  仅动 transform / opacity；列表项进场可错峰 30ms stagger
```

### 1.6 布局
```
移动端容器最大宽 390px 居中；左右 padding 16
触控目标最小 44×44；导航栏 52；底部 Tab 60
iOS 安全区  padding-bottom: env(safe-area-inset-bottom)
```

---

## 2. 单位策略（决策 A — 已定：rpx 自适应 + 封顶 + 边框 px）

| 用途 | 单位 | 说明 |
|------|------|------|
| 布局尺寸、间距、字号 | **rpx** | 按 375 设计基准（1px≈2rpx），随手机宽度等比自适应 |
| 大屏封顶 | — | 屏宽 > 430px 时根容器锁最大宽并居中（H5 桌面 / 平板 / PC 小程序不被拉伸，回到 390 居中版式） |
| 发丝线、1px 边框 | **px** | 0.5px 发丝线，保证各端清晰，不受 rpx 取整影响 |
| 关键统计数字/金额 | px（可选） | 大屏避免跳字 |

**实现要求**：token 用 SCSS 函数封装（如 `size(28)` 输出 rpx、`hairline()` 输出 px），单位集中可切换；以后若改 px 固定只改一处，不动页面。落点 `app/uni.scss` + CSS 变量。

---

## 3. 基础组件清单（`app/` US-001 必产出，全站只能组合这些）

| 组件 | 关键规格 |
|------|---------|
| `AppButton` | 变体 primary/secondary/ghost/text；尺寸 lg48/md44/sm36；态 default/active(按压 scale.98)/disabled(降透明)/loading(spinner+禁点) |
| `SectionCard` | 白底 + radius-md + elev-1 + padding-16；可带标题槽 |
| `StatusTag` | 语义变体（报名中/已结束/直播中/待审核…）；色 = 语义色 12% 底 + 实色字 |
| `FormField` + `InlineError` | label+输入+下方错误（页面内提示，禁用浏览器原生弹窗） |
| `AppImage` | 必锁 `aspect-ratio`、懒加载、`object-fit:cover`、占位底 `#f3f4f6`、加载完 fade-in（防 CLS） |
| `Avatar` | 圆形；空值用姓名首字母占位 |
| `Skeleton` | 列表/详情骨架屏（代替转圈 loading） |
| `EmptyState` | 图标+主文案+副文案+可选 CTA |
| `ErrorState` | 文案 + 「重试」按钮 |
| `Toast` / `Modal` / `ActionSheet`(BottomSheet) | elev-2；进退场动效；遮罩关闭可配 |
| `Tabs` / `DateTabs` / `FilterChips` | 选中态用品牌色；切换有过渡 |
| `QRCodePanel` | 二维码+放大+保存（门票/邀请/签到复用） |

---

## 4. 桌面后台 token 共享（决策 B — 已定：共享 token + Naive UI 组件）

- `app-admin/` **复用第 1 节同源品牌 token**（色彩/字阶/间距/圆角），保持与 C 端品牌一致。
- 组件层用 **Naive UI**，通过 `themeOverrides` 注入主色 `#4f46e5`、圆角、字体栈等；不另起一套色板。
- 桌面密度更高：表格行高、表单间距按 Naive UI 默认密度，但颜色/语义色/品牌色全部取共享 token。

---

## 5. 状态规范（专业度最大分水岭）
- **加载**：列表与详情首屏一律骨架屏；按钮内操作用 loading 态，不全屏遮罩。
- **空**：每个列表都有空态（图标+引导+CTA），不留白屏。
- **错误**：接口失败显示可重试错误态，不静默吞掉。
- **图片**：占位底色 → 加载完淡入；失败显默认占位。
- **长列表**：上拉加载更多 + 触底提示；下拉刷新。

## 6. 图片纪律
- 统一锁比例（Hero 16:9、卡片封面 4:3、Logo 按容器）；懒加载；`cover` 裁切。
- Logo 用 PRD 的按端独立缩放配置（移动/小程序/PC），避免赞助商 Logo 大小不一。

## 7. 像素精度与多端
- 发丝线 0.5px；安全区适配；杜绝 CLS（图片/骨架先占位）；点击区 ≥44。
- 动画只用 `transform`/`opacity`；规避小程序不支持的 CSS（部分选择器、`fixed` 行为差异、运行时动态样式）。
- 字体 fallback 各端不同，字体栈显式声明并真机验证。
- **质感验收必须在目标端真机/模拟器看，不能只看 H5 浏览器。**

---

## 8. 质感验收清单（每个前端 UI story 的 Definition of Done）

### 8.1 移动端（`app/`）
- [ ] 无裸值：颜色/间距/字号/圆角/阴影全部引用 token
- [ ] 间距取 4 的倍数，左右边距 16；单位按第 2 节策略（rpx + 边框 px）
- [ ] 含 loading（骨架屏）/ empty / error 三态
- [ ] 图片锁比例 + 懒加载 + 占位，无布局抖动（CLS）
- [ ] 可点元素有按压态；页面/Tab 切换有过渡
- [ ] 表单错误页面内提示，无浏览器原生弹窗
- [ ] 触控目标 ≥44×44；iOS 安全区适配
- [ ] 与对应原型 1:1（结构/状态/视觉 token 一致）
- [ ] 目标端真机/模拟器视觉验证通过

### 8.2 桌面后台（`app-admin/`）
- [ ] 共享品牌 token，Naive UI themeOverrides 注入主色，无裸值
- [ ] 含 loading（骨架/表格 loading）/ 空态 / 错误态
- [ ] 表格分页/排序/筛选交互一致；表单校验在字段内提示
- [ ] 双语字段用 BilingualInput；图片上传有进度与占位
- [ ] 浏览器视觉验证通过

---

## 9. 落地位置
- token & 组件：`app/uni.scss`（全局 SCSS）+ CSS 变量；基础组件 `app/components/`。
- 后台主题：`app-admin/` 的 Naive UI `themeOverrides`（引用共享 token）。
- 规范遵循：`scripts/ralph/progress.txt` 的 Codebase Patterns 已引用本规范；US-001/US-002 已将其列为硬性产出；每个 UI story 验收含「质感达标」项。
