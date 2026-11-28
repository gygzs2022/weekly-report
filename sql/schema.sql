-- 周报系统数据库结构（MySQL 5.7+ / utf8mb4）
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ========== 1. 系统与设置 ==========
CREATE TABLE IF NOT EXISTS sys_settings (
  setting_key varchar(64) NOT NULL,
  setting_value mediumtext,
  remark varchar(255) DEFAULT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统设置';

CREATE TABLE IF NOT EXISTS sys_notify_rules (
  id int unsigned NOT NULL AUTO_INCREMENT,
  event varchar(64) NOT NULL,
  event_name varchar(64) DEFAULT NULL,
  channels varchar(64) DEFAULT 'site',
  template text,
  receivers varchar(255) DEFAULT NULL,
  enabled tinyint NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_event (event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='通知规则';

CREATE TABLE IF NOT EXISTS sys_audit_logs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  user_id int unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL,
  target_type varchar(32) DEFAULT NULL,
  target_id int unsigned DEFAULT 0,
  detail text,
  ip varchar(64) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user (user_id),
  KEY idx_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='操作日志';

-- ========== 2. 组织与权限 ==========
CREATE TABLE IF NOT EXISTS sys_departments (
  id int unsigned NOT NULL AUTO_INCREMENT,
  parent_id int unsigned NOT NULL DEFAULT 0,
  node_type varchar(16) NOT NULL DEFAULT 'dept' COMMENT 'group=集团/company=公司/dept=部门',
  feishu_dept_id varchar(64) DEFAULT NULL COMMENT '飞书部门 open_department_id',
  alias varchar(255) DEFAULT NULL COMMENT '别名（外部系统里的叫法，逗号分隔）',
  name varchar(64) NOT NULL,
  code varchar(32) DEFAULT NULL,
  leader_id int unsigned NOT NULL DEFAULT 0,
  path varchar(255) DEFAULT NULL,
  sort_no int NOT NULL DEFAULT 0,
  status tinyint NOT NULL DEFAULT 1,
  is_company tinyint NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_parent (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='部门';

CREATE TABLE IF NOT EXISTS sys_levels (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(32) NOT NULL,
  weight int NOT NULL DEFAULT 0,
  is_manager tinyint NOT NULL DEFAULT 0,
  sort_no int NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='岗位级别';

CREATE TABLE IF NOT EXISTS sys_users (
  id int unsigned NOT NULL AUTO_INCREMENT,
  username varchar(64) NOT NULL,
  password_hash varchar(255) DEFAULT NULL,
  name varchar(64) NOT NULL,
  phone varchar(32) DEFAULT NULL,
  email varchar(128) DEFAULT NULL,
  avatar varchar(255) DEFAULT NULL,
  dept_id int unsigned NOT NULL DEFAULT 0,
  position varchar(64) DEFAULT NULL,
  level_id int unsigned NOT NULL DEFAULT 0,
  manager_id int unsigned NOT NULL DEFAULT 0,
  feishu_open_id varchar(64) DEFAULT NULL,
  feishu_user_id varchar(64) DEFAULT NULL,
  status tinyint NOT NULL DEFAULT 1,
  need_report tinyint NOT NULL DEFAULT 1,
  hire_date date DEFAULT NULL,
  leave_date date DEFAULT NULL,
  is_admin tinyint NOT NULL DEFAULT 0,
  last_login_at datetime DEFAULT NULL,
  last_login_ip varchar(64) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_username (username),
  KEY idx_dept (dept_id),
  KEY idx_manager (manager_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户';

CREATE TABLE IF NOT EXISTS sys_roles (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  code varchar(32) NOT NULL,
  remark varchar(255) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='角色';

CREATE TABLE IF NOT EXISTS sys_role_perms (
  role_id int unsigned NOT NULL,
  perm_code varchar(64) NOT NULL,
  PRIMARY KEY (role_id, perm_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='角色权限';

CREATE TABLE IF NOT EXISTS sys_user_roles (
  user_id int unsigned NOT NULL,
  role_id int unsigned NOT NULL,
  PRIMARY KEY (user_id, role_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户角色';

CREATE TABLE IF NOT EXISTS sys_data_scopes (
  id int unsigned NOT NULL AUTO_INCREMENT,
  role_id int unsigned NOT NULL DEFAULT 0,
  user_id int unsigned NOT NULL DEFAULT 0,
  scope_type varchar(32) NOT NULL DEFAULT 'self',
  dept_ids varchar(512) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_role (role_id),
  KEY idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='数据范围';

CREATE TABLE IF NOT EXISTS org_history (
  id int unsigned NOT NULL AUTO_INCREMENT,
  user_id int unsigned NOT NULL,
  dept_id int unsigned NOT NULL DEFAULT 0,
  dept_name varchar(64) DEFAULT NULL,
  position varchar(64) DEFAULT NULL,
  level_id int unsigned NOT NULL DEFAULT 0,
  level_name varchar(32) DEFAULT NULL,
  manager_id int unsigned NOT NULL DEFAULT 0,
  manager_name varchar(64) DEFAULT NULL,
  effective_date date NOT NULL,
  end_date date DEFAULT NULL,
  change_type varchar(32) DEFAULT NULL,
  remark varchar(255) DEFAULT NULL,
  operator_id int unsigned NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_date (user_id, effective_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='组织履历';

CREATE TABLE IF NOT EXISTS sys_change_logs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  target_type varchar(32) NOT NULL,
  target_id int unsigned NOT NULL DEFAULT 0,
  change_type varchar(32) NOT NULL,
  before_json text,
  after_json text,
  operator_id int unsigned NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='变更日志';

-- ========== 3. 周期与日历 ==========
CREATE TABLE IF NOT EXISTS report_types (
  id int unsigned NOT NULL AUTO_INCREMENT,
  code varchar(16) NOT NULL,
  name varchar(32) NOT NULL,
  enabled tinyint NOT NULL DEFAULT 0,
  deadline_weekday tinyint NOT NULL DEFAULT 5,
  deadline_time varchar(8) NOT NULL DEFAULT '23:59',
  holiday_policy varchar(32) NOT NULL DEFAULT 'last_workday',
  allow_late tinyint NOT NULL DEFAULT 1,
  allow_withdraw tinyint NOT NULL DEFAULT 1,
  need_review tinyint NOT NULL DEFAULT 1,
  sort_no int NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uk_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报表类型';

CREATE TABLE IF NOT EXISTS periods (
  id int unsigned NOT NULL AUTO_INCREMENT,
  type_id int unsigned NOT NULL,
  year smallint NOT NULL,
  seq_no smallint NOT NULL DEFAULT 0,
  name varchar(64) NOT NULL,
  start_date date NOT NULL,
  end_date date NOT NULL,
  deadline datetime DEFAULT NULL,
  is_manual_deadline tinyint NOT NULL DEFAULT 0,
  status tinyint NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_period (type_id, year, seq_no),
  KEY idx_dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='周期';

CREATE TABLE IF NOT EXISTS holidays (
  id int unsigned NOT NULL AUTO_INCREMENT,
  year smallint NOT NULL,
  holiday_date date NOT NULL,
  day_type varchar(16) NOT NULL DEFAULT 'holiday',
  name varchar(64) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_date (holiday_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='节假日日历';

-- ========== 4. 表单与工作框架 ==========
CREATE TABLE IF NOT EXISTS form_templates (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  type_id int unsigned NOT NULL DEFAULT 0,
  dept_id int unsigned NOT NULL DEFAULT 0,
  level_id int unsigned NOT NULL DEFAULT 0,
  is_default tinyint NOT NULL DEFAULT 0,
  status tinyint NOT NULL DEFAULT 1,
  sort_no int NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='表单模板';

CREATE TABLE IF NOT EXISTS form_fields (
  id int unsigned NOT NULL AUTO_INCREMENT,
  template_id int unsigned NOT NULL,
  parent_field_id int unsigned NOT NULL DEFAULT 0,
  group_name varchar(64) DEFAULT NULL,
  label varchar(64) NOT NULL,
  field_key varchar(64) NOT NULL,
  field_type varchar(32) NOT NULL DEFAULT 'text',
  options_json text,
  required tinyint NOT NULL DEFAULT 0,
  default_value varchar(255) DEFAULT NULL,
  formula varchar(255) DEFAULT NULL,
  editable_roles_json text,
  visible_condition_json text,
  stat_enabled tinyint NOT NULL DEFAULT 0,
  col_width int NOT NULL DEFAULT 160,
  sort_no int NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_template (template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='表单字段';

CREATE TABLE IF NOT EXISTS works (
  id int unsigned NOT NULL AUTO_INCREMENT,
  parent_id int unsigned NOT NULL DEFAULT 0,
  name varchar(128) NOT NULL,
  dept_id int unsigned NOT NULL DEFAULT 0,
  level_min int unsigned NOT NULL DEFAULT 0,
  allowed_user_ids varchar(512) DEFAULT NULL,
  created_by int unsigned NOT NULL DEFAULT 0,
  type_id int unsigned NOT NULL DEFAULT 0,
  description varchar(255) DEFAULT NULL,
  status tinyint NOT NULL DEFAULT 1,
  sort_no int NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_dept (dept_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='工作框架库';

CREATE TABLE IF NOT EXISTS work_permissions (
  id int unsigned NOT NULL AUTO_INCREMENT,
  target_type varchar(16) NOT NULL DEFAULT 'work',
  target_id int unsigned NOT NULL DEFAULT 0,
  allow_type varchar(16) NOT NULL DEFAULT 'all',
  allow_ids varchar(512) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='工作项权限';

-- ========== 5. 报告与汇总 ==========
CREATE TABLE IF NOT EXISTS reports (
  id int unsigned NOT NULL AUTO_INCREMENT,
  type_id int unsigned NOT NULL,
  period_id int unsigned NOT NULL,
  user_id int unsigned NOT NULL,
  approver_id int unsigned NOT NULL DEFAULT 0,
  template_id int unsigned NOT NULL DEFAULT 0,
  title varchar(128) DEFAULT NULL,
  status varchar(16) NOT NULL DEFAULT 'draft',
  submitted_at datetime DEFAULT NULL,
  reviewed_at datetime DEFAULT NULL,
  review_comment varchar(255) DEFAULT NULL,
  deadline datetime DEFAULT NULL,
  is_late tinyint NOT NULL DEFAULT 0,
  snapshot_json text,
  source_ref varchar(128) DEFAULT NULL COMMENT '外部来源标识（如飞书多维表格 record_id）',
  values_json mediumtext,
  manager_report_id int unsigned NOT NULL DEFAULT 0,
  is_imported tinyint NOT NULL DEFAULT 0,
  import_batch_id int unsigned NOT NULL DEFAULT 0,
  source_id varchar(64) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_report (period_id, user_id, type_id),
  KEY idx_user (user_id),
  KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报告';

CREATE TABLE IF NOT EXISTS report_entries (
  id int unsigned NOT NULL AUTO_INCREMENT,
  report_id int unsigned NOT NULL,
  work_id int unsigned NOT NULL DEFAULT 0,
  block_type varchar(16) NOT NULL DEFAULT 'own',
  field_values_json text,
  source_report_id int unsigned NOT NULL DEFAULT 0,
  source_entry_id int unsigned NOT NULL DEFAULT 0,
  is_edited_by_manager tinyint NOT NULL DEFAULT 0,
  entry_status varchar(16) NOT NULL DEFAULT 'open',
  sort_no int NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_report (report_id),
  KEY idx_source (source_entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报告条目';

CREATE TABLE IF NOT EXISTS entry_logs (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  entry_id int unsigned NOT NULL,
  report_id int unsigned NOT NULL DEFAULT 0,
  operator_id int unsigned NOT NULL DEFAULT 0,
  action varchar(16) NOT NULL,
  before_json text,
  after_json text,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_entry (entry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='条目留痕';

CREATE TABLE IF NOT EXISTS report_approvals (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  report_id int unsigned NOT NULL,
  approver_id int unsigned NOT NULL,
  action varchar(16) NOT NULL,
  comment varchar(255) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_report (report_id),
  KEY idx_approver (approver_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='审批记录';

CREATE TABLE IF NOT EXISTS report_versions (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  report_id int unsigned NOT NULL,
  version_no int NOT NULL DEFAULT 1,
  action varchar(24) NOT NULL DEFAULT 'submit',
  snapshot_json mediumtext,
  operator_id int unsigned NOT NULL DEFAULT 0,
  operator_name varchar(64) DEFAULT NULL,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_report (report_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='报告版本快照';

CREATE TABLE IF NOT EXISTS report_comments (
  id int unsigned NOT NULL AUTO_INCREMENT,
  report_id int unsigned NOT NULL,
  user_id int unsigned NOT NULL,
  content text,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_report (report_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='批注';

-- ========== 6. 看板与指标 ==========
CREATE TABLE IF NOT EXISTS metrics (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  field_key varchar(64) NOT NULL,
  agg varchar(16) NOT NULL DEFAULT 'sum',
  scope varchar(16) NOT NULL DEFAULT 'entry',
  dept_ids varchar(512) DEFAULT NULL,
  user_ids varchar(512) DEFAULT NULL,
  type_id int unsigned NOT NULL DEFAULT 0,
  unit varchar(16) DEFAULT NULL,
  format varchar(16) DEFAULT NULL,
  compare_last tinyint NOT NULL DEFAULT 0,
  sort_no int NOT NULL DEFAULT 0,
  status tinyint NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='指标卡';

CREATE TABLE IF NOT EXISTS dashboards (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  dash_type varchar(16) NOT NULL DEFAULT 'cockpit',
  layout_json text,
  status tinyint NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='看板';

-- ========== 7. 通知 / 飞书 / 导入 ==========
CREATE TABLE IF NOT EXISTS notifications (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  user_id int unsigned NOT NULL,
  ntype varchar(32) NOT NULL DEFAULT 'system',
  title varchar(128) NOT NULL,
  content text,
  link varchar(255) DEFAULT NULL,
  is_read tinyint NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_read (user_id, is_read)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='站内通知';

CREATE TABLE IF NOT EXISTS sys_feishu (
  id int unsigned NOT NULL AUTO_INCREMENT,
  app_id varchar(64) DEFAULT NULL,
  app_secret varchar(128) DEFAULT NULL,
  enabled tinyint NOT NULL DEFAULT 0,
  sync_dept tinyint NOT NULL DEFAULT 0,
  sync_user tinyint NOT NULL DEFAULT 0,
  last_sync_at datetime DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='飞书配置';

CREATE TABLE IF NOT EXISTS import_batches (
  id int unsigned NOT NULL AUTO_INCREMENT,
  file_name varchar(255) DEFAULT NULL,
  total_rows int NOT NULL DEFAULT 0,
  ok_rows int NOT NULL DEFAULT 0,
  fail_rows int NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL DEFAULT 'done',
  operator_id int unsigned NOT NULL DEFAULT 0,
  log_json mediumtext,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  rolled_back_at datetime DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='导入批次';

CREATE TABLE IF NOT EXISTS sys_user_perms (
  user_id int unsigned NOT NULL,
  perm_code varchar(64) NOT NULL,
  granted_by int unsigned NOT NULL DEFAULT 0,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, perm_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='个人权限授权';

SET FOREIGN_KEY_CHECKS = 1;
-- ========== 32. 通知自动化规则 ==========
CREATE TABLE IF NOT EXISTS notify_rules (
  id int unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL COMMENT '规则名称',
  rule_type varchar(32) NOT NULL COMMENT 'pending_reminder/submit_notice/approve_notice/reject_notice',
  type_id int unsigned NOT NULL DEFAULT 0 COMMENT '报表类型，0=全部',
  trigger_day tinyint NOT NULL DEFAULT 0 COMMENT '周期内第几天 1=周一..7=周日，0=用截止偏移',
  trigger_time varchar(5) DEFAULT '15:00' COMMENT '触发时刻 HH:MM',
  offset_hours int NOT NULL DEFAULT 0 COMMENT '截止前 N 小时触发（trigger_day=0 时生效）',
  target varchar(32) NOT NULL DEFAULT 'missing' COMMENT 'missing=未提交的人，manager=直属上级，owner=本人',
  scope_type varchar(16) NOT NULL DEFAULT 'all' COMMENT 'all=全公司/dept=指定部门/user=指定人员',
  scope_dept_ids varchar(500) DEFAULT NULL COMMENT '指定部门 id（含下级）',
  scope_user_ids varchar(1000) DEFAULT NULL COMMENT '指定人员 id',
  channels varchar(64) NOT NULL DEFAULT 'feishu,site' COMMENT 'feishu,site',
  receiver_user_ids varchar(1000) DEFAULT NULL COMMENT '汇总消息收件人（每周汇总用）',
  template text COMMENT '消息模板，支持 {姓名}{周期}{截止时间}{链接}{公司}{未提交人数}{意见}',
  enabled tinyint NOT NULL DEFAULT 1,
  created_at datetime DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_type (rule_type, enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='通知自动化规则';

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