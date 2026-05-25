-- US-044 邀请域变更：为 hc_invite_record 补充 remark（备注）列
--   邀请生成接口（US-044）接收页面类型/语种/跳转页面/【备注】，备注随邀请记录持久化，
--   供 US-045『我的邀请记录』/ US-096/110 全量查询展示。
--
-- 约定（沿用 008/009 既有风格）：
--   - 直接扩展 US-008 的 hc_invite_record 表（备注为单语言运营录入纯文本，非前台可翻译业务文本 → VARCHAR）。
--     与同域 hc_staff_account_relation.remark VARCHAR(512) 同口径。
--   - 备注可空（生成时可不填）。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（MariaDB 语法）。
--   故按 README「先查 information_schema 再变更」用存储过程条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us044_add_invite_remark`;
CREATE PROCEDURE `hc_us044_add_invite_remark`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_invite_record' AND `COLUMN_NAME` = 'remark'
  ) THEN
    ALTER TABLE `hc_invite_record`
      ADD COLUMN `remark` VARCHAR(512) DEFAULT NULL
      COMMENT '备注（邀请生成时运营可填的单语言说明；US-045/096/110 展示）'
      AFTER `target_page`;
  END IF;
END;

CALL `hc_us044_add_invite_remark`();

DROP PROCEDURE IF EXISTS `hc_us044_add_invite_remark`;
