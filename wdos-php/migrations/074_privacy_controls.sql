-- v109.126 (Azeez, 21 Dec 2026: "implement what is missing" in section 10B, D01 to D08, of the Four-Video Office Execution Checklist).
--  * consents: each person's separate, versioned choices (purpose, yes/no, notice version, language, where, when). History is kept.
--  * privacy_switches: optional processing (email open/click tracking, gentle reminders, meeting recording, AI minutes) per country,
--    with a global default. Off unless HQ switches it on.
--  * privacy_register: one table for the data protection registers HQ keeps: country legal profiles (D01, 10A L01/L06), service
--    providers and transfers (D04), processing inventory (D02), rights requests (D06), incidents (D07), government requests (D08),
--    elections (D08) and staff access reviews (D07). The fields of each kind are defined in lib/privacy_fns.php.
--  * two-step sign-in for HQ staff (D07): an authenticator app code after the password or Google; sessions remember it was done.
-- Additive only. Rollback: DROP TABLE consents, privacy_switches, privacy_register; the added columns can stay (defaults, ignored).
CREATE TABLE IF NOT EXISTS consents (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  purpose VARCHAR(40) NOT NULL,
  granted TINYINT NOT NULL,
  notice_version VARCHAR(20) NOT NULL DEFAULT '',
  lang VARCHAR(5) NOT NULL DEFAULT '',
  source VARCHAR(20) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY consents_user (user_id, purpose, id)
);
CREATE TABLE IF NOT EXISTS privacy_switches (
  feature VARCHAR(40) NOT NULL,
  country_code VARCHAR(2) NOT NULL DEFAULT '',
  state VARCHAR(4) NOT NULL,
  updated_by BIGINT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (feature, country_code)
);
CREATE TABLE IF NOT EXISTS privacy_register (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(20) NOT NULL,
  country_code VARCHAR(2) NOT NULL DEFAULT '',
  user_id BIGINT NULL,
  data MEDIUMTEXT NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT '',
  due_at DATETIME NULL,
  done_at DATETIME NULL,
  alerted_at DATETIME NULL,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  updated_by BIGINT NULL,
  updated_at DATETIME NOT NULL,
  KEY privacy_register_kind (kind, status, due_at),
  KEY privacy_register_user (user_id)
);
ALTER TABLE users ADD COLUMN two_step_secret VARCHAR(64) NULL;
ALTER TABLE users ADD COLUMN two_step_on TINYINT NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN two_step_codes TEXT NULL;
ALTER TABLE sessions ADD COLUMN mfa_ok TINYINT NOT NULL DEFAULT 0;
