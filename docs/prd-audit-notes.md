# PRD 完整性审查注记（从 prd.json notes 字段归档）

> 归档日期：2026-05-22　｜　来源：scripts/ralph/prd.json 各 story 的 notes 字段

> 原因：Ralph 的 VALIDATOR 在验证【通过】时会清空 notes、失败时会覆盖为打回原因。
> 这些是历轮 PRD 完整性审查（第 4~7 轮）写在 notes 里的新增/补充说明，归档于此长期保留；
> 归档后已将 prd.json 中这些 story 的 notes 清空（passes/blocked 不变，仍为待做）。

> 配套：scripts/ralph/progress.txt（执行顺序提示中亦有跨域 producer/consumer 依赖说明）。

---

## US-085（priority 102）admin 首页 CMS-内容模块配置

PRD 完整性审查补充(第6轮)：模块清单补入『领票通知横幅』配置(基础配置+阶段覆盖：显示开关/标题/内容/图标/跳转，详见 PRD §4.2.11)，对应 app 渲染 US-116；原 prd.json 与结构化 PRD 遗漏该首页默认模块。

## US-100（priority 88）common API：文件/图片上传服务(适配层 + Mock)

PRD 完整性审查补充：FR-9 要求图片上传生成 CDN URL，原 prd.json 仅在各页面验收项引用上传，无后端上传接口 story。

## US-101（priority 89）notify API：站内通知创建/发送与业务事件触发

PRD 完整性审查补充：US-055 仅读通知、US-097 仅后台 UI，原 prd.json 无通知写/发/触发后端 story；Push/微信订阅消息 通道已于本轮审查补入 US-013 适配层清单。

## US-102（priority 80）social API：商务连接互动埋点与 KPI 数据源(含展商收藏)

PRD 完整性审查补充：US-099/M5 要求商务连接 KPI(名片曝光/发邮件点击/收藏/被转达/有效对接)，但全工程仅 US-099 读取该 KPI、无任何 story 产出曝光与发邮件点击埋点数据；收藏仅 US-049 覆盖嘉宾/观众、展商详情(US-061)底部收藏无后端；schema US-010/US-011 亦无 favorite/interaction_event 表。

## US-103（priority 57）schema：补充 user 个人资料字段(姓名/头像/单位/职务/简介)

PRD 完整性审查补充：US-APP-1102(US-072) 资料字段为 头像/身份/姓名/单位/职务/手机/邮箱/简介，名片/列表(US-051~053)亦展示 姓名/头像/职位公司/简介，但 schema US-005 的 user 表无 姓名/头像/单位/职务/简介 字段，无处存取。其消费方 story(US-020/US-072 等)实现时即依赖之，遇到时应先行落地。

## US-104（priority 65）user API：个人资料读取与更新(含嘉宾名片公开开关)

PRD 完整性审查补充：US-072 个人资料编辑页与 US-020 完善资料页均需提交资料，但 auth API US-017 仅 获取信息+设语言+退出、无更新接口；嘉宾'公开我的名片'开关(US-072/FR-26)亦无自助设置后端(US-093 为后台侧联系能力配置，非用户自助)。依赖 US-103 字段先行。

## US-105（priority 92）config API：分舞台与议程分类管理（CRUD）

PRD 完整性审查补充(第4轮)：US-086 admin 分舞台/议程分类管理仅有前端验收(Typecheck+agent-browser)，schema US-006 已建表、US-074 仅读下拉，全工程无分舞台/议程分类写后端 story。消费方 US-086/074/033/079 实现时即依赖之，应先行或并行落地。

## US-106（priority 93）ticket admin API：票种配置写与异常映射查询

PRD 完整性审查补充(第4轮)：US-087 admin 票种配置仅前端验收；US-038 ticket API 仅读票面与默认映射，全工程无票种/映射写后端 story。消费方 US-087/038 实现时依赖之。

## US-107（priority 94）exhibitor admin API：展商主体/申请审核/账号绑定/活动审核/一键同步（写）

PRD 完整性审查补充(第4轮)：US-088/089/090/091 admin 展商管理仅前端验收；exhibitor API US-058(读)/US-059(展商侧活动CRUD)均不含运营审核/绑定/同步/活动审核写后端。消费方 US-088~091 实现时依赖之；申请来源对齐见 progress.txt §35②。

