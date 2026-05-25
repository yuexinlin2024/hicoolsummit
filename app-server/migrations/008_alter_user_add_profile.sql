-- US-103 用户域变更：为 hc_user 补充个人资料展示字段
--   real_name(姓名) / avatar_url(头像) / organization(单位) / position(职务) / bio(简介)，均可空。
--   被 US-020(完善资料)/US-036(报名)/US-051(商务连接列表)/US-052(联系人名片)/US-053(嘉宾名片)/US-072(资料编辑) 等消费。
--
-- 约定（沿用 001~007 既有风格）：
--   - 直接扩展 US-005 的 hc_user 表（1:1 资料字段就近落在账号表，避免额外 join；非 1:N 故不另建 user_profile）。
--   - 多语言判断口径（沿用 US-008/009/010/011）：前台可翻译业务文本才用 {zh,en} JSON；
--     【用户本人录入的单语言纯文本】（姓名/单位/职务/简介）一律 VARCHAR——与前端契约
--     types/user.ts 的 User.name/company/title/bio 均为 `string`（非 LangText）一致。
--   - 头像存可访问 URL（对接 US-100 统一上传），与既有 URL 列（redeem_qr/link 等）同用 VARCHAR(512)。
--   - 身份标签沿用 US-005 的 identity_tags（JSON 数组），本迁移不重复建模。
--
-- ⚠️【幂等·加列必读】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（那是 MariaDB 语法）。
--   故按 README「在脚本内先查 information_schema 再变更」用存储过程逐列条件化添加：列已存在则跳过、
--   不破坏 US-005 已建结构，单文件可重复执行（再次直接执行本 .sql 也不会因「Duplicate column」失败）。
--   文件级幂等另由 migrate.php 的 schema_migrations 记录保证（同一文件不重跑）。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER（那是 mysql CLI 才需要的客户端指令）。

DROP PROCEDURE IF EXISTS `hc_us103_add_user_profile`;
CREATE PROCEDURE `hc_us103_add_user_profile`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_user' AND `COLUMN_NAME` = 'real_name'
  ) THEN
    ALTER TABLE `hc_user`
      ADD COLUMN `real_name` VARCHAR(128) DEFAULT NULL
      COMMENT '真实姓名（单语言；profile-setup/my-profile-edit 录入，名片/报名/列表展示）'
      AFTER `password_hash`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_user' AND `COLUMN_NAME` = 'avatar_url'
  ) THEN
    ALTER TABLE `hc_user`
      ADD COLUMN `avatar_url` VARCHAR(512) DEFAULT NULL
      COMMENT '头像可访问 URL（对接 US-100 统一上传）'
      AFTER `real_name`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_user' AND `COLUMN_NAME` = 'organization'
  ) THEN
    ALTER TABLE `hc_user`
      ADD COLUMN `organization` VARCHAR(255) DEFAULT NULL
      COMMENT '单位（单语言用户录入；前端 User.company）'
      AFTER `avatar_url`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_user' AND `COLUMN_NAME` = 'position'
  ) THEN
    ALTER TABLE `hc_user`
      ADD COLUMN `position` VARCHAR(128) DEFAULT NULL
      COMMENT '职务（单语言用户录入；前端 User.title）'
      AFTER `organization`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_user' AND `COLUMN_NAME` = 'bio'
  ) THEN
    ALTER TABLE `hc_user`
      ADD COLUMN `bio` VARCHAR(2000) DEFAULT NULL
      COMMENT '个人简介（单语言用户录入；名片/列表摘要展示）'
      AFTER `position`;
  END IF;
END;

CALL `hc_us103_add_user_profile`();

DROP PROCEDURE IF EXISTS `hc_us103_add_user_profile`;
