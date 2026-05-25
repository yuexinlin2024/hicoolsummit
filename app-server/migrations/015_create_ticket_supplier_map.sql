-- US-106 票务域建表：供应商票种映射 / 异常映射记录（hc_ticket_supplier_map）
--
-- 约定（沿用 003 票务建表风格）：
--   - 本表是【供应商内部标识 ↔ 票种】的显式映射注册表，与 hc_ticket_type.supplier_ticket_code
--     （票种自带主码，US-038 findTicketTypeBySupplierCode 消费）职责【互补】：
--       · hc_ticket_type.supplier_ticket_code = 票种创建时绑定的主供应商码；
--       · hc_ticket_supplier_map              = 多渠道/多供应商码 → 票种 的映射注册 + 【未映射异常】记录。
--   - 一个供应商码至多一条记录（supplier_ticket_code UNIQUE，写入走 upsert）；
--   - ticket_type_id 为映射目标票种（关联 hc_ticket_type.ticket_type_id；NULL = 异常/未映射，运营需补映射）；
--     沿用既有「仅建索引不加硬 FK 约束」风格，避免跨文件迁移顺序耦合。
--   - status：mapped=已映射 / exception=异常未映射（US-038 兜底链路遇未映射码记录、admin US-087 查看处理）；
--   - hit_count：异常映射累计遇到次数（运营按热度优先补映射）；last_seen_at：最近一次遇到时间；
--   - remark：运营备注（单语言纯文本 → VARCHAR，同 hc_invite_record.remark / hc_stage.remark 口径）。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

CREATE TABLE IF NOT EXISTS `hc_ticket_supplier_map` (
  `map_id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT   COMMENT '映射记录主键',
  `supplier_ticket_code` VARCHAR(64)     NOT NULL                  COMMENT '供应商内部标识（唯一，对接票务适配层 US-013 同步）',
  `ticket_type_id`       BIGINT UNSIGNED DEFAULT NULL              COMMENT '映射目标票种（关联 hc_ticket_type.ticket_type_id；NULL=异常未映射）',
  `status`               VARCHAR(16)     NOT NULL DEFAULT 'mapped' COMMENT '映射状态：mapped=已映射 / exception=异常未映射',
  `hit_count`            INT UNSIGNED    NOT NULL DEFAULT 0        COMMENT '异常累计命中次数（运营按热度补映射）',
  `remark`               VARCHAR(255)    DEFAULT NULL              COMMENT '运营备注（单语言）',
  `last_seen_at`         DATETIME        DEFAULT NULL              COMMENT '最近一次遇到时间（异常映射记录）',
  `created_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`map_id`),
  UNIQUE KEY `uniq_supplier_code` (`supplier_ticket_code`),
  KEY `idx_status` (`status`),
  KEY `idx_ticket_type` (`ticket_type_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='供应商票种映射 / 异常映射记录（US-106）';
