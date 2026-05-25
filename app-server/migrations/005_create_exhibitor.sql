-- US-009 展商域建表：展商主体 / 展商现场活动 / 展品 / 成为展商申请
--
-- 约定（沿用 001/002/003/004 既有风格）：
--   - 统一前缀 hc_；各表以 hc_user.user_id / 本域主键关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     避免跨文件迁移顺序耦合）。
--   - 可翻译文本字段（name/intro/title/summary/venue_name/location/description 等）以 {zh,en} JSON 存储；
--     MySQL 5.7 的 JSON 列【不可设默认值】，故必填多语言列用 `JSON NOT NULL`（由应用层写入），
--     可空多语言列、数组列、对象列（benefit_list/qr_code/gallery_images/setup_guide_doc）用 `JSON DEFAULT NULL`。
--   - 【审核 + 发布双字段·AC】展商与展商活动均拆 audit_status（审核）与 publish_status/enabled（发布开关）两字段：
--     前台可见 = 审核通过 AND 发布开启；两字段独立，审核通过后仍可手动下架。
--   - source_exhibitor_id 为老展商系统同步源 ID（US-064 一键同步映射，处理空值/状态转换；可空，有则按其去重/更新）。
--   - bound_user_id 为「用户账号 ↔ 展商主体」唯一绑定（成为展商申请通过后回写；展商权限校验依赖此绑定）。
--   - 展商申请表单字段（联系人/公司/职位/意向面积/业务方向/留言）为用户录入【单语言】纯文本 → VARCHAR 而非 {zh,en} JSON
--     （非前台可翻译业务文本，沿用 US-008 的多语言判断口径）。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

