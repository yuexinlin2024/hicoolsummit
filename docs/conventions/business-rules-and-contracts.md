# 业务规则 + 数据契约 + Schema

> 蒸馏自 `scripts/ralph/progress.txt`「Codebase Patterns」。这是跨三端共享的**业务真相**，与具体语言/框架无关。

## 不可违背的业务规则（高频踩坑）

1. **角色优先级**：工作人员 > 展商 > 嘉宾 > 观众。单一 `effective_role_code` 不叠加，高阶继承低阶基础权限。（角色解析/权限矩阵见 `backend-phalapi.md`）
2. **前台报名人数 = 活动基数(`front_base_count`) + 报名数**。浏览量(`view_count`)仅记录、**前台不展示**（FR-12）。⚠️ 原始 PRD §3.3.1 曾写「基数+浏览量+报名数」，已**有意修订**为不计浏览量。
3. **活动三层状态独立、字段不混用**：`signup_status`（报名）/ `user_signup_status`（用户维度，派生不存列）/ `live_status`（直播流）。
   - `user_signup_status` 派生：未报名→`not_signed`；已报名且 `live_status==ended`→`ended`；已报名未结束→`signed`（游客一律 not_signed）。**关键不变式：`ended` 必须蕴含「已报名」**（已结束但未报名仍 not_signed），否则「我的日程」会误纳未报名的已结束活动。
4. **直播按钮规则**：未结束 + 配房间号 + 可直播→直播；已结束→不显示直播；回放开关 + 回放入口→回放；未配→不显示。
5. **报名主流程**：已购票当前页提示成功并加入我的日程，**不强跳成功页**；`register-success.html` 仅兼容备用。
6. **展商前台展示 = 审核通过(`audit_status=approved`) AND 前台发布开启(`publish_status=1`)**（双字段独立）；详情可选字段有值则展示无值则隐藏。
7. **一账号绑定一展商主体**，不跨主体、不转移（`hc_exhibitor.bound_user_id` UNIQUE）。
8. **名片社交**：仅**嘉宾**可「公开我的名片」+ 被申请交换名片；同意后申请人长期可见完整联系方式。本期**不做** IM/好友/在线/已读未读/群聊。
9. **观众邀请入口**仅对后台已账号关联的内部员工显示；**二维码内容 = 邀请链接**。
10. **多票按门票实例逐张展示不以票种去重**；票面按持有票种后台配置渲染，不写死。

## 三个独立的「我的日程」开关（勿混用）

- §3.3.1 日程 **Tab** 开关 → `useHomeConfig().scheduleTabVisible`（从 bottomNav 派生）。
- §3.3.2 我的日程 **页面**可达 → `getMySchedule().visible`（主接口 payload 携带，关闭渲染未开放态）。
- §3.3.2 我的日程 **入口**显隐 → `getMineOverview().myScheduleEntryVisible`（关闭不渲染入口）。
- ⚠️ uni-app 原生 tabBar 不支持隐藏单个 item（只能整条 hideTabBar）→「日程 Tab 后台开关」落到配置/消费层（页面按 flag 渲染受控态），硬性逐项隐藏留作后续 custom-tabbar 迁移。

## 数据契约 / 多语言

- 契约即合同：`types/`(先定) → mock 与真接口都满足同一类型。多语言字段一律 `LangText={zh,en}`，取值 `pickText`（前端）/ `Lang::pick`（后端）。
- **降维口径**（最高频混淆）：判断锚点 = 前端 types 字段 `string`→后端 `Lang::serializeRow` 降维 / `LangText`→保留 {zh,en}。多数接口降维；**CMS 首页配置 / 活动域 / 票种 / 通知·联系记录 / 场馆**保留 {zh,en}（前端 pickText 客户端取值）。
- **后端为 AC 完整性做超集、前端按需暴露**：前端契约缺字段不等于后端不实现——以可选字段 `field?:T` 向后兼容扩 types（typecheck 仍绿）；后端按 AC 实现完整能力（如 email 更新、card-exchange withdraw、helpText、allowMessage），前端不发送即不触发。
- **命名冲突**（见根 CLAUDE.md）：`'guest'` 三义、活动域 `Stage`(分舞台) vs CMS `OperatingStage`(运营阶段)、身份标签集合取 §5.1.2 标准 8 项（非原型含「嘉宾」的旧六项）。
- 已固化进契约的规则：活动三层状态独立字段 + `frontSignupCount()`(基数+报名数，在 types/activity.ts)；名片四态 `CardVisibilityScope`(public/signed_only/private/disabled)；票按实例 `TicketInstance`(themeColors 可空→默认兜底)；展商前台 = approved && publishStatus；US-117 `setupGuideDoc` 在 exhibitor 契约。

## Schema 已建表清单（MySQL 5.7，前缀 `hc_`）

