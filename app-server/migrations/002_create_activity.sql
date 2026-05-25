-- US-006 活动域建表：分舞台 / 议程分类 / 活动 / 嘉宾 / 议程 / 负责人 / 报名
--
-- 约定：
--   - 统一前缀 hc_；各表以 hc_user.user_id 关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     与 001_create_user.sql 既有风格一致，避免跨文件迁移顺序耦合）。
--   - 可翻译文本字段（name/title/location/company/bio/topic/description/intro）以 {zh,en} JSON 存储；
--     MySQL 5.7 的 JSON 列【不可设默认值】，故必填多语言列用 `JSON NOT NULL`（由应用层写入），
--     可空多语言列与数组列（speaker_ids）用 `JSON DEFAULT NULL`，由应用层写入对象/数组（缺失即不展示）。
--   - 【三层状态独立不混用·AC#3】活动维度报名状态 signup_status、直播状态 live_status 为 hc_activity 列；
--     用户报名状态（not_signed/signed/ended）【不存列】，由 hc_activity_signup 报名记录 + 活动 live_status 在应用层派生。
--   - 日期 DATE、起止时间存 'HH:mm' VARCHAR（与前后端契约字符串格式 1:1，前端按字符串比较时序）。
--   - 前台报名人数 = front_base_count + 报名数；报名数由 hc_activity_signup 计数派生（不存冗余计数列）。
--     浏览量(PV) 不在本域，归 US-112 独立 schema。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

-- 分舞台（活动单一归属 1 个；前台筛选 + 后台库中单选）。
CREATE TABLE IF NOT EXISTS `hc_stage` (
  `stage_id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '分舞台主键',
  `name`       JSON            NOT NULL                COMMENT '分舞台名称 {zh,en}',
  `sort_order` INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序，越小越前）',
  `enabled`    TINYINT         NOT NULL DEFAULT 1      COMMENT '是否启用：1=启用，0=停用（停用不进前台筛选）',
  `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`stage_id`),
  KEY `idx_enabled_sort` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='分舞台';

-- 议程分类（议程「库中单选」类型字典：演讲/圆桌/致辞/其他…）。
CREATE TABLE IF NOT EXISTS `hc_agenda_category` (
  `category_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '议程分类主键',
  `name`        JSON            NOT NULL                COMMENT '分类名称 {zh,en}',
  `sort_order`  INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序）',
  `enabled`     TINYINT         NOT NULL DEFAULT 1      COMMENT '是否启用：1=启用，0=停用',
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`category_id`),
  KEY `idx_enabled_sort` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='议程分类';

-- 活动主表（日程/活动详情/活动管理共用）。
CREATE TABLE IF NOT EXISTS `hc_activity` (
  `activity_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '活动主键',
  `title`           JSON            NOT NULL                COMMENT '活动名称 {zh,en}',
  `intro`           JSON            DEFAULT NULL            COMMENT '活动介绍富文本 {zh,en}（可空）',
  `cover_image`     VARCHAR(512)    DEFAULT NULL            COMMENT '封面/头图 URL（可空）',
  `activity_date`   DATE            DEFAULT NULL            COMMENT '活动日期 YYYY-MM-DD',
  `start_time`      VARCHAR(8)      DEFAULT NULL            COMMENT '开始时间 HH:mm',
  `end_time`        VARCHAR(8)      DEFAULT NULL            COMMENT '结束时间 HH:mm',
  `location`        JSON            DEFAULT NULL            COMMENT '活动地点 {zh,en}（可空）',
  `stage_id`        BIGINT UNSIGNED DEFAULT NULL            COMMENT '分舞台 id（单一归属，关联 hc_stage.stage_id）',
  `signup_status`   VARCHAR(16)     NOT NULL DEFAULT 'not_started' COMMENT '活动报名状态：not_started/open/closed/full',
  `live_status`     VARCHAR(16)     NOT NULL DEFAULT 'not_started' COMMENT '直播状态：not_started/living/ended（与报名状态独立不混用）',
  `live_room_id`    VARCHAR(64)     DEFAULT NULL            COMMENT '保利威直播房间号（未配则前台不显示直播）',
  `can_live`        TINYINT         NOT NULL DEFAULT 0      COMMENT '是否可直播：1=是，0=否',
  `replay_enabled`  TINYINT         NOT NULL DEFAULT 0      COMMENT '回放开关：1=开，0=关',
  `replay_url`      VARCHAR(512)    DEFAULT NULL            COMMENT '回放链接（回放开关开启且有链接才显示回放）',
  `front_base_count` INT            NOT NULL DEFAULT 0      COMMENT '活动基数（前台显示报名人数的基底；前台人数 = 基数 + 报名数）',
  `capacity`        INT             NOT NULL DEFAULT 0      COMMENT '报名人数上限（0=不限/未设）',
  `signup_enabled`  TINYINT         NOT NULL DEFAULT 1      COMMENT '活动是否开启（关闭后观众无法查看和报名）：1=开，0=关',
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`activity_id`),
  KEY `idx_stage_id` (`stage_id`),
  KEY `idx_activity_date` (`activity_date`),
  KEY `idx_signup_status` (`signup_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='活动';

-- 嘉宾（归属单个活动；可关联用户账号 user_id 以提供嘉宾名片 / AI 导入建账号）。
CREATE TABLE IF NOT EXISTS `hc_speaker` (
  `speaker_id`    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '嘉宾主键',
  `activity_id`   BIGINT UNSIGNED NOT NULL                COMMENT '所属活动 id（关联 hc_activity.activity_id）',
  `user_id`       BIGINT UNSIGNED DEFAULT NULL            COMMENT '关联用户账号 id（可空，关联 hc_user.user_id）',
  `name`          JSON            NOT NULL                COMMENT '嘉宾姓名 {zh,en}',
  `avatar`        VARCHAR(512)    DEFAULT NULL            COMMENT '头像 URL（可空，无则前台用首字母占位）',
  `company`       JSON            DEFAULT NULL            COMMENT '单位 {zh,en}（可空）',
  `title`         JSON            DEFAULT NULL            COMMENT '职务 {zh,en}（可空）',
  `topic`         JSON            DEFAULT NULL            COMMENT '演讲主题 {zh,en}（可空）',
  `bio`           JSON            DEFAULT NULL            COMMENT '嘉宾简介 {zh,en}（可空）',
  `phone`         VARCHAR(32)     DEFAULT NULL            COMMENT '手机（选填，仅管理可见）',
  `email`         VARCHAR(255)    DEFAULT NULL            COMMENT '邮箱（选填，仅管理可见）',
  `sort_weight`   INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序，越小越前）',
  `is_guest_card` TINYINT         NOT NULL DEFAULT 0      COMMENT '是否提供嘉宾名片入口：1=是，0=否',
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`speaker_id`),
  KEY `idx_activity_sort` (`activity_id`, `sort_weight`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='嘉宾';

-- 议程（归属单个活动；分类库中单选；关联嘉宾以 JSON 数组存 speaker_ids）。
CREATE TABLE IF NOT EXISTS `hc_agenda` (
  `agenda_id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '议程主键',
  `activity_id` BIGINT UNSIGNED NOT NULL                COMMENT '所属活动 id（关联 hc_activity.activity_id）',
  `category_id` BIGINT UNSIGNED DEFAULT NULL            COMMENT '议程分类 id（库中单选，关联 hc_agenda_category.category_id）',
  `title`       JSON            NOT NULL                COMMENT '议程标题 {zh,en}',
  `start_time`  VARCHAR(8)      DEFAULT NULL            COMMENT '开始时间 HH:mm（列表按此升序）',
  `end_time`    VARCHAR(8)      DEFAULT NULL            COMMENT '结束时间 HH:mm（选填）',
  `speaker_ids` JSON            DEFAULT NULL            COMMENT '关联嘉宾 id 数组（多对多，应用层写入 []/数组）',
  `description` JSON            DEFAULT NULL            COMMENT '议程描述 {zh,en}（可空）',
  `bp_url`      VARCHAR(512)    DEFAULT NULL            COMMENT 'BP 文档链接（选填，真实上传走 US-100）',
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`agenda_id`),
  KEY `idx_activity_start` (`activity_id`, `start_time`),
  KEY `idx_category_id` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='活动议程';