-- 展商主体（展商列表 US-060 / 展商详情 US-061 / 展商活动管理 US-062 消费；前台展示 = audit_status=approved AND publish_status=1）。
CREATE TABLE IF NOT EXISTS `hc_exhibitor` (
  `exhibitor_id`        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '展商主键',
  `source_exhibitor_id` VARCHAR(64)     DEFAULT NULL            COMMENT '老展商系统同步源 ID（US-064 一键同步映射，可空）',
  `name`                JSON            NOT NULL                COMMENT '公司名称 {zh,en}',
  `logo`                VARCHAR(512)    DEFAULT NULL            COMMENT 'Logo URL（可空，前台为空时以名称文字占位）',
  `intro`               JSON            DEFAULT NULL            COMMENT '公司简介 {zh,en}（可空，有值才展示）',
  `category`            VARCHAR(32)     DEFAULT NULL            COMMENT '展商分类：startup/investor/leading/government/university',
  `venue_name`          JSON            DEFAULT NULL            COMMENT '展馆位置 {zh,en}（可空）',
  `booth_no`            VARCHAR(64)     DEFAULT NULL            COMMENT '展位号（可空）',
  `audit_status`        VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '审核状态：pending=待审核/approved=审核通过/rejected=审核驳回',
  `publish_status`      TINYINT         NOT NULL DEFAULT 0      COMMENT '前台发布开关：1=已发布/0=未发布（与审核独立，前台可见需审核通过且已发布）',
  `sort_order`          INT             NOT NULL DEFAULT 0      COMMENT '展示排序值（升序，越小越前）',
  `bound_user_id`       BIGINT UNSIGNED DEFAULT NULL            COMMENT '绑定用户账号 id（关联 hc_user.user_id，账号↔展商唯一绑定，未绑定为空）',
  `video_url`           VARCHAR(512)    DEFAULT NULL            COMMENT '企业视频 URL（可空，有值才展示）',
  `video_cover`         VARCHAR(512)    DEFAULT NULL            COMMENT '企业视频封面图 URL（可空，缺失则渲染品牌渐变占位）',
  `website`             VARCHAR(512)    DEFAULT NULL            COMMENT '官网链接（可空，有值才展示）',
  `public_email`        VARCHAR(255)    DEFAULT NULL            COMMENT '对外公开邮箱（可空，未配则发邮件提示展商暂未设置邮箱）',
  `contact_name`        JSON            DEFAULT NULL            COMMENT '联系人姓名 {zh,en}（可空，联系方式区）',
  `contact_phone`       VARCHAR(32)     DEFAULT NULL            COMMENT '联系电话（可空，联系方式区）',
  `qr_code`             JSON            DEFAULT NULL            COMMENT '联系信息二维码配置（应用层写入，list of {label:{zh,en},image} 或单 URL；可空）',
  `benefit_list`        JSON            DEFAULT NULL            COMMENT '权益列表（应用层写入数组，元素可含 {zh,en} 文案；可空）',
  `setup_guide_doc`     JSON            DEFAULT NULL            COMMENT '布展须知文档 URL {zh,en}（US-117，仅本展商可见，未配则隐藏；可空）',
  `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`exhibitor_id`),
  UNIQUE KEY `uniq_source_id` (`source_exhibitor_id`),
  UNIQUE KEY `uniq_bound_user` (`bound_user_id`),
  KEY `idx_publish_audit` (`publish_status`, `audit_status`),
  KEY `idx_category` (`category`),
  KEY `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='展商主体';

-- 展商现场活动（不报名、不购票校验；展商频道「展商活动」Tab US-060 / 展商活动管理 US-062 / 编辑 US-063 消费）。
--   前台展示 = audit_status=approved AND enabled=1；前台不展示状态文字。归属当前展商主体不可转移。
--   前台「待审核/已开启/已关闭/审核驳回」状态由 audit_status + enabled 在应用层派生（pending/approved+enabled=open/approved+!enabled=closed/rejected）。
CREATE TABLE IF NOT EXISTS `hc_exhibitor_activity` (
  `exhibitor_activity_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '展商活动主键',
  `exhibitor_id`          BIGINT UNSIGNED NOT NULL                COMMENT '所属展商 id（关联 hc_exhibitor.exhibitor_id，归属不可转移）',
  `title`                 JSON            NOT NULL                COMMENT '活动名称 {zh,en}',
  `summary`               JSON            DEFAULT NULL            COMMENT '活动简介 {zh,en}（可空）',
  `cover_image`           VARCHAR(512)    DEFAULT NULL            COMMENT '活动头图 URL（可空）',
  `gallery_images`        JSON            DEFAULT NULL            COMMENT '现场图片 URL 数组（应用层写入 []/数组，原型最多 2 张；可空）',
  `location`              JSON            DEFAULT NULL            COMMENT '活动地点 {zh,en}（可空，由所绑定展位派生）',
  `start_at`              DATETIME        DEFAULT NULL            COMMENT '开始时间 YYYY-MM-DD HH:mm',
  `end_at`                DATETIME        DEFAULT NULL            COMMENT '结束时间 YYYY-MM-DD HH:mm',
  `audit_status`          VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '审核状态：pending=待审核/approved=审核通过/rejected=审核驳回',
  `enabled`               TINYINT         NOT NULL DEFAULT 0      COMMENT '发布开关：1=已开启/0=已关闭（与审核独立，前台可见需审核通过且已开启）',
  `sort_order`            INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序，越小越前）',
  `publisher_user_id`     BIGINT UNSIGNED DEFAULT NULL            COMMENT '发布者用户 id（关联 hc_user.user_id；需展商权限本人发布）',
  `created_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`exhibitor_activity_id`),
  KEY `idx_exhibitor_sort` (`exhibitor_id`, `sort_order`),
  KEY `idx_audit_enabled` (`audit_status`, `enabled`),
  KEY `idx_publisher` (`publisher_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='展商现场活动';

-- 展品（归属单个展商；展商详情页展示）。
CREATE TABLE IF NOT EXISTS `hc_product` (
  `product_id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '展品主键',
  `exhibitor_id` BIGINT UNSIGNED NOT NULL                COMMENT '所属展商 id（关联 hc_exhibitor.exhibitor_id）',
  `name`         JSON            NOT NULL                COMMENT '展品名称 {zh,en}',
  `image`        VARCHAR(512)    DEFAULT NULL            COMMENT '展品图片 URL（可空）',
  `description`  JSON            DEFAULT NULL            COMMENT '展品描述 {zh,en}（可空）',
  `sort_order`   INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序，越小越前）',
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`product_id`),
  KEY `idx_exhibitor_sort` (`exhibitor_id`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='展品';

-- 成为展商申请（US-066 成为展商申请页提交；审核通过后建立「用户账号 ↔ 展商主体」唯一绑定并回写 hc_exhibitor.bound_user_id）。
--   表单字段为用户录入单语言纯文本（VARCHAR），application_type 固定 become_exhibitor（提交统一带 application_type，沿用合作申请口径）。
--   注：合作页四类申请的统一汇集表为 hc_cooperation_application（US-011）；本表为展商域专属申请/审核/绑定记录。
CREATE TABLE IF NOT EXISTS `hc_exhibitor_application` (
  `application_id`     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '申请主键',
  `application_type`   VARCHAR(32)     NOT NULL DEFAULT 'become_exhibitor' COMMENT '申请类型（固定 become_exhibitor，提交统一带 application_type）',
  `applicant_user_id`  BIGINT UNSIGNED DEFAULT NULL            COMMENT '申请提交者用户 id（关联 hc_user.user_id，可空；以 mobile 兜底识别）',
  `contact_name`       VARCHAR(128)    NOT NULL                COMMENT '联系人/申请人姓名',
  `mobile`             VARCHAR(32)     NOT NULL                COMMENT '联系手机号',
  `email`              VARCHAR(255)    DEFAULT NULL            COMMENT '联系邮箱',
  `company`            VARCHAR(255)    DEFAULT NULL            COMMENT '公司名称',
  `position`           VARCHAR(128)    DEFAULT NULL            COMMENT '职位',
  `intended_area`      VARCHAR(64)     DEFAULT NULL            COMMENT '意向展位面积',
  `business_direction` VARCHAR(512)    DEFAULT NULL            COMMENT '业务方向',
  `message`            VARCHAR(1000)   DEFAULT NULL            COMMENT '留言',
  `audit_status`       VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '审核状态：pending=待处理/following=跟进中/approved=已通过/rejected=未通过/closed=已关闭',
  `reject_reason`      VARCHAR(512)    DEFAULT NULL            COMMENT '驳回原因（审核未通过时填写）',
  `bound_exhibitor_id` BIGINT UNSIGNED DEFAULT NULL            COMMENT '通过后绑定的展商主体 id（关联 hc_exhibitor.exhibitor_id，未通过为空）',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '申请提交时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`application_id`),
  KEY `idx_applicant` (`applicant_user_id`),
  KEY `idx_mobile` (`mobile`),
  KEY `idx_audit_status` (`audit_status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='成为展商申请';
