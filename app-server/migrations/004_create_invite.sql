-- US-008 邀请域建表：内部员工账号关联 / 邀请记录
--
-- 约定（沿用 001/002/003 既有风格）：
--   - 统一前缀 hc_；各表以 hc_user.user_id 关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     避免跨文件迁移顺序耦合）。
--   - 员工姓名/部门/工号为内部运营录入的【单语言】纯文本（非前台可翻译业务文本），用 VARCHAR 而非 {zh,en} JSON。
--   - lang 为被邀请页语种偏好（zh/en 标量，沿用 hc_user.lang 口径），非多语言对象。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

-- 内部员工账号关联（运营维护内部员工与前台账号的对应；US-110/095 写，US-044 读关联状态控制邀请入口显隐）。
--   mobile 为【过渡键】：员工尚未注册账号时先以手机号登记，账号创建后最终回写 user_id。
--   一名员工对应一条记录（mobile 唯一），一个前台账号至多命中一条关联（user_id 唯一；InnoDB 唯一索引允许多 NULL，
--   故未回写 user_id 的多条记录不冲突）。
CREATE TABLE IF NOT EXISTS `hc_staff_account_relation` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
  `staff_name`  VARCHAR(128)    NOT NULL                COMMENT '员工姓名',
  `department`  VARCHAR(128)    DEFAULT NULL            COMMENT '部门',
  `staff_no`    VARCHAR(64)     DEFAULT NULL            COMMENT '工号（可选）',
  `mobile`      VARCHAR(32)     NOT NULL                COMMENT '绑定手机号（过渡键，唯一；账号创建后回写 user_id）',
  `user_id`     BIGINT UNSIGNED DEFAULT NULL            COMMENT '统一 user_id（关联 hc_user.user_id，回写后唯一；未回写为空）',
  `status`      TINYINT         NOT NULL DEFAULT 1      COMMENT '关联状态：1=正常，0=禁用',
  `remark`      VARCHAR(512)    DEFAULT NULL            COMMENT '备注',
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_mobile` (`mobile`),
  UNIQUE KEY `uniq_user_id` (`user_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='内部员工账号关联';

-- 邀请记录（US-044 生成、US-045『我的』查询、US-110/096 全量查询/导出；归因字段冗余存快照便于全量筛选/导出）。
--   visit_status：not_visited=未访问 / visited=已访问 / registered=已注册成功（成功=通过该链接完成有效注册或绑定）。
--   is_internal_staff/staff_name/staff_department 为生成时的归因【快照】（内部员工才有姓名/部门），
--   page_type=页面类型、lang=被邀请页语种、target_page=跳转页面、success_at=邀请成功时间（注册/绑定生效时刻）；
--   created_at 即发起时间（供按发起时间筛选）。
CREATE TABLE IF NOT EXISTS `hc_invite_record` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
  `invite_code`       VARCHAR(64)     NOT NULL                COMMENT '邀请码（唯一；二维码内容=含此码的邀请链接）',
  `inviter_user_id`   BIGINT UNSIGNED NOT NULL                COMMENT '邀请人 user_id（关联 hc_user.user_id）',
  `is_internal_staff` TINYINT         NOT NULL DEFAULT 0      COMMENT '邀请人是否内部员工：1=是，0=否（命中 staff_account_relation 即为是）',
  `staff_name`        VARCHAR(128)    DEFAULT NULL            COMMENT '员工姓名（内部员工归因快照，否则空）',
  `staff_department`  VARCHAR(128)    DEFAULT NULL            COMMENT '员工部门（内部员工归因快照，否则空）',
  `page_type`         VARCHAR(32)     NOT NULL                COMMENT '页面类型（邀请生成时选择，如 home/ticket/activity）',
  `lang`              VARCHAR(8)      NOT NULL DEFAULT 'zh'   COMMENT '被邀请页语种偏好：zh/en',
  `target_page`       VARCHAR(512)    DEFAULT NULL            COMMENT '跳转页面（落地页路径/链接）',
  `visit_status`      VARCHAR(16)     NOT NULL DEFAULT 'not_visited' COMMENT '被邀请状态：not_visited=未访问/visited=已访问/registered=已注册成功',
  `success_at`        DATETIME        DEFAULT NULL            COMMENT '邀请成功时间（被邀请人完成有效注册或绑定的时刻；未成功为空）',
  `created_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间（即邀请发起时间）',
  `updated_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_invite_code` (`invite_code`),
  KEY `idx_inviter` (`inviter_user_id`),
  KEY `idx_visit_status` (`visit_status`),
  KEY `idx_is_internal` (`is_internal_staff`),
  KEY `idx_success_at` (`success_at`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='邀请记录';
