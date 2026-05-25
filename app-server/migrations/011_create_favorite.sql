-- US-049 收藏建表：嘉宾 / 观众 / 展商收藏（hc_favorite）
--
-- 约定（沿用 001~006 既有风格）：
--   - 统一前缀 hc_；以 hc_user.user_id / hc_exhibitor.exhibitor_id 关联（不加硬 FK 约束，仅建索引）。
--   - 收藏对象用 target_type + target_id 泛化（同 hc_intention 口径）：
--       user      = 嘉宾 / 观众用户（US-049 覆盖，按 target_id 关联 hc_user.user_id）；
--       exhibitor = 展商主体（US-102 扩展，按 target_id 关联 hc_exhibitor.exhibitor_id）。
--     嘉宾 / 观众的细分（KPI 用）由消费方按目标用户角色派生，不在本表存类型细分列。
--   - status 1=已收藏 / 0=已取消：收藏 / 取消收藏走幂等 upsert（按 uniq 键 fetch→insert/update）切换 status，
--     保留记录（不物理删除）便于 US-102 商务连接 KPI 按 status=1 统计当前收藏数。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行（US-102 再次声明本表亦不冲突）。
CREATE TABLE IF NOT EXISTS `hc_favorite` (
  `favorite_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '收藏主键',
  `user_id`     BIGINT UNSIGNED NOT NULL                COMMENT '收藏发起人用户 id（关联 hc_user.user_id）',
  `target_type` VARCHAR(16)     NOT NULL DEFAULT 'user' COMMENT '收藏对象类型：user=嘉宾/观众用户、exhibitor=展商主体（US-102 扩展）',
  `target_id`   BIGINT UNSIGNED NOT NULL                COMMENT '收藏对象 id（按 target_type 关联 hc_user.user_id / hc_exhibitor.exhibitor_id）',
  `status`      TINYINT         NOT NULL DEFAULT 1      COMMENT '收藏状态：1=已收藏/0=已取消（幂等 toggle，取消保留记录供 KPI）',
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '首次收藏时间',
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`favorite_id`),
  UNIQUE KEY `uniq_user_target` (`user_id`, `target_type`, `target_id`),
  KEY `idx_target` (`target_type`, `target_id`),
  KEY `idx_user_status` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='收藏（嘉宾/观众/展商）';