> 表名硬编码 `hc_`；多语言列 `JSON`（必填 NOT NULL / 可空 DEFAULT NULL），单语言/录入/标量用 VARCHAR。不加硬 FK，仅建索引列关联。`user_id`=各域统一外键关联键，`mobile`=跨端识别唯一键。

- **用户** `hc_user`（user_id PK 自增 / mobile 唯一；+ real_name/avatar_url/organization/position/bio 资料列）。
- **活动域**：`hc_stage`(分舞台)/`hc_agenda_category`(议程分类)=全局字典(enabled+sort_order)；`hc_activity`(stage_id/front_base_count/live_room_id/replay_*/signup_status/live_status/capacity/signup_enabled/`view_count` 累计 PV 标量)；`hc_speaker`(activity_id 归属 + 可空 user_id)；`hc_agenda`(category_id + speaker_ids JSON 数组)；`hc_activity_owner`(负责人多对多 uniq(activity_id,user_id))；`hc_activity_signup`(报名 uniq(activity_id,user_id) + checked_in 签到源)。
- **票务域**：`hc_ticket_type`(name JSON NOT NULL / description（**非 `desc` 保留字**）/benefit/theme_colors JSON 可空 / price DECIMAL / supplier_ticket_code / default_role_code / sort_order / enabled) → `hc_ticket_instance`(ticket_no 唯一 / status valid/used/expired/void) → `hc_user_ticket_relation`(一账号多票 user_id 非唯一 / 一实例至多一账号 ticket_instance_id UNIQUE / bind_status)。
- **邀请域**：`hc_staff_account_relation`(mobile 过渡键 UNIQUE / user_id 最终回写 UNIQUE / status / staff_name·department·staff_no VARCHAR 单语言)；`hc_invite_record`(invite_code UNIQUE / inviter_user_id / 归因字段冗余存快照 / visit_status not_visited·visited·registered / created_at·success_at / remark VARCHAR)。
- **展商域**：`hc_exhibitor`(source_exhibitor_id UNIQUE 同步源 / audit_status + publish_status **双字段独立** / bound_user_id UNIQUE 唯一绑定 / name JSON NOT NULL / setup_guide_doc 布展须知 / qr_code / benefit_list JSON 可空)；`hc_exhibitor_activity`(exhibitor_id 归属不可转移 / start_at·end_at DATETIME 全量串 / audit_status + enabled 双字段派生前台状态)；`hc_product`；`hc_exhibitor_application`(展商专属申请/审核/绑定 / 联系人字段 VARCHAR / audit_status + reject_reason)。
- **合作域**：`hc_cooperation_entry_config`(入口显隐/排序/zh-en 文案)；`hc_cooperation_application`(四类申请**统一汇集表** application_type + content_payload JSON / 同一用户可多次提交不去重)。⚠️ 与展商专属 `hc_exhibitor_application` **别混**，两表并存各司其职。
- **社交域**：`hc_audience_card`(card_status/publish_status/card_visibility_scope/allow_* 控制位)；`hc_intention`(交流意向流水)；`hc_favorite`(toggle status 软删 / uniq(user_id,target_type,target_id)，target_type user/exhibitor)；`hc_card_exchange_request`(状态机 pending/agreed/rejected/withdrawn)；`hc_contact_access`(uniq(speaker_user_id,viewer_user_id) / status active·revoked，授权后下发明文联系方式)；`hc_interaction_event`(商务连接互动埋点流水 card_exposure/email_click/favorite·unfavorite，KPI 收藏数仍以 hc_favorite status=1 为准、事件仅审计)。
- **CMS**：`hc_home_config`(config_key UNIQUE / modules·bottom_nav JSON，单活动 singleton + DefaultHomeConfig 三层兜底)。
- **通知/联系记录**：`hc_notice`(per-user 行 / is_read 行级)；`hc_message`(owner_user_id / category 含 card_request 嘉宾收到的交换申请 / status)。
- **场馆域**：`hc_venue_facility`(多态单表 category=map/marker/service / meta 结构化 JSON / marker.parent_key 归属母图)；`hc_venue_dining`(无 enabled，is_open 走灰态非过滤 / meta 是 {zh,en} 文本)；`hc_venue_hotel`。⚠️ facility 的 `meta` 是结构化 JSON、dining/hotel 的 `meta` 是 {zh,en} 文本——**同名列双语义勿混**。

## 执行序 / 范围（Ralph 过程，非编码约定）

- 已重排为**前端先行**（A 工程壳/契约/mock → B app/ 全部前端页对着 mock 独立开发 → C 后端各域 API → D app-admin 写后端 + 各页面）。`ralph.py` 按 prd.json **数组顺序**取下一个待办 story。
- 接真后端：各域就绪后翻该域 `VITE_USE_MOCK=false` 即接真（types 不变则页面零改动，无独立「联调」story）。
- 详细阶段划分、PRD 完整性审查轮次（第 6~9 轮）、有意决策/Open Questions 记录见 `scripts/ralph/prd.json` 与 `progress.txt` —— 属过程历史，不在本约定文件复述。
