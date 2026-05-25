# HICOOL 2026 前端先行 + Mock 数据策略 v1.0（草案）

> 目标：`app/` 前端可不依赖 `app-server/`，对着 mock 数据独立开发、`npm run dev:h5` 预览；
> 翻一个开关即切真实接口，页面零改动。配套 `docs/design-system-spec.md`、`docs/icon-system.md`。
> Ralph 集成见本文 §7。

---

## 1. 核心原则：在「服务层」做 mock，不在「网络层」做

uni-app 用 `uni.request`（非 `fetch/axios`）。**MSW、vite-plugin-mock 这类拦截网络的方案在多端不可靠**——只在 H5 dev 勉强生效，小程序/App 不走 Vite dev server，拦不到。

✅ 正确：在**数据服务层用 `VITE_USE_MOCK` 开关分流**——开关开 → 返回本地 fixtures；关 → 走真实接口。与后端「adapter + flag + Mock 兜底」同一思路。

> 铁律：`app/` 严禁引入 MSW / vite-plugin-mock 作为多端 mock 方案。

---

## 2. 目录结构（types 即合同）

```
app/
├── types/            各域 TS 模型（关键字段对齐 PRD §1.8.4，多语言 {zh,en}）
│   ├── activity.ts   ├── ticket.ts   ├── exhibitor.ts
│   ├── social.ts     ├── cms.ts      └── user.ts ...
├── services/         每域类型化函数；内部按 USE_MOCK 分流
│   ├── activity.ts   export function getScheduleList(): Promise<ScheduleDay[]>
│   └── ...
├── mock/             各域本地 fixtures（覆盖边界态，见 §4）
│   ├── activity.mock.ts  └── ...
└── utils/request.ts  uni.request 封装 + USE_MOCK 分流 + 统一错误/loading
```

**先定 types 是最高杠杆**：mock 与真接口都满足同一套类型，切换零成本。

---

## 3. 关键实现约定（草案）

**开关**：`.env.development` 写 `VITE_USE_MOCK=true`；代码 `import.meta.env.VITE_USE_MOCK === 'true'`。生产环境置 false。

**request.ts（伪代码）**
```ts
const USE_MOCK = import.meta.env.VITE_USE_MOCK === 'true'

export async function http<T>(opts: { url: string; method?: string; data?: any; mock?: () => Promise<T> }): Promise<T> {
  if (USE_MOCK && opts.mock) {
    await delay(150 + Math.random() * 250)        // 让骨架屏真的有得显示
    return opts.mock()                              // 可在 mock 内按概率 throw 模拟错误
  }
  return new Promise((resolve, reject) => {
    uni.request({ ...opts, success: r => resolve(r.data as T), fail: reject })
  })
}
```

**service（示例）**
```ts
import type { ScheduleDay } from '@/types/activity'
import { scheduleMock } from '@/mock/activity.mock'
export const getScheduleList = (params: ...) =>
  http<ScheduleDay[]>({ url: '/activity/schedule', data: params, mock: () => scheduleMock(params) })
```

页面只调 `getScheduleList()`，不关心数据来源。切真接口 = 把 `VITE_USE_MOCK` 设 false。

---

## 4. Mock 数据要「故意」覆盖边界态（顺便验证质感组件）

不要只造 happy path。主链路 fixtures 必须包含：

| 边界态 | 验证的组件/规则 |
|--------|----------------|
| 空列表 | `EmptyState` 空态 |
| 接口失败（按概率或固定某接口 throw） | 错误态 + 重试 |
| 超长文案 / 中英混排 | 省略与排版 |
| 可选字段缺失（展商 video/website/邮箱 = null） | 「有值才显示」规则 |
| 多张门票 + 不同票种主题色 | `my-ticket` 多票切换 + 票面动态色 |
| 三层状态组合（报名中/已结束 × 直播中/未开始/已结束 × 已报名/未报名） | 日程卡片三态独立 |
| 加载延迟 150–400ms | `Skeleton` 骨架屏 |

列表量大可用 `@faker-js/faker` 批量造；关键屏手写精造。

---

## 5. 优先 mock 的主链路屏（最能暴露数据形状）

1. `home`（CMS 基础配置 + 阶段覆盖：promotion/recruitment/sprint）
2. `schedule`（三层状态 + 前台报名人数 = 活动基数 + 报名数）
3. `activity-detail`（议程/嘉宾/报名观众 + 直播按钮规则）
4. `my-ticket`（多票实例 + 票种主题色）

这四屏跑通，数据模型基本就稳了，其余页照搬模式。

---

## 6. uni-app 注意点

- **图片域名白名单**：mock 占位图，H5 dev 任意 URL 可用；上小程序需本地 `static/` 图或白名单 CDN。
- **运行前需 scaffold `app/` 工程**（package.json/pages.json/main.ts）—— 即 US-001。
- 图标按 `docs/icon-system.md`：iconfont，勿 inline `<svg>`。

---

## 7. Ralph 集成（已落地）

- **US-001** 请求封装层已含 `VITE_USE_MOCK` 开关分流（机制从第一个 story 就存在）。
- **US-114**：前端数据契约与服务层（`types/` + `services/` + request mock 分流）。
- **US-115**：主链路 Mock fixtures（home/schedule/activity-detail/my-ticket，覆盖 §4 边界态）。
- **执行建议**（遵守「不重排已有 priority，追加在末尾」约定）：US-114/115 虽 priority 在末尾，但建议**紧接 US-001 之后先行落地**；之后所有 `app/` 前端页 story 可对着 mock 独立开发并 `dev:h5` 预览，翻 `VITE_USE_MOCK=false` 再接真后端。
- 真后端就绪后，逐域翻开关回归；types 不变则页面无需改动。
