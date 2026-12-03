-- v109.68: the Founder's review of 2 Dec 2026, areas 24 to 40 and the corrections to the first 23 (Azeez, 3 Dec 2026).
-- New records: strategic targets, programmes (with checklists, participants, budgets, impact), resource requests,
-- stakeholders, official letters, policies and their acknowledgements, corrective actions, Institute cohorts,
-- re-engagement nudges and the Founder's daily briefing. Columns added: appointment kit and orientation on seats and users,
-- controlled archiving of people, versions and approval on archive documents, review of machine translations, and the
-- resolution of failed emails.
-- Data impact: none of the existing rows change. Rollback: drop the tables below and the added columns; no existing data
-- depends on them. Indexes are on the columns the dashboards filter by (status, country, year, owner, due date).
CREATE TABLE IF NOT EXISTS targets (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  area VARCHAR(40) NOT NULL DEFAULT 'leadership',
  network VARCHAR(8) NOT NULL DEFAULT '',
  scope VARCHAR(12) NOT NULL DEFAULT 'country',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  level VARCHAR(24) NOT NULL DEFAULT '',
  metric VARCHAR(16) NOT NULL DEFAULT 'manual',
  target_value INT NULL,
  baseline INT NOT NULL DEFAULT 0,
  start_on DATE NOT NULL,
  due_on DATE NOT NULL,
  owner_id BIGINT NULL,
  notes TEXT NULL,
  source VARCHAR(190) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY ix_targets_status (status, due_on)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS target_updates (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  target_id BIGINT NOT NULL,
  value INT NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  by_id BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_tu_target (target_id, id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS programmes (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(24) NOT NULL DEFAULT '',
  name VARCHAR(190) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'country',
  network VARCHAR(8) NOT NULL DEFAULT '',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  state_region VARCHAR(120) NOT NULL DEFAULT '',
  year SMALLINT NOT NULL,
  objectives TEXT NULL,
  description TEXT NULL,
  start_on DATE NULL,
  end_on DATE NULL,
  venue VARCHAR(190) NOT NULL DEFAULT '',
  officer_id BIGINT NULL,
  expected_participants INT NOT NULL DEFAULT 0,
  expected_outcomes TEXT NULL,
  actual_outcomes TEXT NULL,
  evaluation TEXT NULL,
  evaluation_score TINYINT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'draft',
  submitted_by BIGINT NULL,
  submitted_at DATETIME NULL,
  decided_by BIGINT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(1000) NOT NULL DEFAULT '',
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  evaluated_at DATETIME NULL,
  report_file_id BIGINT NULL,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY ix_prog_status (status, year),
  KEY ix_prog_place (country_code, state_region, year)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS programme_items (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programme_id BIGINT NOT NULL,
  title VARCHAR(300) NOT NULL,
  owner_id BIGINT NULL,
  due_on DATE NULL,
  done_at DATETIME NULL,
  done_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pi_prog (programme_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS programme_people (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programme_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  name VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  category VARCHAR(40) NOT NULL DEFAULT 'participant',
  attended TINYINT NOT NULL DEFAULT 0,
  registered_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_pp_prog (programme_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS programme_budget (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programme_id BIGINT NOT NULL,
  item VARCHAR(300) NOT NULL,
  amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency VARCHAR(4) NOT NULL DEFAULT 'NGN',
  created_at DATETIME NOT NULL,
  KEY ix_pb_prog (programme_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS programme_impact (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programme_id BIGINT NOT NULL,
  indicator VARCHAR(32) NOT NULL,
  value INT NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  entered_by BIGINT NOT NULL,
  entered_at DATETIME NOT NULL,
  verified_by BIGINT NULL,
  verified_at DATETIME NULL,
  KEY ix_imp_prog (programme_id),
  KEY ix_imp_ind (indicator, verified_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS resource_requests (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  programme_id BIGINT NULL,
  title VARCHAR(190) NOT NULL,
  purpose TEXT NULL,
  amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  currency VARCHAR(4) NOT NULL DEFAULT 'NGN',
  network VARCHAR(8) NOT NULL DEFAULT '',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  requested_by BIGINT NOT NULL,
  requested_at DATETIME NOT NULL,
  policy_ack TINYINT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'submitted',
  decided_by BIGINT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(1000) NOT NULL DEFAULT '',
  disbursed_at DATETIME NULL,
  accounted_at DATETIME NULL,
  accounted_note TEXT NULL,
  evidence_file_id BIGINT NULL,
  KEY ix_rr_status (status, requested_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS stakeholders (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  kind VARCHAR(24) NOT NULL DEFAULT 'institution',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  state_region VARCHAR(120) NOT NULL DEFAULT '',
  contact_name VARCHAR(190) NOT NULL DEFAULT '',
  contact_title VARCHAR(190) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  network VARCHAR(8) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'identified',
  owner_id BIGINT NOT NULL,
  next_follow_up DATE NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  archived_at DATETIME NULL,
  KEY ix_sh_owner (owner_id),
  KEY ix_sh_follow (next_follow_up)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS stakeholder_events (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  stakeholder_id BIGINT NULL,
  kind VARCHAR(16) NOT NULL DEFAULT 'note',
  happened_on DATE NOT NULL,
  summary TEXT NOT NULL,
  by_id BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_se_sh (stakeholder_id),
  KEY ix_se_by (by_id, happened_on)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS letters (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(24) NOT NULL DEFAULT 'general',
  recipient_id BIGINT NOT NULL,
  subject VARCHAR(250) NOT NULL,
  body TEXT NOT NULL,
  status VARCHAR(14) NOT NULL DEFAULT 'draft',
  needs_reply TINYINT NOT NULL DEFAULT 0,
  ref_kind VARCHAR(24) NOT NULL DEFAULT '',
  ref_id BIGINT NULL,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  approved_by BIGINT NULL,
  approved_at DATETIME NULL,
  sent_at DATETIME NULL,
  read_at DATETIME NULL,
  responded_at DATETIME NULL,
  response_note VARCHAR(1000) NOT NULL DEFAULT '',
  KEY ix_letters_rec (recipient_id, status),
  KEY ix_letters_status (status, created_at),
  KEY ix_letters_ref (ref_kind, ref_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS policies (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  version INT NOT NULL DEFAULT 1,
  audience VARCHAR(12) NOT NULL DEFAULT 'leaders',
  active TINYINT NOT NULL DEFAULT 1,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_policy_code (code)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS policy_acks (
  policy_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  version INT NOT NULL,
  acked_at DATETIME NOT NULL,
  PRIMARY KEY (policy_id, user_id, version)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS corrective_actions (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  subject VARCHAR(250) NOT NULL,
  detail TEXT NULL,
  ref_kind VARCHAR(24) NOT NULL DEFAULT '',
  ref_id BIGINT NULL,
  owner_id BIGINT NOT NULL,
  due_on DATE NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'open',
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  closed_at DATETIME NULL,
  closed_note VARCHAR(1000) NOT NULL DEFAULT '',
  KEY ix_ca_status (status, due_on),
  KEY ix_ca_owner (owner_id, status)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cohorts (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  network VARCHAR(8) NOT NULL DEFAULT '',
  recruitment_target INT NOT NULL DEFAULT 0,
  starts_on DATE NULL,
  ends_on DATE NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'recruiting',
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS cohort_people (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cohort_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  state_region VARCHAR(120) NOT NULL DEFAULT '',
  institution VARCHAR(190) NOT NULL DEFAULT '',
  stage VARCHAR(12) NOT NULL DEFAULT 'nominated',
  nominated_by BIGINT NULL,
  impact_note VARCHAR(1000) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY ix_cp_cohort (cohort_id, stage),
  KEY ix_cp_place (country_code, state_region)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS engagement_nudges (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  kind VARCHAR(24) NOT NULL,
  sent_at DATETIME NOT NULL,
  KEY ix_en_user (user_id, sent_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS briefings (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  made_on DATE NOT NULL,
  body MEDIUMTEXT NOT NULL,
  sent_to INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_briefing_day (made_on)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE seats ADD COLUMN kit_sent_at DATETIME NULL;
ALTER TABLE users ADD COLUMN orientation_done_at DATETIME NULL;
ALTER TABLE users ADD COLUMN archived_at DATETIME NULL;
ALTER TABLE users ADD COLUMN archived_by BIGINT NULL;
ALTER TABLE users ADD COLUMN archive_reason VARCHAR(500) NOT NULL DEFAULT '';
ALTER TABLE docs_items ADD COLUMN version INT NOT NULL DEFAULT 1;
ALTER TABLE docs_items ADD COLUMN approval VARCHAR(12) NOT NULL DEFAULT 'draft';
ALTER TABLE docs_items ADD COLUMN approved_by BIGINT NULL;
ALTER TABLE docs_items ADD COLUMN retention_until DATE NULL;
ALTER TABLE docs_items ADD COLUMN library_item_id BIGINT NULL;
ALTER TABLE announcement_texts ADD COLUMN reviewed_by BIGINT NULL;
ALTER TABLE announcement_texts ADD COLUMN reviewed_at DATETIME NULL;
ALTER TABLE mail_outbox ADD COLUMN resolved_at DATETIME NULL;
ALTER TABLE mail_outbox ADD COLUMN resolved_how VARCHAR(24) NOT NULL DEFAULT '';
