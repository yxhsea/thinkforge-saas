-- ============================================================
-- 系统通知表 tf_sys_notice
-- 前端契约: web/src/api/module_system/notice.ts
-- 字段: notice_title / notice_type / notice_content / status / description
-- ============================================================

DROP TABLE IF EXISTS `tf_sys_notice`;
CREATE TABLE `tf_sys_notice` (
  `id`             INT           NOT NULL AUTO_INCREMENT,
  `uuid`           VARCHAR(64)   NOT NULL,
  `tenant_id`      INT           NOT NULL DEFAULT 1,
  `notice_title`   VARCHAR(255)  NOT NULL COMMENT '标题',
  `notice_type`    VARCHAR(16)   NOT NULL DEFAULT '1' COMMENT '类型 1通知 2公告',
  `notice_content` LONGTEXT      NULL     COMMENT '正文（HTML）',
  `status`         INT           NOT NULL DEFAULT 0 COMMENT '0启用 1停用',
  `description`    VARCHAR(500)  NULL     COMMENT '描述/摘要',
  `is_deleted`     TINYINT(1)    NOT NULL DEFAULT 0,
  `created_id`     INT           NULL,
  `updated_id`     INT           NULL,
  `deleted_id`     INT           NULL,
  `created_time`   DATETIME      NOT NULL,
  `updated_time`   DATETIME      NOT NULL,
  `deleted_time`   DATETIME      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uuid` (`uuid`),
  KEY `idx_tenant`      (`tenant_id`),
  KEY `idx_status`      (`status`),
  KEY `idx_type`        (`notice_type`),
  KEY `idx_is_deleted`  (`is_deleted`),
  KEY `idx_created_time`(`created_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT '系统通知公告';

-- 通知类型字典（配合前端 dictStore.getDictArray('sys_notice_type')）
INSERT INTO `tf_sys_dict_type` (`uuid`, `tenant_id`, `dict_name`, `dict_type`, `status`, `description`, `created_time`, `updated_time`)
VALUES
  (LOWER(HEX(RANDOM_BYTES(16))), 1, '通知类型', 'sys_notice_type', 0, '公告与通知区分', NOW(), NOW());

-- 字典明细
SET @dt := (SELECT id FROM tf_sys_dict_type WHERE dict_type='sys_notice_type' LIMIT 1);

INSERT INTO `tf_sys_dict_data` (`uuid`, `tenant_id`, `dict_type_id`, `dict_type`, `dict_label`, `dict_value`, `dict_sort`, `status`, `description`, `created_time`, `updated_time`)
VALUES
  (LOWER(HEX(RANDOM_BYTES(16))), 1, @dt, 'sys_notice_type', '通知', '1', 1, 0, '', NOW(), NOW()),
  (LOWER(HEX(RANDOM_BYTES(16))), 1, @dt, 'sys_notice_type', '公告', '2', 2, 0, '', NOW(), NOW());

-- 演示数据
INSERT INTO `tf_sys_notice` (`uuid`, `tenant_id`, `notice_title`, `notice_type`, `notice_content`, `status`, `description`, `created_id`, `updated_id`, `created_time`, `updated_time`)
VALUES
  (LOWER(HEX(RANDOM_BYTES(16))), 1, 'ThinkForge Pro v3.0 正式发布', '2',
   '<p>感谢一路支持，全新架构、更好体验。</p>', 0, '版本发布公告', 1, 1, NOW(), NOW()),
  (LOWER(HEX(RANDOM_BYTES(16))), 1, '每周三 22:00 系统维护', '1',
   '<p>维护期间预计中断 30 分钟，请提前保存工作。</p>', 0, '定期维护通知', 1, 1, NOW(), NOW());