-- 活动负责人（活动 ↔ 用户 多对多；负责人可管理/编辑该活动）。
CREATE TABLE IF NOT EXISTS `hc_activity_owner` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
  `activity_id` BIGINT UNSIGNED NOT NULL                COMMENT '活动 id（关联 hc_activity.activity_id）',
  `user_id`     BIGINT UNSIGNED NOT NULL                COMMENT '负责人用户 id（关联 hc_user.user_id）',
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_activity_user` (`activity_id`, `user_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='活动负责人（多对多）';

-- 用户报名（活动 ↔ 用户；前台报名数与签到统计的数据源；一个用户对一活动至多一条有效报名）。
CREATE TABLE IF NOT EXISTS `hc_activity_signup` (
  `signup_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '报名主键',
  `activity_id`   BIGINT UNSIGNED NOT NULL                COMMENT '活动 id（关联 hc_activity.activity_id）',
  `user_id`       BIGINT UNSIGNED NOT NULL                COMMENT '报名用户 id（关联 hc_user.user_id）',
  `name`          VARCHAR(128)    DEFAULT NULL            COMMENT '报名表单姓名（缺省回退账号资料）',
  `phone`         VARCHAR(32)     DEFAULT NULL            COMMENT '报名表单手机号（缺省回退账号资料）',
  `identity_tag`  VARCHAR(32)     DEFAULT NULL            COMMENT '身份标签编码（展示用，不决定权限）',
  `company`       VARCHAR(255)    DEFAULT NULL            COMMENT '报名表单单位（单语，缺省回退账号资料）',
  `title`         VARCHAR(255)    DEFAULT NULL            COMMENT '报名表单职务（单语，缺省回退账号资料）',
  `email`         VARCHAR(255)    DEFAULT NULL            COMMENT '报名表单邮箱（缺省回退账号资料）',
  `status`        TINYINT         NOT NULL DEFAULT 1      COMMENT '报名状态：1=有效，0=已取消',
  `checked_in`    TINYINT         NOT NULL DEFAULT 0      COMMENT '是否签到：1=已签到，0=未签到（签到统计数据源）',
  `checked_in_at` DATETIME        DEFAULT NULL            COMMENT '签到时间（可空）',
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '报名时间',
  `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`signup_id`),
  UNIQUE KEY `uniq_activity_user` (`activity_id`, `user_id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_activity_status` (`activity_id`, `status`),
  KEY `idx_activity_checked` (`activity_id`, `checked_in`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='活动报名';
