-- US-109 社交域变更：为 hc_intention 补充【后台运营处理】所需列。
--   后台交流意向处理池（admin US-093）按 AC「分配跟进人、状态(待处理/已转达/已完成/已关闭)、
--   记录转达时间/备注/关闭原因」需要以下字段；006_create_social.sql 建表时已含 process_status（缺省 pending），
--   本迁移补缺口：
--     - assignee_user_id ：分配的跟进人 user_id（供按跟进人筛选；区别于 processed_by=最近处理人）
--     - delivered_at     ：转达时间（status→delivered 时回写；「被转达」触发 US-101 通知 + US-102 KPI 数据源）
--     - process_remark   ：处理备注 / 跟进内容（单语言纯文本）
--     - close_reason     ：关闭原因（status→closed 时回写）
--     - processed_at     ：最近处理时间（每次处理写操作刷新）
--     - processed_by     ：最近处理人 user_id（后台运营）
--
-- ⚠️【状态口径·必须与 US-102 KPI 对齐】hc_intention.process_status 的「被转达」集合 = ('delivered','completed')
--   （见 BusinessConnectionStatsModel::DELIVERED_STATUSES）。本期处理写状态机统一用
--   pending / delivered / completed / closed（待处理/已转达/已完成/已关闭），勿用建表注释里的 following/done。
--
-- 约定（沿用 008/010/013/018 既有 ALTER 风格）：
--   - 多语言判断口径（沿用 US-008/009/103）：前台可翻译业务文本才用 {zh,en} JSON；
--     【处理备注 / 关闭原因】是后台运营录入的单语言纯文本 → VARCHAR（同 hc_cooperation_application.follow_remark）。
--   - 时间列用 DATETIME DEFAULT NULL（由应用层在处理时回写）。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程逐列条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us109_add_intention_followup`;
CREATE PROCEDURE `hc_us109_add_intention_followup`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'assignee_user_id'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `assignee_user_id` BIGINT UNSIGNED DEFAULT NULL
      COMMENT '分配的跟进人 user_id（关联 hc_user.user_id，可空；供按跟进人筛选）'
      AFTER `process_status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'delivered_at'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `delivered_at` DATETIME DEFAULT NULL
      COMMENT '转达时间（status→delivered 时回写，可空；被转达触发 US-101 通知 + US-102 KPI）'
      AFTER `assignee_user_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'process_remark'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `process_remark` VARCHAR(1000) DEFAULT NULL
      COMMENT '处理备注 / 跟进内容（后台运营录入单语言纯文本，可空）'
      AFTER `delivered_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'close_reason'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `close_reason` VARCHAR(512) DEFAULT NULL
      COMMENT '关闭原因（status→closed 时回写，可空）'
      AFTER `process_remark`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'processed_at'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `processed_at` DATETIME DEFAULT NULL
      COMMENT '最近处理时间（每次处理写操作刷新，可空）'
      AFTER `close_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `COLUMN_NAME` = 'processed_by'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD COLUMN `processed_by` BIGINT UNSIGNED DEFAULT NULL
      COMMENT '最近处理人 user_id（关联 hc_user.user_id，后台运营，可空）'
      AFTER `processed_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`STATISTICS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_intention' AND `INDEX_NAME` = 'idx_assignee'
  ) THEN
    ALTER TABLE `hc_intention`
      ADD KEY `idx_assignee` (`assignee_user_id`);
  END IF;
END;

CALL `hc_us109_add_intention_followup`();

DROP PROCEDURE IF EXISTS `hc_us109_add_intention_followup`;
