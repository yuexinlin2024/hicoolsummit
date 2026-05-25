-- US-108 合作域变更：为 hc_cooperation_application 补充【运营处理】所需列。
--   后台合作申请处理（admin US-092）按 AC#2「分配跟进人、备注/跟进记录、首次/最近联系时间」与
--   AC#1「按…公司…筛选」需要以下字段；007_create_misc.sql 建表时已含 audit_status / reject_reason /
--   follow_remark / processed_at / processed_by，本迁移仅补缺口：
--     - contact_company   ：联系人公司（自 payload 冗余，便于后台按公司筛选；与 contact_name/mobile/email 同口径）
--     - assignee_user_id  ：分配的跟进人 user_id（区别于 processed_by=最近处理人；供按跟进人筛选）
--     - first_contact_at  ：首次联系时间（首次记录联系后回写，之后不变）
--     - last_contact_at   ：最近联系时间（每次记录联系刷新）
--   跟进记录 / 操作日志的【时间线明细】落独立表 hc_cooperation_follow_log（019_create_cooperation_follow_log.sql）。
--
-- 约定（沿用 008/010/013 既有 ALTER 风格）：
--   - 多语言判断口径（沿用 US-008/009/103）：前台可翻译业务文本才用 {zh,en} JSON；
--     【联系人公司】是用户录入的单语言纯文本 → VARCHAR（同 contact_name/mobile/email、hc_invite_record.remark）。
--   - 时间列用 DATETIME DEFAULT NULL（首次/最近联系由应用层在记录联系时回写）。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程逐列条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us108_add_cooperation_followup`;
CREATE PROCEDURE `hc_us108_add_cooperation_followup`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_cooperation_application' AND `COLUMN_NAME` = 'contact_company'
  ) THEN
    ALTER TABLE `hc_cooperation_application`
      ADD COLUMN `contact_company` VARCHAR(255) DEFAULT NULL
      COMMENT '联系人公司（自 payload 冗余，便于后台按公司筛选；可空）'
      AFTER `contact_email`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_cooperation_application' AND `COLUMN_NAME` = 'assignee_user_id'
  ) THEN
    ALTER TABLE `hc_cooperation_application`
      ADD COLUMN `assignee_user_id` BIGINT UNSIGNED DEFAULT NULL
      COMMENT '分配的跟进人 user_id（关联 hc_user.user_id，可空；供按跟进人筛选）'
      AFTER `processed_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_cooperation_application' AND `COLUMN_NAME` = 'first_contact_at'
  ) THEN
    ALTER TABLE `hc_cooperation_application`
      ADD COLUMN `first_contact_at` DATETIME DEFAULT NULL
      COMMENT '首次联系时间（首次记录联系后回写，之后不变；可空）'
      AFTER `assignee_user_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_cooperation_application' AND `COLUMN_NAME` = 'last_contact_at'
  ) THEN
    ALTER TABLE `hc_cooperation_application`
      ADD COLUMN `last_contact_at` DATETIME DEFAULT NULL
      COMMENT '最近联系时间（每次记录联系刷新；可空）'
      AFTER `first_contact_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`STATISTICS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_cooperation_application' AND `INDEX_NAME` = 'idx_assignee'
  ) THEN
    ALTER TABLE `hc_cooperation_application`
      ADD KEY `idx_assignee` (`assignee_user_id`);
  END IF;
END;

CALL `hc_us108_add_cooperation_followup`();

DROP PROCEDURE IF EXISTS `hc_us108_add_cooperation_followup`;