## US-108（priority 95）cooperation admin API：合作申请处理（审核/分配跟进/状态/日志）

PRD 完整性审查补充(第4轮)：US-092 admin 合作申请管理仅前端验收；US-064 cooperation API 仅 C 端提交，全工程无运营处理写后端。消费方 US-092 实现时依赖之。

## US-109（priority 96）social admin API：交流意向处理池 + 联系能力统一配置

PRD 完整性审查补充(第4轮)：US-093 admin 交流意向处理池仅前端验收；social API US-049 仅 C 端提交意向+收藏，全工程无运营处理与联系能力配置写后端(名片交换处理已在 US-050)。消费方 US-093 实现时依赖之。

## US-110（priority 97）invite admin API：内部员工账号关联写 + 邀请记录全量查询/导出

PRD 完整性审查补充(第4轮)：US-095/096 admin 仅前端验收；invite API US-044(读关联状态)/US-045(我的记录)无运营关联写与全量/导出后端。消费方 US-095/096 实现时依赖之；导出格式取 Open Questions §6。

## US-111（priority 98）venue admin API：场馆配置写（馆区/楼层/底图/点位/图例/排序 + 餐饮/酒店）

PRD 完整性审查补充(第4轮)：US-098 admin 场馆配置仅前端验收；venue API US-068 仅读，全工程无场馆写后端。消费方 US-098 实现时依赖之；图片走 US-100、读取走 US-068。

## US-112（priority 58）schema：补充活动浏览量(PV)存储 + 统计聚合辅助

PRD 完整性审查补充(第5轮)：US-031 要求累计活动浏览量PV、US-073/US-099 要求展示/统计浏览量，但 schema US-006 的 activity 表无 view_count/浏览记录字段，全工程无处存取(grep 确认无 view_count)。沿用 US-103 不改写既有 schema story 的做法，单列补充；被 US-031/US-073/US-113 消费，遇到时应先行落地。

## US-113（priority 90）stats API：运营数据统计聚合(活动统计 + 邀请转化)

PRD 完整性审查补充(第5轮)：US-ADM-009/US-099 数据统计含 活动统计/邀请转化/商务连接KPI 三组、§十 M2/M5 亦要求；prd.json 仅 US-102 覆盖商务连接 KPI，US-073 按负责人过滤、US-110 仅邀请明细，无 admin 级 活动统计+邀请转化 聚合后端。依赖 US-112 PV 存储；消费方 US-099 实现时依赖之。

## US-116（priority 14）app 首页 领票通知横幅模块

PRD 完整性审查补充(第6轮)：原始业务 PRD §3.2.3/§3.2.4 首页模块骨架、§4.2.11 配置字段、§4.3 CMS 接口示例(modules 含 ticketNotify 且带 overrides.sprint)均列『领票通知』为启用模块(§3.2.3 注释仅排除『精彩活动回顾/嘉宾观点』，未排除领票通知)；但结构化 PRD 与 prd.json(US-024~029 首页模块、US-085 admin CMS)整体遗漏，前 5 轮审查未捕获。本轮新增本 app 渲染 story，并在 US-085 admin CMS 模块清单补入领票通知配置；cms API US-022/023 为通用 modules 契约已覆盖，无需新增接口；与 Non-Goals 默认不启用的『精彩活动回顾/嘉宾观点』不同，领票通知为默认启用模块。

## US-117（priority 117）展商布展须知文档配置与下载 + 展位信息查看

PRD 完整性审查补充(第7轮)：原始业务 PRD 四处要求展商可『查看展位信息、下载布展须知』(§5.3.3 展商权益 / §3.10.1 my.html 展商卡 / §5.2 权限矩阵『布展须知下载』/ §6.3 展商参展流程)，但结构化 PRD(US-APP-1101/US-ADM-005)与 prd.json 全程未落地：grep 确认『布展须知』『展位信息』在 prd.json 0 命中，US-071 展商卡仅泛指『展商卡』未列该入口，US-009 schema 与 US-088/US-107 展商后台无该文档字段。沿用 US-116 等既有补充惯例：本 story 定义能力，schema 并入 US-009、后端写并入 US-088/US-107、前台入口落在 US-071，遇到时一并落地，无需为单文档新增独立后端 story。

