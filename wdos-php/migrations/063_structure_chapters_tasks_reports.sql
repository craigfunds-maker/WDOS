-- v109.71 (3 Dec 2026): Azeez's request of 3 Dec with the Global Leadership and Geographical Expansion Framework,
-- the Chapter-Level Structure and Operational Framework, and the Monthly Reporting and Task Assignment templates.
-- Additive only: new tables and new columns with defaults. Rollback: the new tables can be dropped and the new columns
-- ignored; nothing existing is renamed or removed. The two onboarding steps are switched off, not deleted.

-- 1. Onboarding: "Draft my first 30/60/90-day plan" and "Open the reporting templates" are no longer onboarding steps.
UPDATE onboarding_steps SET is_active=0 WHERE code IN ('plan','templates') OR title LIKE 'Draft my first 30/60/90%' OR title LIKE 'Open the reporting templates%';

-- 2. The local names of the four levels below the country, per country. WDOS ships a default for every country;
--    a row here is HQ's own wording for one country and level.
CREATE TABLE IF NOT EXISTS world_level_names (
  country_code CHAR(2) NOT NULL,
  level VARCHAR(20) NOT NULL,
  label VARCHAR(80) NOT NULL,
  updated_by BIGINT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (country_code, level)
);

-- 3. Chapters: the seven chapter types, the host (institution, profession, enterprise, faith community, association),
--    and the proposal that established it.
ALTER TABLE chapters ADD COLUMN chapter_type VARCHAR(16) NOT NULL DEFAULT 'geographical';
ALTER TABLE chapters ADD COLUMN host_name VARCHAR(190) NOT NULL DEFAULT '';
ALTER TABLE chapters ADD COLUMN proposal_id BIGINT NULL;
CREATE TABLE IF NOT EXISTS chapter_proposals (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  proposed_by BIGINT NOT NULL,
  network VARCHAR(8) NOT NULL,
  chapter_type VARCHAR(16) NOT NULL,
  name VARCHAR(190) NOT NULL,
  host_name VARCHAR(190) NOT NULL DEFAULT '',
  country_code CHAR(2) NOT NULL,
  state_region VARCHAR(120) NOT NULL DEFAULT '',
  lga VARCHAR(120) NOT NULL DEFAULT '',
  community VARCHAR(120) NOT NULL DEFAULT '',
  purpose VARCHAR(2000) NOT NULL DEFAULT '',
  expected_members INT NOT NULL DEFAULT 0,
  proposed_leader_id BIGINT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'submitted',
  screening_note VARCHAR(1000) NOT NULL DEFAULT '',
  decided_by BIGINT NULL,
  decided_at DATETIME NULL,
  chapter_id BIGINT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_cp_status (status),
  KEY ix_cp_place (country_code, state_region, lga, community)
);

-- 4. HQ task assignments (the Task Assignment Template): one assignment becomes one task per leader it reaches.
CREATE TABLE IF NOT EXISTS task_campaigns (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  network VARCHAR(8) NOT NULL DEFAULT 'both',
  level VARCHAR(20) NOT NULL DEFAULT 'all',
  coverage VARCHAR(20) NOT NULL DEFAULT 'global',
  coverage_cc CHAR(2) NOT NULL DEFAULT '',
  coverage_state VARCHAR(120) NOT NULL DEFAULT '',
  coverage_lga VARCHAR(120) NOT NULL DEFAULT '',
  coverage_community VARCHAR(120) NOT NULL DEFAULT '',
  coverage_chapter BIGINT NULL,
  assign_to VARCHAR(12) NOT NULL DEFAULT 'all',
  people VARCHAR(4000) NOT NULL DEFAULT '',
  instructions MEDIUMTEXT NOT NULL,
  due_on DATE NULL,
  priority VARCHAR(8) NOT NULL DEFAULT 'normal',
  submission VARCHAR(16) NOT NULL DEFAULT 'written_files',
  files VARCHAR(400) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  created_by BIGINT NOT NULL,
  assigned_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_tc_status (status)
);
ALTER TABLE tasks ADD COLUMN campaign_id BIGINT NULL;
ALTER TABLE tasks ADD COLUMN submission VARCHAR(16) NOT NULL DEFAULT '';
ALTER TABLE tasks ADD COLUMN submitted_at DATETIME NULL;
ALTER TABLE tasks ADD COLUMN resubmissions INT NOT NULL DEFAULT 0;
CREATE INDEX ix_tasks_campaign ON tasks (campaign_id);
-- every change to a task, kept: created, started, submitted, under review, returned, approved, extended, reassigned
CREATE TABLE IF NOT EXISTS task_history (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  task_id BIGINT NOT NULL,
  campaign_id BIGINT NULL,
  user_id BIGINT NULL,
  action VARCHAR(20) NOT NULL,
  detail VARCHAR(600) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_th_task (task_id),
  KEY ix_th_campaign (campaign_id)
);

-- 5. Monthly reports: when the reviewer opened it (Under Review), and the acknowledgement sent to the leader.
ALTER TABLE report_instances ADD COLUMN review_opened_at DATETIME NULL;
ALTER TABLE report_instances ADD COLUMN acknowledged_at DATETIME NULL;

-- 6. The AI executive summary on the HQ dashboard, kept so the page opens at once.
CREATE TABLE IF NOT EXISTS ai_exec_summaries (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(40) NOT NULL DEFAULT 'hq',
  figures MEDIUMTEXT NOT NULL,
  summary MEDIUMTEXT NOT NULL,
  source VARCHAR(12) NOT NULL DEFAULT 'rules',
  created_at DATETIME NOT NULL,
  KEY ix_aes_scope (scope, id)
);
