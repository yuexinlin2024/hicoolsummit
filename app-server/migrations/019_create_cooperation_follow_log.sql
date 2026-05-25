-- US-108 合作域建表：合作申请跟进记录 / 操作日志（hc_cooperation_follow_log）。
--   后台合作申请处理（admin US-092）AC#2「备注/跟进记录、操作日志」需要一张时间线明细表：
--   每次运营动作（审核 / 分配跟进人 / 记录备注 / 记录联系）落一行，记录操作人 / 动作类型 /
--   状态前后 / 备注 / 时间，供详情页展示处理时间线、供运营追溯操作历史。
--
--   单表同时承载「跟进记录」（action=remark/contact + remark 文本）与「操作日志」（action=audit/assign +
--   status_from/status_to 状态流转），按 action 区分语义，避免拆成两张近似表（沿用 hc_exhibitor_sync_log
--   单表记录运行明细的范式）。
--
-- 约定（沿用 001~017 既有风格）：
--   - 统一前缀 hc_；不加硬 FK 约束，仅建索引并在注释标注关系（application_id → hc_cooperation_application）。
--   - action：audit（审核状态写）/ assign（分配跟进人）/ remark（记录备注/跟进记录）/ contact（记录联系，刷新首次/最近联系时间）。
--   - status_from / status_to：审核状态流转前后值（pending/following/approved/rejected/closed；非审核动作可空）。
--   - operator_user_id：执行该动作的后台运营 user_id（关联 hc_user.user_id，可空兜底）。
--   - remark / 操作人 / 动作为运营内部录入的单语言纯文本 → VARCHAR（非 {zh,en}，同 hc_invite_record.remark 口径）。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

CREATE TABLE IF NOT EXISTS `hc_cooperation_follow_log` (
  `log_id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '跟进记录 / 操作日志主键',
  `application_id`   BIGINT UNSIGNED NOT NULL                COMMENT '关联合作申请 id（hc_cooperation_application.application_id）',
  `operator_user_id` BIGINT UNSIGNED DEFAULT NULL            COMMENT '操作人 user_id（关联 hc_user.user_id，可空）',
  `action`           VARCHAR(16)     NOT NULL                COMMENT '动作类型：audit=审核状态写/assign=分配跟进人/remark=记录备注/contact=记录联系',
  `status_from`      VARCHAR(16)     DEFAULT NULL            COMMENT '审核状态变更前值（非审核动作可空）',
  `status_to`        VARCHAR(16)     DEFAULT NULL            COMMENT '审核状态变更后值（非审核动作可空）',
  `remark`           VARCHAR(1000)   DEFAULT NULL            COMMENT '备注 / 跟进记录 / 驳回关闭原因 / 分配说明（单语言；可空）',
  `created_at`       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '动作发生时间（详情时间线按此升序）',
  PRIMARY KEY (`log_id`),
  KEY `idx_application` (`application_id`, `log_id`),
  KEY `idx_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='合作申请跟进记录 / 操作日志';
