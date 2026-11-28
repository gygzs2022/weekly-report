-- ============================================================
-- 周报系统 数据库升级脚本（v1.0.0 → v1.1.0）
-- 用途：把旧版数据库补齐到当前版本需要的表与字段
-- 特点：只新增、不删除数据，可以重复执行
-- 执行方式：宝塔 → 数据库 → 管理(phpMyAdmin) → 选择库 → SQL → 粘贴执行
--          或命令行：mysql -u 用户名 -p 库名 < upgrade-1.1.0.sql
-- ============================================================
SET NAMES utf8mb4;

-- ---------- 1. 报告增加「外部来源标识」（多维表格同步去重用） ----------
-- 若已存在会报 1060 Duplicate column name，属正常，忽略即可
ALTER TABLE reports ADD COLUMN source_ref varchar(128) DEFAULT NULL COMMENT '外部来源标识（如飞书多维表格 record_id）' AFTER snapshot_json;
ALTER TABLE reports ADD KEY idx_source_ref (source_ref);

-- ---------- 2. 通知自动化规则 ----------
CREATE TABLE IF NOT EXISTS notify_rules (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL COMMENT '规则名称',
  rule_type varchar(32) NOT NULL COMMENT 'pending_reminder/submit_notice/approve_notice/reject_notice',
  type_id int unsigned NOT NULL DEFAULT 0 COMMENT '报表类型，0=全部',
  trigger_day tinyint NOT NULL DEFAULT 0 COMMENT '周期内第几天 1=周一..7=周日，0=用截止偏移',
  trigger_time varchar(5) DEFAULT '15:00' COMMENT '触发时刻 HH:MM',
  offset_hours int NOT NULL DEFAULT 0 COMMENT '截止前 N 小时触发',
  target varchar(32) NOT NULL DEFAULT 'missing' COMMENT 'missing=未提交的人，manager=直属上级，owner=本人',
  scope_type varchar(16) NOT NULL DEFAULT 'all' COMMENT 'all=全公司/dept=指定部门/user=指定人员',
  scope_dept_ids varchar(500) DEFAULT NULL COMMENT '指定部门 id（含下级）',
  scope_user_ids varchar(1000) DEFAULT NULL COMMENT '指定人员 id',
  channels varchar(64) NOT NULL DEFAULT 'feishu,site' COMMENT 'feishu,site',
  template text COMMENT '消息模板，支持 {姓名}{周期}{截止时间}{链接}{公司}{未提交人数}{意见}',
  enabled tinyint NOT NULL DEFAULT 1,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_type (rule_type, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='通知自动化规则';

-- ---------- 3. 通知发送记录 ----------
CREATE TABLE IF NOT EXISTS notify_logs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  rule_id int unsigned NOT NULL DEFAULT 0,
  period_id int unsigned NOT NULL DEFAULT 0,
  user_id int unsigned NOT NULL DEFAULT 0,
  rule_type varchar(32) DEFAULT NULL,
  channel varchar(16) DEFAULT NULL,
  status varchar(16) DEFAULT NULL COMMENT 'ok/fail/skip',
  message varchar(500) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dedup (rule_id, period_id, user_id, rule_type),
  KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='通知发送记录';

-- ---------- 4. 老库可能缺的通知规则范围字段（新库已包含在上面的建表里） ----------
-- 若已存在会报 1060，忽略即可
ALTER TABLE notify_rules ADD COLUMN scope_type varchar(16) NOT NULL DEFAULT 'all';
ALTER TABLE notify_rules ADD COLUMN scope_dept_ids varchar(500) DEFAULT NULL;
ALTER TABLE notify_rules ADD COLUMN scope_user_ids varchar(1000) DEFAULT NULL;

-- ---------- 5. 定时任务密钥（不存在时写入一个） ----------
INSERT IGNORE INTO sys_settings (setting_key, setting_value) VALUES ('cron_key', REPLACE(UUID(), '-', ''));
INSERT IGNORE INTO sys_settings (setting_key, setting_value) VALUES ('site_url', '');

-- ---------- 6. 当前版本标记 ----------
INSERT INTO sys_settings (setting_key, setting_value) VALUES ('version', '1.1.0')
  ON DUPLICATE KEY UPDATE setting_value = '1.1.0';


-- ---------- 7. 组织架构支持三级：集团 → 公司 → 部门 ----------
-- 若已存在会报 1060 Duplicate column name，属正常，忽略即可
ALTER TABLE sys_departments ADD COLUMN node_type varchar(16) NOT NULL DEFAULT 'dept' COMMENT 'group=集团/company=公司/dept=部门' AFTER parent_id;
UPDATE sys_departments SET node_type = 'company' WHERE is_company = 1 AND (node_type IS NULL OR node_type = 'dept');

-- ---------- 8. 飞书组织架构同步用字段 ----------
-- 若已存在会报 1060，属正常
ALTER TABLE sys_departments ADD COLUMN feishu_dept_id varchar(64) DEFAULT NULL COMMENT '飞书部门 open_department_id';

-- ---------- 9. 部门别名（多维表格里的简称映射） ----------
-- 若已存在会报 1060，属正常
ALTER TABLE sys_departments ADD COLUMN alias varchar(255) DEFAULT NULL COMMENT '别名（外部系统里的叫法，逗号分隔）';

-- ---------- 10. 每周汇总消息的收件人字段 ----------
-- 若已存在会报 1060，属正常
ALTER TABLE notify_rules ADD COLUMN receiver_user_ids varchar(1000) DEFAULT NULL COMMENT '汇总消息收件人（每周汇总用）';

-- 完成后：后台 → 数据同步 → 测试连接