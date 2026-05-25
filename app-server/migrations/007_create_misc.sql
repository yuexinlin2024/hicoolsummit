-- US-011 消息通知 / 合作 / 集章 / 场馆 / CMS 域建表
--   通知(notice) / 联系记录(message) / 合作申请统一主表(cooperation_application) / 合作入口配置(cooperation_entry_config)
--   / 集章记录(stamp_record) / 礼品兑换核验(gift_redeem) / 场馆设施(venue_facility) / 餐饮(venue_dining) / 酒店(venue_hotel)
--   / 首页配置(home_config)
--
-- 约定（沿用 001/002/003/004/005/006 既有风格）：
--   - 统一前缀 hc_；各表以 hc_user.user_id / 本域主键关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     避免跨文件迁移顺序耦合）。
--   - 多语言判断口径（沿用 US-008/US-009/US-010）：前台可翻译业务文本才用 {zh,en} JSON；
--     用户/运营录入的单语言纯文本（提交者姓名/公司/联系人等）、标量、枚举一律 VARCHAR。
--   - MySQL 5.7 的 JSON 列【不可设默认值】：必填多语言/对象/数组列用 `JSON NOT NULL`（由应用层写入），
--     可空者用 `JSON DEFAULT NULL`。
--   - 本期不做 IM/已读未读会话：notice 为 per-user 单条（is_read 行级）；message 为联系记录（非会话式回复）。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

-- ───────────────────────────── 消息通知域 ─────────────────────────────

