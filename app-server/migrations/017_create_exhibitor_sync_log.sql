-- US-107 展商域建表：老展商一键同步日志（hc_exhibitor_sync_log）。
--   后台展商管理（admin US-091）AC#4「老展商一键同步：… 记录同步日志，失败不影响前台已有数据」需要
--   一张同步运行记录表：每次同步任务落一行，记录游标 / 各项计数 / 状态 / 摘要，供运营查看同步历史与定位异常。
--
-- 约定（沿用 001~015 既有风格）：
--   - 统一前缀 hc_；不加硬 FK 约束，仅建索引并在注释标注关系。
--   - status：success（真实同步成功）/ degraded（第三方未接入，空增量静默跳过）/ failed（适配器调用失败）。
--   - 各项计数（total/created/updated/skipped/failed）为标量统计，非明细表（明细落 hc_exhibitor.source_exhibitor_id 映射）。
--   - cursor 为 MySQL 保留字 → 用 cursor_from / next_cursor 命名增量游标。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

CREATE TABLE IF NOT EXISTS `hc_exhibitor_sync_log` (
  `sync_log_id`   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '同步日志主键',
  `cursor_from`   VARCHAR(64)     DEFAULT NULL            COMMENT '本次同步起始增量游标（null=全量起点）',
  `next_cursor`   VARCHAR(64)     DEFAULT NULL            COMMENT '适配器返回的下次游标（可空）',
  `status`        VARCHAR(16)     NOT NULL DEFAULT 'success' COMMENT '同步状态：success=成功/degraded=未接入跳过/failed=调用失败',
  `total_count`   INT             NOT NULL DEFAULT 0      COMMENT '本次拉取条目总数',
  `created_count` INT             NOT NULL DEFAULT 0      COMMENT '新建展商条目数（source_exhibitor_id 未命中）',
  `updated_count` INT             NOT NULL DEFAULT 0      COMMENT '更新展商条目数（source_exhibitor_id 命中）',
  `skipped_count` INT             NOT NULL DEFAULT 0      COMMENT '跳过条目数（缺源 ID / 缺名称等无法落地）',
  `failed_count`  INT             NOT NULL DEFAULT 0      COMMENT '失败条目数（单条异常，不影响其余与前台已有数据）',
  `message`       VARCHAR(512)    DEFAULT NULL            COMMENT '同步结果摘要 / 降级原因 / 异常摘要',
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '同步执行时间',
  PRIMARY KEY (`sync_log_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='老展商一键同步日志';
