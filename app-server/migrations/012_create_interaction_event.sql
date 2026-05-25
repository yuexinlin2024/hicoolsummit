-- US-102 商务连接互动埋点建表：名片曝光 / 发邮件点击 / 收藏-取消收藏（hc_interaction_event）
--
-- 约定（沿用 001~011 既有风格）：
--   - 统一前缀 hc_；以 hc_user.user_id / hc_exhibitor.exhibitor_id 等关联（不加硬 FK 约束，仅建索引）。
--   - 埋点事件类型 event_type：card_exposure=名片曝光（进 contact-card/audience-card 计一次）、
--     email_click=发邮件点击、favorite=收藏、unfavorite=取消收藏（收藏状态仍以 hc_favorite 为准，
--     本表为商务连接 KPI 的事件流水/审计来源；§US-ADM-009、§十 M5）。
--   - 目标对象用 target_type + target_id 泛化（同 hc_intention/hc_favorite 口径）：
--       user      = 嘉宾 / 观众用户（关联 hc_user.user_id）；
--       exhibitor = 展商主体（关联 hc_exhibitor.exhibitor_id）；
--       activity  = 活动（关联 hc_activity.activity_id，预留）。
--   - 去重锚点（曝光防刷量）：登录用户按 actor_user_id、游客按 session_id，在事件类型 + 目标 + 时间窗内去重；
--     应用层（InteractionService）按时间窗查 idx_dedup_user / idx_dedup_session 判重后再写入，DB 不设唯一约束
--     （时间窗为业务策略、非永久唯一，且游客 session 可空），靠索引支撑高频查重。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。
CREATE TABLE IF NOT EXISTS `hc_interaction_event` (
  `event_id`       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '互动事件主键',
  `actor_user_id`  BIGINT UNSIGNED NOT NULL DEFAULT 0      COMMENT '触发用户 id（关联 hc_user.user_id；0=游客，按 session_id 识别）',
  `session_id`     VARCHAR(64)     NOT NULL DEFAULT ''      COMMENT '会话标识（游客曝光去重用，登录用户可空）',
  `event_type`     VARCHAR(32)     NOT NULL                COMMENT '事件类型：card_exposure=名片曝光/email_click=发邮件点击/favorite=收藏/unfavorite=取消收藏',
  `target_type`    VARCHAR(16)     NOT NULL DEFAULT 'user'  COMMENT '目标对象类型：user=嘉宾/观众用户、exhibitor=展商、activity=活动',
  `target_id`      BIGINT UNSIGNED NOT NULL                COMMENT '目标对象 id（按 target_type 关联 hc_user/hc_exhibitor/hc_activity 主键）',
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '事件发生时间',
  PRIMARY KEY (`event_id`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_target` (`target_type`, `target_id`),
  KEY `idx_dedup_user` (`event_type`, `target_type`, `target_id`, `actor_user_id`, `created_at`),
  KEY `idx_dedup_session` (`event_type`, `target_type`, `target_id`, `session_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商务连接互动埋点事件（名片曝光/发邮件点击/收藏）';
