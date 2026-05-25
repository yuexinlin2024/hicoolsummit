-- US-005 用户域建表：user 统一账号主键基础表
--
-- 约定：
--   - user_id 为业务主键（自增 BIGINT），各域统一以 user_id 关联。
--   - mobile 作为跨端识别键，唯一索引；邮箱注册场景可为空（InnoDB 唯一索引允许多 NULL）。
--   - email 同样唯一（支撑 US-015 注册去重）。
--   - role_codes / identity_tags 为数组，以 JSON 存（MySQL 5.7 JSON 列不可设默认值，故可空，由应用层写入）。
--   - effective_role_code 为按优先级解析后的唯一有效角色，注册默认 audience（观众，见 US-015）。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

CREATE TABLE IF NOT EXISTS `hc_user` (
  `user_id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '用户业务主键',
  `mobile`              VARCHAR(32)     DEFAULT NULL             COMMENT '手机号（跨端识别键，唯一）',
  `email`              VARCHAR(255)    DEFAULT NULL             COMMENT '邮箱（唯一）',
  `password_hash`       VARCHAR(255)    DEFAULT NULL             COMMENT '密码哈希（短信/第三方登录用户可空）',
  `role_codes`          JSON            DEFAULT NULL             COMMENT '角色编码数组，如 ["audience","exhibitor"]',
  `effective_role_code` VARCHAR(32)     NOT NULL DEFAULT 'audience' COMMENT '按优先级解析后的唯一有效角色：staff>exhibitor>speaker>audience',
  `role_source`         VARCHAR(32)     DEFAULT NULL             COMMENT '角色来源：ticket_mapping/admin/internal_invite/exhibitor_binding',
  `identity_tags`       JSON            DEFAULT NULL             COMMENT '身份标签数组（仅展示与筛选，不决定权限）',
  `lang`                VARCHAR(8)      NOT NULL DEFAULT 'zh'    COMMENT '语言偏好：zh/en',
  `status`              TINYINT         NOT NULL DEFAULT 1       COMMENT '账号状态：1=正常，0=禁用',
  `created_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`          DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uniq_mobile` (`mobile`),
  UNIQUE KEY `uniq_email` (`email`),
  KEY `idx_effective_role_code` (`effective_role_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户统一账号表';
