-- US-107 展商域变更：为 hc_exhibitor 补充【推荐位】列 featured（布尔，0/1）。
--   后台展商管理（admin US-088）按 AC#1「展商主体写：audit_status+publish_status 双字段、推荐位、排序、…」需要
--   一个【推荐位】开关字段（运营把展商置顶到推荐位），区别于 sort_order（排序权重）。
--   US-009（005_create_exhibitor.sql）建 hc_exhibitor 时未含推荐位，本迁移补齐 featured 列。
--
-- 约定（沿用 008/010/013/014 既有 ALTER 风格）：
--   - featured 为 0/1 布尔标量（运营开关）→ TINYINT NOT NULL DEFAULT 0（非多语言、非可空，缺省不推荐）。
--   - 前台 Exhibitor 契约当前未含 featured（本列为 admin 超集字段，C 端读取不受影响，无回归）；
--     后续前台「推荐展商」展示如需要可在读 presenter 增可选键，本 story 仅落地后台写 + 持久化。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us107_add_exhibitor_featured`;
CREATE PROCEDURE `hc_us107_add_exhibitor_featured`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_exhibitor' AND `COLUMN_NAME` = 'featured'
  ) THEN
    ALTER TABLE `hc_exhibitor`
      ADD COLUMN `featured` TINYINT NOT NULL DEFAULT 0
      COMMENT '推荐位开关：1=置入推荐位/0=否（后台 US-088 运营写，与 sort_order 排序独立）'
      AFTER `sort_order`;
  END IF;
END;

CALL `hc_us107_add_exhibitor_featured`();

DROP PROCEDURE IF EXISTS `hc_us107_add_exhibitor_featured`;
