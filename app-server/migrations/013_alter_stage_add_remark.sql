-- US-105 配置域变更：为 hc_stage 补充【备注】列 remark（可空，单语言）。
--   后台分舞台管理（admin US-086）按 AC「分舞台 CRUD：含{zh,en}/排序/启用/备注/启停」需要一个运营备注字段，
--   US-006（002_create_activity.sql）建 hc_stage 时未含 remark，本迁移补齐。
--
-- 约定（沿用 008/010 既有 ALTER 风格）：
--   - 多语言判断口径（沿用 US-008/009/103）：前台可翻译业务文本才用 {zh,en} JSON；
--     【后台运营录入的内部备注】是单语言纯文本 → VARCHAR（非 {zh,en}），与 hc_invite_record.remark 同口径。
--   - hc_agenda_category 无备注字段（AC「议程分类 CRUD：含{zh,en}/排序/启用/启停」未列备注），故本迁移仅改 hc_stage。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us105_add_stage_remark`;
CREATE PROCEDURE `hc_us105_add_stage_remark`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_stage' AND `COLUMN_NAME` = 'remark'
  ) THEN
    ALTER TABLE `hc_stage`
      ADD COLUMN `remark` VARCHAR(255) DEFAULT NULL
      COMMENT '运营备注（单语言；后台分舞台管理录入，前台不展示）'
      AFTER `enabled`;
  END IF;
END;

CALL `hc_us105_add_stage_remark`();

DROP PROCEDURE IF EXISTS `hc_us105_add_stage_remark`;
