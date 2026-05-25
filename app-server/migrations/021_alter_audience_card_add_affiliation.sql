-- US-109 社交域变更：为 hc_audience_card 补充【联系能力统一配置】所需列。
--   后台「联系能力统一配置写」（admin US-093）按 AC「是否公开邮箱/允许留言/允许展示名片/身份标签/
--   所属主体/关联活动展商」配置名片。006_create_social.sql 建表时已含 public_email / allow_message /
--   publish_status（允许展示名片=公开我的名片开关）/ identity_tags，本迁移补缺口：
--     - affiliated_entity    ：所属主体（运营配置的归属机构 / 主体名称，单语言纯文本）
--     - related_exhibitor_id ：关联活动展商 id（关联 hc_exhibitor.exhibitor_id，可空）
--
-- 约定（沿用 008/010/013/018/020 既有 ALTER 风格）：
--   - 多语言判断口径（沿用 US-008/009/103）：前台可翻译业务文本才用 {zh,en} JSON；
--     【所属主体】是后台运营录入的单语言纯文本 → VARCHAR（同 hc_invite_record.remark）。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程逐列条件化添加：列已存在则跳过，单文件可重复执行。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。

DROP PROCEDURE IF EXISTS `hc_us109_add_card_affiliation`;
CREATE PROCEDURE `hc_us109_add_card_affiliation`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_audience_card' AND `COLUMN_NAME` = 'affiliated_entity'
  ) THEN
    ALTER TABLE `hc_audience_card`
      ADD COLUMN `affiliated_entity` VARCHAR(255) DEFAULT NULL
      COMMENT '所属主体（后台运营配置的归属机构 / 主体名称，单语言纯文本，可空）'
      AFTER `card_visibility_scope`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_audience_card' AND `COLUMN_NAME` = 'related_exhibitor_id'
  ) THEN
    ALTER TABLE `hc_audience_card`
      ADD COLUMN `related_exhibitor_id` BIGINT UNSIGNED DEFAULT NULL
      COMMENT '关联活动展商 id（关联 hc_exhibitor.exhibitor_id，可空）'
      AFTER `affiliated_entity`;
  END IF;
END;

CALL `hc_us109_add_card_affiliation`();

DROP PROCEDURE IF EXISTS `hc_us109_add_card_affiliation`;
