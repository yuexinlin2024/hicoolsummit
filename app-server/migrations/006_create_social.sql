-- US-010 商务连接（社交）域建表：观众/嘉宾名片 / 交流意向 / 名片交换申请 / 联系方式授权
--
-- 约定（沿用 001/002/003/004/005 既有风格）：
--   - 统一前缀 hc_；各表以 hc_user.user_id / 本域主键关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     避免跨文件迁移顺序耦合）。
--   - 多语言判断口径（沿用 US-008/US-009）：前台可翻译业务文本才用 {zh,en} JSON；用户/运营录入的
--     单语言纯文本（提交者姓名/公司/留言等）、标量、枚举一律 VARCHAR。
--   - identity_tags 为数组，以 JSON 存（MySQL 5.7 JSON 列不可设默认值，故可空，由应用层写入），
--     与 hc_user.identity_tags 同口径（仅展示与筛选，不决定权限）。
--   - 本期不做 IM/好友/在线/已读未读/群聊：名片交换为「申请—同意/拒绝」一次性流程 + 长期联系方式授权，
--     交流意向为「表单提交—进处理池」单向流程，均非会话式。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。
--   - 注：联系记录（message）表归通知域 US-011；本域只建名片/意向/交换/授权四表。

-- 观众/嘉宾名片配置（contact-card 普通联系人 US-052 / audience-card 嘉宾 US-053 / 观众列表 US-051 消费）。
--   姓名/头像/单位/职务/简介等展示字段在 hc_user(+US-103 user_profile)，本表只存「名片可见性 + 联系开关」控制位。
--   前台名片可见 = card_status=active AND publish_status=1，并按 card_visibility_scope 进一步限定可见人群。
--   前端 CardVisibilityScope（public/signed_only/private/disabled，§3.8.7 四态）由这些控制位在应用层归一为单一可见范围。
CREATE TABLE IF NOT EXISTS `hc_audience_card` (
  `card_id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '名片主键',
  `user_id`                BIGINT UNSIGNED NOT NULL                COMMENT '名片归属用户 id（关联 hc_user.user_id，一账号一名片）',
  `identity_tags`          JSON            DEFAULT NULL            COMMENT '名片展示身份标签数组（应用层写入，与 hc_user.identity_tags 同口径；仅展示与筛选）',
  `card_status`            VARCHAR(16)     NOT NULL DEFAULT 'active' COMMENT '名片状态：active=正常/disabled=已禁用（用户或后台禁用名片功能）',
  `publish_status`         TINYINT         NOT NULL DEFAULT 0      COMMENT '名片发布开关：1=公开我的名片/0=不公开（嘉宾资料编辑页「公开我的名片」开关；与 card_status 独立）',
  `public_email`           VARCHAR(255)    DEFAULT NULL            COMMENT '对外公开邮箱（可空，未配则发邮件入口提示未设置邮箱）',
  `allow_message`          TINYINT         NOT NULL DEFAULT 1      COMMENT '是否允许他人留言/发起交流意向：1=允许/0=不允许',
  `allow_contact`          TINYINT         NOT NULL DEFAULT 0      COMMENT '是否允许查看/交换联系方式：1=允许/0=不允许（嘉宾名片交换入口依赖此开关）',
  `card_visibility_scope`  VARCHAR(16)     NOT NULL DEFAULT 'public' COMMENT '名片可见范围：public=已公开/signed_only=仅报名可见/private=不公开/disabled=已禁用（§3.8.7 四态）',
  `created_at`             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`             DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`card_id`),
  UNIQUE KEY `uniq_user` (`user_id`),
  KEY `idx_visibility` (`card_visibility_scope`, `publish_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='观众/嘉宾名片配置';

-- 交流意向（chat-detail 交流意向表单 US-054 提交，进后台处理池；非聊天、非会话）。
--   目标对象用 target_type + target_id 泛化（user=联系人/嘉宾、exhibitor=展商、activity=活动）。
--   提交者信息为用户录入【单语言】纯文本 → VARCHAR；submitter_user_id 为登录态提交者（可空，游客以联系方式兜底）。
CREATE TABLE IF NOT EXISTS `hc_intention` (
  `intention_id`       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '交流意向主键',
  `target_type`        VARCHAR(16)     NOT NULL DEFAULT 'user' COMMENT '目标对象类型：user=联系人/嘉宾、exhibitor=展商、activity=活动',
  `target_id`          BIGINT UNSIGNED NOT NULL                COMMENT '目标对象 id（按 target_type 关联 hc_user/hc_exhibitor/hc_activity 主键）',
  `intention_type`     VARCHAR(16)     NOT NULL DEFAULT 'other' COMMENT '交流类型：cooperation=合作/investment=投资/media=媒体/other=其他',
  `submitter_user_id`  BIGINT UNSIGNED DEFAULT NULL            COMMENT '提交者用户 id（关联 hc_user.user_id，可空；游客以下方联系方式兜底识别）',
  `submitter_name`     VARCHAR(128)    NOT NULL                COMMENT '提交者姓名',
  `submitter_company`  VARCHAR(255)    DEFAULT NULL            COMMENT '提交者公司',
  `submitter_title`    VARCHAR(128)    DEFAULT NULL            COMMENT '提交者职务',
  `submitter_email`    VARCHAR(255)    DEFAULT NULL            COMMENT '提交者邮箱',
  `submitter_mobile`   VARCHAR(32)     DEFAULT NULL            COMMENT '提交者手机号',
  `message`            VARCHAR(1000)   DEFAULT NULL            COMMENT '留言内容',
  `purpose`            VARCHAR(512)    DEFAULT NULL            COMMENT '交流目的',
  `process_status`     VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '处理状态：pending=待处理/following=跟进中/done=已处理/closed=已关闭',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '提交时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`intention_id`),
  KEY `idx_target` (`target_type`, `target_id`),
  KEY `idx_submitter` (`submitter_user_id`),
  KEY `idx_process_status` (`process_status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='交流意向';

-- 名片交换申请（仅向已公开名片的嘉宾发起 US-053；嘉宾在联系记录 US-056 同意/拒绝处理）。
--   状态对齐前端 CardExchangeStatus：pending=待处理/agreed=已同意/rejected=已拒绝/withdrawn=已撤回
--   （none=无记录态不入库）。允许撤回/拒绝后再次发起 → 不设唯一约束，靠应用层保证「同一对至多一条 pending」。
CREATE TABLE IF NOT EXISTS `hc_card_exchange_request` (
  `request_id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '名片交换申请主键',
  `applicant_user_id`  BIGINT UNSIGNED NOT NULL                COMMENT '申请人用户 id（关联 hc_user.user_id，发起交换者）',
  `target_user_id`     BIGINT UNSIGNED NOT NULL                COMMENT '目标嘉宾用户 id（关联 hc_user.user_id，被申请方）',
  `status`             VARCHAR(16)     NOT NULL DEFAULT 'pending' COMMENT '申请状态：pending=待处理/agreed=已同意/rejected=已拒绝/withdrawn=已撤回',
  `apply_message`      VARCHAR(1000)   DEFAULT NULL            COMMENT '申请留言（可空）',
  `processed_at`       DATETIME        DEFAULT NULL            COMMENT '处理时间（同意/拒绝后回写，可空）',
  `processed_by`       BIGINT UNSIGNED DEFAULT NULL            COMMENT '处理人用户 id（关联 hc_user.user_id，通常为目标嘉宾本人，可空）',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '发起时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`request_id`),
  KEY `idx_applicant` (`applicant_user_id`),
  KEY `idx_target_status` (`target_user_id`, `status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='名片交换申请';

-- 联系方式授权（名片交换同意后生成的长期授权，§line422「同意后生成 contact_access 长期授权」）。
--   speaker_user_id 的完整联系方式仅对 viewer_user_id 开放；audience-card「查看联系方式」依赖本表 status=active。
CREATE TABLE IF NOT EXISTS `hc_contact_access` (
  `access_id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '联系方式授权主键',
  `speaker_user_id`       BIGINT UNSIGNED NOT NULL                COMMENT '被查看联系方式的嘉宾用户 id（关联 hc_user.user_id）',
  `viewer_user_id`        BIGINT UNSIGNED NOT NULL                COMMENT '获授权可查看的用户 id（关联 hc_user.user_id，名片交换申请人）',
  `granted_by_request_id` BIGINT UNSIGNED DEFAULT NULL            COMMENT '授权来源的名片交换申请 id（关联 hc_card_exchange_request.request_id，可空）',
  `status`                VARCHAR(16)     NOT NULL DEFAULT 'active' COMMENT '授权状态：active=有效/revoked=已撤销',
  `granted_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '授权生成时间',
  `created_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`access_id`),
  UNIQUE KEY `uniq_speaker_viewer` (`speaker_user_id`, `viewer_user_id`),
  KEY `idx_viewer` (`viewer_user_id`),
  KEY `idx_granted_request` (`granted_by_request_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='联系方式授权';
