-- US-106 票务域变更：为 hc_ticket_type 补充【票种编码】列 code（可空，单语言）。
--   后台票种配置（admin US-087）按 AC#1「票种 CRUD：名称{zh,en}、编码、供应商内部标识(必填)、…」需要
--   一个【票种业务编码】字段（运营内部短码，如 VIP / GENERAL），区别于 supplier_ticket_code（供应商内部标识，必填）。
--   US-007（003_create_ticket.sql）建 hc_ticket_type 时仅含 supplier_ticket_code，本迁移补齐独立的 code 列。
--
-- 约定（沿用 008/010/013 既有 ALTER 风格）：
--   - 多语言判断口径（沿用 US-008/009/103/105）：前台可翻译业务文本才用 {zh,en} JSON；
--     【后台运营录入的内部短码】是单语言纯文本 → VARCHAR（非 {zh,en}），与 hc_invite_record.remark 同口径。
--   - code 可空（历史票种可能未填编码；前台 TicketType 契约不含 code，本列为 admin 超集字段，不影响 C 端读取）。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER。

DROP PROCEDURE IF EXISTS `hc_us106_add_ticket_type_code`;
CREATE PROCEDURE `hc_us106_add_ticket_type_code`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_ticket_type' AND `COLUMN_NAME` = 'code'
  ) THEN
    ALTER TABLE `hc_ticket_type`
      ADD COLUMN `code` VARCHAR(64) DEFAULT NULL
      COMMENT '票种业务编码（单语言；后台票种配置录入，区别于供应商内部标识 supplier_ticket_code）'
      AFTER `supplier_ticket_code`;
  END IF;
END;

CALL `hc_us106_add_ticket_type_code`();

DROP PROCEDURE IF EXISTS `hc_us106_add_ticket_type_code`;
