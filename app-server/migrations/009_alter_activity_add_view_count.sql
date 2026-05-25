-- US-112 活动域变更：为 hc_activity 补充浏览量(PV)累计存储
--   view_count(浏览量累计)：US-031 进入活动详情即 +1（应用层 `UPDATE hc_activity SET view_count = view_count + 1 WHERE activity_id=?` 原子累加），
--   前台不展示（FR-12），仅供 US-073 管理概览浏览量、US-113 运营统计聚合读取。
--
-- 设计取舍（AC#1 二选一：扩列 vs 新建 activity_view_stat 计数表）：
--   - 采用【就近扩展 hc_activity 加单一累计列】而非另建明细/计数表——本期只需「累计 PV」标量（非按日/按来源明细），
--     单列累加查询即可满足 US-031/US-073/US-113；与 002_create_activity.sql 行尾「浏览量(PV) 不在本域，归 US-112 独立 schema」对位。
--   - 报名数/嘉宾数/议程数 统计沿用既有结构聚合即可（report 数 = COUNT(hc_activity_signup WHERE status=1)、
--     嘉宾数 = COUNT(hc_speaker)、议程数 = COUNT(hc_agenda)），无需重复建模（AC#2）。
--   - 计数列用 BIGINT UNSIGNED NOT NULL DEFAULT 0（累计计数不为负、可超 INT 上限，区别于 front_base_count 的 INT 基数）。
--
-- ⚠️【幂等·加列必读·沿用 008_alter_user_add_profile.sql】MySQL 5.7 不支持 `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`（MariaDB 语法）。
--   故用存储过程先查 information_schema 再变更：列已存在则跳过、不破坏 US-006 已建结构，单文件可重复执行
--   （再次直接执行本 .sql 也不会因「Duplicate column」失败）；文件级幂等另由 migrate.php 的 schema_migrations 记录保证。
--   注：CREATE PROCEDURE 体内的 `;` 由 MySQL 服务端语法解析（C API/PDO 多语句），无需 DELIMITER（那是 mysql CLI 才需要的客户端指令）。

DROP PROCEDURE IF EXISTS `hc_us112_add_activity_view_count`;
CREATE PROCEDURE `hc_us112_add_activity_view_count`()
BEGIN
  DECLARE v_db VARCHAR(64);
  SET v_db = DATABASE();

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.`COLUMNS`
    WHERE `TABLE_SCHEMA` = v_db AND `TABLE_NAME` = 'hc_activity' AND `COLUMN_NAME` = 'view_count'
  ) THEN
    ALTER TABLE `hc_activity`
      ADD COLUMN `view_count` BIGINT UNSIGNED NOT NULL DEFAULT 0
      COMMENT '浏览量(PV)累计：进入详情即 +1，前台不展示（FR-12），供管理概览/运营统计读取'
      AFTER `signup_enabled`;
  END IF;
END;

CALL `hc_us112_add_activity_view_count`();

DROP PROCEDURE IF EXISTS `hc_us112_add_activity_view_count`;
