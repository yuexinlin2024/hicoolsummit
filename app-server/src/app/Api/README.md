# 接口分组（src/app/Api）

所有 HTTP 接口按业务域分组，目录结构映射 PhalApi 路由命名空间：

| 分组目录 | 命名空间 | service 调用形如 | 职责（对应 PRD） |
|----------|----------|------------------|------------------|
| `Auth/` | `App\Api\Auth\*` | `Auth_Login.signin` | 登录/注册/短信/第三方登录/鉴权 |
| `Cms/` | `App\Api\Cms\*` | `Cms_Home.config` | 首页基础配置 + 三阶段覆盖、各展示模块 |
| `Activity/` | `App\Api\Activity\*` | `Activity_Schedule.list` | 日程、活动详情、报名、嘉宾、议程、活动管理 |
| `Ticket/` | `App\Api\Ticket\*` | `Ticket_My.list` | 票种、门票实例、我的门票、购票引导 |
| `Invite/` | `App\Api\Invite\*` | `Invite_Code.generate` | 内部员工关联、邀请记录、邀请码 |
| `Social/` | `App\Api\Social\*` | `Social_Audience.list` | 观众名片、交流意向、名片交换、联系记录、通知 |
| `Cooperation/` | `App\Api\Cooperation\*` | `Cooperation_Apply.submit` | 成为展商/路演/新产品/赞助商等合作申请 |
| `Venue/` | `App\Api\Venue\*` | `Venue_Nav.detail` | 场馆导航、服务、设施、餐饮、酒店 |
| `Common/` | `App\Api\Common\*` | `Common_Upload.image` | 跨域公共能力：统一文件 / 图片上传（FR-9） |
| `Stats/` | `App\Api\Stats\*` | `Stats_Dashboard.activity` | 运营数据看板只读聚合：活动统计 / 邀请转化（US-113，KPI 走 Social_Kpi） |

## 路由规则（PhalApi）

- 请求参数 `service=Namespace.Api.Action`，缺省命名空间为 `App`（见 `config/app.php`）。
- `Api` 段中的下划线 `_` 映射为子命名空间分隔符：`Auth_Login` → `\App\Api\Auth\Login`。
- 调用 `Auth_Login.signin` → 实例化 `\App\Api\Auth\Login` 并调用其 `signin()` 方法。

## 编写约定

- 每个接口类继承 `App\Common\BaseApi`（统一参数校验、多语言入参、鉴权钩子）。
- 业务方法直接 `return` 数据数组，响应统一由框架封装为 `{ret, data, msg}`。
- 参数边界校验写在 `getRules()`；业务异常 `throw new App\Common\Exception\BizException(...)`。
- 控制器保持瘦：业务规则下沉到 `App\Domain\*`，数据访问下沉到 `App\Model\*`。

健康检查接口示例见 `Health.php`（`service=App.Health.index`）。