-- 通知（notification-list US-057 / notification-detail 消费）。per-user 单条，is_read 行级。
--   type 区分颜色与跳转（§3.9.3）：agenda/signup/live/ticket/invite/connect/card_request/system。
--   列表项：未读红点 + 类型标签(tone) + 图标 + 时间 + 可选操作按钮；详情额外：发送主体 sender + 关联信息 related + 补充说明 tip。
CREATE TABLE IF NOT EXISTS `hc_notice` (
  `notice_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '通知主键',
  `user_id`       BIGINT UNSIGNED NOT NULL                COMMENT '通知归属用户 id（关联 hc_user.user_id，per-user 单条）',
  `type`          VARCHAR(16)     NOT NULL DEFAULT 'system' COMMENT '通知类型：agenda/signup/live/ticket/invite/connect/card_request/system（驱动颜色与跳转规则）',
  `title`         JSON            NOT NULL                COMMENT '通知标题 {zh,en}',
  `content`       JSON            NOT NULL                COMMENT '通知内容 {zh,en}',
  `is_read`       TINYINT         NOT NULL DEFAULT 0      COMMENT '是否已读：1=已读/0=未读（行级；进详情更新已读）',
  `link`          VARCHAR(512)    DEFAULT NULL            COMMENT '跳转链接（详情主操作按钮目标，走 navigateToLink 优雅降级；可空）',
  `action_label`  JSON            DEFAULT NULL            COMMENT '操作按钮文案 {zh,en}（缺失则不渲染按钮；可空）',
  `tone`          VARCHAR(16)     DEFAULT NULL            COMMENT '标签语义色：blue/green/gray/orange/red（缺省按 type 默认；名片申请三态用此区分；可空）',
  `icon`          VARCHAR(64)     DEFAULT NULL            COMMENT '图标语义名（Icon NAME_MAP；缺省按 type 默认；可空）',
  `sender`        JSON            DEFAULT NULL            COMMENT '详情发送主体 {zh,en}（如「系统自动提醒」「商务连接系统」；可空）',
  `related`       JSON            DEFAULT NULL            COMMENT '详情关联信息 grid {target,object,status}（各为 {zh,en}；可空）',
  `tip`           JSON            DEFAULT NULL            COMMENT '详情补充说明 tip-box {zh,en}（可空）',
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间（列表按此倒序）',
  `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`notice_id`),
  KEY `idx_user_read` (`user_id`, `is_read`),
  KEY `idx_user_created` (`user_id`, `created_at`),
  KEY `idx_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='通知';

-- 联系记录（message-list US-056 / message-detail 消费；非会话式回复）。
--   owner_user_id = 记录归属/接收方（嘉宾在此承载别人发来的「交换名片申请」并处理）。
--   category：guest=嘉宾 / audience=观众 / card_request=名片申请；card_request 类用 exchange_request_id 关联交换申请、exchange_status 驱动徽标与同意/拒绝。
--   from_name 为人名（单语言 VARCHAR）；from_company/from_title/summary/full_content/source 为可翻译展示文本 {zh,en}。
--   contact 为申请人提交的联系方式 {mobile,email,wechat}（JSON，可空）。
CREATE TABLE IF NOT EXISTS `hc_message` (
  `message_id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '联系记录主键',
  `owner_user_id`       BIGINT UNSIGNED NOT NULL                COMMENT '记录归属/接收方用户 id（关联 hc_user.user_id；嘉宾在此承载收到的名片申请）',
  `category`            VARCHAR(16)     NOT NULL DEFAULT 'audience' COMMENT '记录分类：guest=嘉宾/audience=观众/card_request=名片申请',
  `from_user_id`        BIGINT UNSIGNED DEFAULT NULL            COMMENT '发起方用户 id（关联 hc_user.user_id，可空）',
  `from_name`           VARCHAR(128)    NOT NULL                COMMENT '发起方姓名（人名，单语言）',
  `from_company`        JSON            DEFAULT NULL            COMMENT '发起方公司 {zh,en}（可空）',
  `from_title`          JSON            DEFAULT NULL            COMMENT '发起方职务 {zh,en}（可空）',
  `from_identity_tags`  JSON            DEFAULT NULL            COMMENT '发起方身份标签数组（§5.1.2 字典，应用层写入；可空）',
  `contact_type`        VARCHAR(16)     DEFAULT NULL            COMMENT '联系方式类型展示字段：mobile/email/wechat（§3.9.1；可空）',
  `summary`             JSON            NOT NULL                COMMENT '最新留言摘要 {zh,en}（列表展示）',
  `full_content`        JSON            DEFAULT NULL            COMMENT '完整内容 {zh,en}（详情「申请说明/留言内容」；可空）',
  `source`              JSON            DEFAULT NULL            COMMENT '来源页面 {zh,en}（列表「来源：xxx」/详情「来源页面」；可空）',
  `status`              VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '处理状态：pending=待处理/following=跟进中/done=已处理/closed=已关闭',
  `is_read`             TINYINT         NOT NULL DEFAULT 0      COMMENT '是否已读：1=已读/0=未读',
  `contact`             JSON            DEFAULT NULL            COMMENT '发起方联系方式 {mobile,email,wechat}（详情展示，可空）',
  `exchange_request_id` BIGINT UNSIGNED DEFAULT NULL            COMMENT '关联名片交换申请 id（category=card_request 时关联 hc_card_exchange_request.request_id；可空）',
  `exchange_status`     VARCHAR(16)     DEFAULT NULL            COMMENT '名片交换状态：pending/agreed/rejected/withdrawn（card_request 驱动徽标与同意/拒绝；可空）',
  `resolved_at`         DATETIME        DEFAULT NULL            COMMENT '处理时间（已同意/已拒绝后回写；可空）',
  `handler`             JSON            DEFAULT NULL            COMMENT '处理人 {zh,en}（已处理后展示；可空）',
  `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间（列表按此倒序）',
  `updated_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`message_id`),
  KEY `idx_owner_status` (`owner_user_id`, `status`),
  KEY `idx_owner_created` (`owner_user_id`, `created_at`),
  KEY `idx_category` (`category`),
  KEY `idx_exchange_request` (`exchange_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='联系记录';

-- ───────────────────────────── 合作域 ─────────────────────────────

-- 合作申请统一主表（合作页四类申请汇集：成为展商/项目路演/新产品/赞助商 US-066/067）。
--   ⚠️【与展商域 hc_exhibitor_application 别混】hc_exhibitor_application(US-009)=展商专属申请/审核/绑定记录；
--     本表=合作页四类申请【统一汇集表】，差异化字段挂 content_payload JSON，两表并存各司其职，勿合并。
--   提交入参契约：{applicationType, contentPayload}（前端 CooperationSubmitParams）。
--   contact_* 为从 payload 提取的常用联系字段冗余存（便于后台列表筛选/导出，单语言 VARCHAR；可空）。
CREATE TABLE IF NOT EXISTS `hc_cooperation_application` (
  `application_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '合作申请主键',
  `application_type`   VARCHAR(32)     NOT NULL                COMMENT '申请类型：become_exhibitor/roadshow/product/sponsor',
  `content_payload`    JSON            NOT NULL                COMMENT '差异化表单字段（按 application_type 不同；应用层写入 {字段:值}）',
  `submitter_user_id`  BIGINT UNSIGNED DEFAULT NULL            COMMENT '提交者用户 id（关联 hc_user.user_id，可空；游客以联系方式兜底）',
  `contact_name`       VARCHAR(128)    DEFAULT NULL            COMMENT '联系人姓名（自 payload 冗余，便于后台筛选；可空）',
  `contact_mobile`     VARCHAR(32)     DEFAULT NULL            COMMENT '联系人手机号（自 payload 冗余；可空）',
  `contact_email`      VARCHAR(255)    DEFAULT NULL            COMMENT '联系人邮箱（自 payload 冗余；可空）',
  `audit_status`       VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '审核/跟进状态：pending=待处理/following=跟进中/approved=已通过/rejected=未通过/closed=已关闭',
  `reject_reason`      VARCHAR(512)    DEFAULT NULL            COMMENT '驳回/关闭原因（可空）',
  `follow_remark`      VARCHAR(1000)   DEFAULT NULL            COMMENT '跟进备注（后台运营录入，可空）',
  `processed_at`       DATETIME        DEFAULT NULL            COMMENT '处理时间（审核/跟进后回写；可空）',
  `processed_by`       BIGINT UNSIGNED DEFAULT NULL            COMMENT '处理人用户 id（关联 hc_user.user_id，可空）',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '提交时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`application_id`),
  KEY `idx_type_status` (`application_type`, `audit_status`),
  KEY `idx_submitter` (`submitter_user_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='合作申请统一主表';

-- 合作入口页 4 入口配置（cooperation.html US-065；后台配 显隐/排序/跳转/图标 + {zh,en} 标题/副标题/帮助文案）。
--   entry_key = ApplicationType（become_exhibitor/roadshow/product/sponsor）唯一；subtitle 即前端 CooperationEntry.desc。
CREATE TABLE IF NOT EXISTS `hc_cooperation_entry_config` (
  `entry_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '合作入口配置主键',
  `entry_key`    VARCHAR(32)     NOT NULL                COMMENT '入口键：become_exhibitor/roadshow/product/sponsor（= ApplicationType）',
  `title`        JSON            NOT NULL                COMMENT '入口标题 {zh,en}',
  `subtitle`     JSON            DEFAULT NULL            COMMENT '入口副标题 {zh,en}（即前端 CooperationEntry.desc；可空）',
  `help_text`    JSON            DEFAULT NULL            COMMENT '帮助文案 {zh,en}（可空）',
  `icon`         VARCHAR(64)     DEFAULT NULL            COMMENT '图标语义名（Icon NAME_MAP；可空）',
  `link`         VARCHAR(512)    NOT NULL                COMMENT '跳转链接（对应申请页）',
  `visible`      TINYINT         NOT NULL DEFAULT 1      COMMENT '显示开关：1=显示/0=隐藏',
  `sort_order`   INT             NOT NULL DEFAULT 0      COMMENT '展示排序值（升序，越小越前）',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`entry_id`),
  UNIQUE KEY `uniq_entry_key` (`entry_key`),
  KEY `idx_visible_sort` (`visible`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='合作入口页配置';

-- ───────────────────────────── 集章/礼品域 ─────────────────────────────

-- 展台集章记录（my-stamps US-042 扫码打卡）。每个展台仅可打卡一次 → UNIQUE(user_id, booth_id)。
--   booth_name 为打卡时展台名快照 {zh,en}（便于核验列表展示，避免实时 join；可空，无则按 booth_id 取库）。
CREATE TABLE IF NOT EXISTS `hc_stamp_record` (
  `record_id`    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '集章记录主键',
  `user_id`      BIGINT UNSIGNED NOT NULL                COMMENT '打卡用户 id（关联 hc_user.user_id）',
  `booth_id`     VARCHAR(64)     NOT NULL                COMMENT '展台标识（每展台每用户至多一条）',
  `booth_name`   JSON            DEFAULT NULL            COMMENT '展台名称快照 {zh,en}（核验「打卡记录」列表展示；可空）',
  `stamped_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '打卡时间',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (`record_id`),
  UNIQUE KEY `uniq_user_booth` (`user_id`, `booth_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_stamped_at` (`stamped_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='展台集章记录';

-- 礼品兑换/核验（集齐生成兑换码 my-stamps US-042；工作人员核验发放 gift-verify US-043）。
--   一用户一条 → user_id UNIQUE；redeem_code 唯一供扫描/输入查询。
--   collected_count/total_count 为生成时集章进度快照；delivered + delivered_at/by 防重复发放。
CREATE TABLE IF NOT EXISTS `hc_gift_redeem` (
  `redeem_id`        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '礼品兑换主键',
  `user_id`          BIGINT UNSIGNED NOT NULL                COMMENT '用户 id（关联 hc_user.user_id，一用户一条）',
  `redeem_code`      VARCHAR(64)     NOT NULL                COMMENT '兑换码（集齐生成，供核验扫描/输入查询）',
  `redeem_qr`        VARCHAR(512)    DEFAULT NULL            COMMENT '兑换码二维码内容/图（可空）',
  `collected_count`  INT             NOT NULL DEFAULT 0      COMMENT '生成时已集章数快照',
  `total_count`      INT             NOT NULL DEFAULT 0      COMMENT '生成时应集章总数快照（collected<total 为不足，禁止发放）',
  `status`           VARCHAR(16)     NOT NULL DEFAULT 'generated' COMMENT '状态：generated=已生成兑换码/delivered=已发放礼品',
  `delivered`        TINYINT         NOT NULL DEFAULT 0      COMMENT '是否已发放：1=已发放/0=未发放（防重复发放）',
  `delivered_at`     DATETIME        DEFAULT NULL            COMMENT '发放时间（已发放回写；可空）',
  `delivered_by`     BIGINT UNSIGNED DEFAULT NULL            COMMENT '发放工作人员 user_id（关联 hc_user.user_id，可空）',
  `created_at`       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '兑换码生成时间',
  `updated_at`       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`redeem_id`),
  UNIQUE KEY `uniq_user` (`user_id`),
  UNIQUE KEY `uniq_redeem_code` (`redeem_code`),
  KEY `idx_delivered` (`delivered`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='礼品兑换核验';

-- ───────────────────────────── 场馆域 ─────────────────────────────

-- 场馆设施（venue-nav US-069 地图/设施热点/展馆服务 + venue-service US-070 展馆服务复用）。
--   以 category 判别承载多类配置（honor AC「venue_facility/venue_dining/venue_hotel 三表」）：
--     category='map'     → 场馆地图：name=标题、meta={badge,image,legends}（底图 + 图例筛选栏）。
--     category='marker'  → 地图标记：parent_key=所属 map 的 facility_key、name=标签、meta={kind,icon,color,top,left,width,height}。
--     category='service' → 展馆服务（医疗/失物/会务 medical/lost/contact）：name/description + meta={icon,iconColor}。
--   设施关闭可灰态或不展示 → enabled 控制。
CREATE TABLE IF NOT EXISTS `hc_venue_facility` (
  `facility_id`  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '场馆设施主键',
  `category`     VARCHAR(16)     NOT NULL                COMMENT '类别：map=地图底图/marker=地图标记/service=展馆服务',
  `facility_key` VARCHAR(64)     NOT NULL                COMMENT '业务键（map id / marker type / service type，如 entrance/medical/zone-vc）',
  `parent_key`   VARCHAR(64)     DEFAULT NULL            COMMENT 'marker 所属 map 的 facility_key（category=marker 时用；可空）',
  `name`         JSON            DEFAULT NULL            COMMENT '名称/标签 {zh,en}（map 标题/marker 标签/service 名称；A 区无名 marker 可空）',
  `description`  JSON            DEFAULT NULL            COMMENT '说明 {zh,en}（service desc；可空）',
  `meta`         JSON            DEFAULT NULL            COMMENT '类别专属配置 JSON（map:{badge,image,legends} / marker:{kind,icon,color,top,left,width,height} / service:{icon,iconColor}；可空）',
  `icon`         VARCHAR(64)     DEFAULT NULL            COMMENT 'emoji/语义图标（可空，亦可入 meta）',
  `icon_color`   VARCHAR(32)     DEFAULT NULL            COMMENT '图标底色键（red/yellow/blue…；可空，亦可入 meta）',
  `sort_order`   INT             NOT NULL DEFAULT 0      COMMENT '展示排序值（升序）',
  `enabled`      TINYINT         NOT NULL DEFAULT 1      COMMENT '启用开关：1=启用/0=关闭（关闭可灰态或不展示）',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`facility_id`),
  KEY `idx_category_sort` (`category`, `sort_order`),
  KEY `idx_parent` (`parent_key`),
  KEY `idx_enabled` (`enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='场馆设施/地图/服务';

-- 餐饮点（venue-nav/venue-service US-069/070）。group=inside 馆内 / outside 馆外；open 控制营业状态（关闭可灰态或不展示）。
CREATE TABLE IF NOT EXISTS `hc_venue_dining` (
  `dining_id`    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '餐饮点主键',
  `group_type`   VARCHAR(16)     NOT NULL DEFAULT 'inside' COMMENT '分组：inside=馆内/outside=馆外',
  `name`         JSON            NOT NULL                COMMENT '名称 {zh,en}',
  `meta`         JSON            DEFAULT NULL            COMMENT '元信息 {zh,en}（楼层·时段·电话 / 距离·时段·电话；可空）',
  `icon`         VARCHAR(64)     DEFAULT NULL            COMMENT 'emoji 图标（可空）',
  `icon_color`   VARCHAR(32)     DEFAULT NULL            COMMENT '图标底色键（orange/green/blue；可空）',
  `is_open`      TINYINT         NOT NULL DEFAULT 1      COMMENT '营业状态：1=营业/0=关闭（关闭可灰态或不展示）',
  `sort_order`   INT             NOT NULL DEFAULT 0      COMMENT '展示排序值（升序）',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`dining_id`),
  KEY `idx_group_sort` (`group_type`, `sort_order`),
  KEY `idx_open` (`is_open`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='场馆餐饮点';

-- 周边酒店（venue-nav/venue-service US-069/070）。nav_keyword 为外部地图导航检索关键词（按端适配）。
CREATE TABLE IF NOT EXISTS `hc_venue_hotel` (
  `hotel_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '酒店主键',
  `name`         JSON            NOT NULL                COMMENT '酒店名称 {zh,en}',
  `meta`         JSON            DEFAULT NULL            COMMENT '元信息 {zh,en}（距离·步行/驾车·价位；可空）',
  `address`      JSON            DEFAULT NULL            COMMENT '地址 {zh,en}（可空）',
  `nav_keyword`  VARCHAR(255)    DEFAULT NULL            COMMENT '外部地图导航检索关键词（按端适配；可空）',
  `sort_order`   INT             NOT NULL DEFAULT 0      COMMENT '展示排序值（升序）',
  `enabled`      TINYINT         NOT NULL DEFAULT 1      COMMENT '启用开关：1=显示/0=隐藏',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`hotel_id`),
  KEY `idx_enabled_sort` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='场馆周边酒店';

-- ───────────────────────────── CMS 首页配置域 ─────────────────────────────

-- 首页配置（GET /home/config US-024 消费）。含 stage + 基础配置 + 阶段覆盖 结构 + version。
--   单活动配置（config_key 唯一，默认 'default'）：current_stage=当前生效运营阶段；
--   modules=模块数组（每模块含 base data + overrides[stage] 阶段覆盖，§4.3 骨架顺序）；bottom_nav=底部 4 项导航。
--   lang 为请求参数（服务端按 ?lang 取值降维，不入库）；version 控制前端缓存失效。
CREATE TABLE IF NOT EXISTS `hc_home_config` (
  `config_id`      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '首页配置主键',
  `config_key`     VARCHAR(32)     NOT NULL DEFAULT 'default' COMMENT '配置键（单活动默认 default，唯一）',
  `version`        VARCHAR(64)     NOT NULL DEFAULT '1'    COMMENT '版本号（控制前端缓存失效）',
  `current_stage`  VARCHAR(16)     NOT NULL DEFAULT 'recruitment' COMMENT '当前生效运营阶段：promotion=宣传/recruitment=招募/sprint=冲刺',
  `modules`        JSON            NOT NULL                COMMENT '模块数组（每模块含 type/visible/sortOrder/data 基础配置 + overrides[stage] 阶段覆盖；§4.3 骨架顺序）',
  `bottom_nav`     JSON            NOT NULL                COMMENT '底部导航 4 项（首页/日程/展商/我的；日程 Tab 支持 visible 开关）',
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`config_id`),
  UNIQUE KEY `uniq_config_key` (`config_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='首页配置（基础+阶段覆盖）';
