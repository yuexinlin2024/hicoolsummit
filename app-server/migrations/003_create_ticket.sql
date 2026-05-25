-- US-007 票务域建表：票种 / 门票实例 / 持票关系（三层多票模型）
--
-- 约定（沿用 001/002 既有风格）：
--   - 统一前缀 hc_；各表以 hc_user.user_id / 本域主键关联（不加硬 FK 约束，仅建索引并在注释标注关系，
--     避免跨文件迁移顺序耦合）。
--   - 可翻译文本字段（name/description/benefit）以 {zh,en} JSON 存储；MySQL 5.7 的 JSON 列【不可设默认值】，
--     故必填多语言列用 `JSON NOT NULL`（由应用层写入），可空多语言列与对象列（theme_colors）用 `JSON DEFAULT NULL`。
--   - 【三层多票模型·AC】票种(ticket_type 元数据/价格/权益/主题色) → 门票实例(ticket_instance 逐张唯一票号/二维码/有效期/状态)
--     → 持票关系(user_ticket_relation 账号↔实例)。一账号可持有多张门票（user_ticket_relation.user_id 非唯一），
--     一张门票实例至多归属一个账号（user_ticket_relation 对 ticket_instance_id 唯一）。
--   - 票种主题色（theme_colors）按持有票种后台配置，前台票面渲染不写死，未配置回退默认主题（US-041）；
--     非多语言数据，存配置对象 JSON（如 {"primary":"#...","text":"#..."} 或按端 {"h5":..,"mp":..,"pc":..}）。
--   - supplier_ticket_code 为票务供应商票种编码，对接票务适配层同步（US-013）；default_role_code 为票种→角色映射，
--     供 US-012 角色解析（票种映射来源）使用。
--   - 幂等：CREATE TABLE IF NOT EXISTS，可重复执行。

-- 票种（元数据：名称/说明/权益文案、价格、主题色、供应商映射、默认角色；前台购票页 US-037 / 我的门票 US-041 消费）。
CREATE TABLE IF NOT EXISTS `hc_ticket_type` (
  `ticket_type_id`       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '票种主键',
  `supplier_ticket_code` VARCHAR(64)     DEFAULT NULL            COMMENT '票务供应商票种编码（对接票务适配层 US-013 同步映射）',
  `default_role_code`    VARCHAR(32)     DEFAULT NULL            COMMENT '票种→默认角色映射（供 US-012 角色解析，如 audience/speaker）',
  `name`                 JSON            NOT NULL                COMMENT '票种名称 {zh,en}',
  `description`          JSON            DEFAULT NULL            COMMENT '票种说明 {zh,en}（AC 的 desc 文案，可空）',
  `benefit`              JSON            DEFAULT NULL            COMMENT '票种权益说明 {zh,en}（我的门票权益弹层，可空）',
  `theme_colors`         JSON            DEFAULT NULL            COMMENT '票面主题色配置对象（应用层写入，未配回退默认主题 US-041；非多语言）',
  `price`                DECIMAL(10,2)   DEFAULT NULL            COMMENT '票价（购票页 US-037 展示；可空表示面议/未定）',
  `sort_order`           INT             NOT NULL DEFAULT 0      COMMENT '排序权重（升序，越小越前）',
  `enabled`              TINYINT         NOT NULL DEFAULT 1      COMMENT '是否启用：1=启用，0=停用（停用不在购票页展示）',
  `created_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`ticket_type_id`),
  KEY `idx_supplier_code` (`supplier_ticket_code`),
  KEY `idx_enabled_sort` (`enabled`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='票种';

-- 门票实例（逐张实例：唯一票号、入场二维码、持票人、有效期、状态；我的门票 US-041 按实例逐张展示不去重）。
CREATE TABLE IF NOT EXISTS `hc_ticket_instance` (
  `ticket_instance_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '门票实例主键',
  `ticket_no`          VARCHAR(64)     NOT NULL                COMMENT '票号（唯一，逐张实例标识）',
  `ticket_type_id`     BIGINT UNSIGNED NOT NULL                COMMENT '票种 id（关联 hc_ticket_type.ticket_type_id，决定主题色/权益/名称）',
  `holder_name`        VARCHAR(128)    DEFAULT NULL            COMMENT '持票人姓名（票面展示）',
  `qr_code`            VARCHAR(512)    DEFAULT NULL            COMMENT '入场二维码内容/URL',
  `start_at`           DATETIME        DEFAULT NULL            COMMENT '有效期起',
  `end_at`             DATETIME        DEFAULT NULL            COMMENT '有效期止',
  `status`             VARCHAR(16)     NOT NULL DEFAULT 'valid' COMMENT '门票状态：valid=有效/used=已使用/expired=已过期/void=作废（票面有效状态条）',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`ticket_instance_id`),
  UNIQUE KEY `uniq_ticket_no` (`ticket_no`),
  KEY `idx_ticket_type_id` (`ticket_type_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='门票实例';

-- 持票关系（账号 ↔ 门票实例；一账号多张门票 = user_id 非唯一，一实例至多归属一账号 = ticket_instance_id 唯一）。
CREATE TABLE IF NOT EXISTS `hc_user_ticket_relation` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '主键',
  `user_id`            BIGINT UNSIGNED NOT NULL                COMMENT '持票用户 id（关联 hc_user.user_id；一账号可持多张门票，非唯一）',
  `ticket_instance_id` BIGINT UNSIGNED NOT NULL                COMMENT '门票实例 id（关联 hc_ticket_instance.ticket_instance_id）',
  `bind_status`        VARCHAR(16)     NOT NULL DEFAULT 'bound' COMMENT '绑定状态：bound=已绑定/unbound=已解绑/transferred=已转移',
  `bind_at`            DATETIME        DEFAULT NULL            COMMENT '绑定时间',
  `created_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at`         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_ticket_instance` (`ticket_instance_id`),
  KEY `idx_user_bind` (`user_id`, `bind_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='持票关系（账号↔门票实例，支持一账号多张门票）';
