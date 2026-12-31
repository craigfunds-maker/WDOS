-- v109.140: Friends of WODDI (the Founder's implementation brief, 31 Dec 2026).
-- A Friend applies through a permanent public link, as an individual or for an organisation; Headquarters reviews; an approved Friend gets a
-- Friend ID and a dashboard to share six kinds of opportunity. A Friend role sits beside any other role the person holds (member, leader,
-- staff): it never replaces them. The organisation's record is kept apart from the person's profile.
-- Rollback: DROP the eight friend_* tables; DELETE FROM referral_links WHERE kind IN ('friend','friendlead','friendapp'). Nothing else changes.

CREATE TABLE IF NOT EXISTS friend_orgs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(250) NOT NULL,
  name_key VARCHAR(250) NOT NULL,               -- lower case, no punctuation: to spot an organisation that already exists
  org_type VARCHAR(40) NOT NULL DEFAULT '',
  country_code CHAR(2) NULL,
  purpose VARCHAR(2000) NOT NULL DEFAULT '',
  areas VARCHAR(1000) NOT NULL DEFAULT '',
  official_email VARCHAR(190) NOT NULL DEFAULT '',
  official_phone VARCHAR(60) NOT NULL DEFAULT '',
  website VARCHAR(300) NOT NULL DEFAULT '',
  contact_user_id BIGINT NULL,                  -- the one person who may act for it in WDOS; changed only by HQ
  contact_name VARCHAR(160) NOT NULL DEFAULT '',
  contact_role VARCHAR(160) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'pending', -- pending, active, paused, withdrawn
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_fo_key (name_key, country_code),
  KEY ix_fo_contact (contact_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friend_apps (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NOT NULL,                     -- FA-2026-000123: confirms receipt only
  idem_key CHAR(32) NOT NULL,                   -- one submission, one reference, however often Submit is tapped
  kind VARCHAR(12) NOT NULL,                    -- individual, institution
  user_id BIGINT NOT NULL,                      -- the applicant's WDOS account (new or existing)
  org_id BIGINT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'submitted', -- submitted, review, clarify, approved, declined, paused, withdrawn
  full_name VARCHAR(200) NOT NULL,
  country_code CHAR(2) NULL,
  lang VARCHAR(5) NOT NULL DEFAULT 'en',
  contact_method VARCHAR(12) NOT NULL DEFAULT 'email', -- email, phone, whatsapp
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  contact_verified_at DATETIME NULL,
  verify_token CHAR(40) NULL,
  interests VARCHAR(200) NOT NULL DEFAULT '',   -- the six ways to help, comma-separated codes
  areas VARCHAR(1000) NOT NULL DEFAULT '',      -- countries and places of interest: interest only, never a territory
  about VARCHAR(2000) NOT NULL DEFAULT '',
  authority_confirmed TINYINT NOT NULL DEFAULT 0,
  evidence_file_id BIGINT NULL,
  terms_version VARCHAR(20) NOT NULL DEFAULT '',
  terms_at DATETIME NULL,
  consent_updates TINYINT NOT NULL DEFAULT 0,   -- optional communications
  consent_publicity TINYINT NOT NULL DEFAULT 0, -- optional: may be asked about stories (each story still needs its own permission)
  source_kind VARCHAR(16) NOT NULL DEFAULT 'public', -- public, friend, envoy, leader, account, staff
  source_link_id BIGINT NULL,
  dup_flag VARCHAR(200) NOT NULL DEFAULT '',     -- why HQ should look for a possible duplicate (never merged by WDOS)
  owner_id BIGINT NULL,
  next_action VARCHAR(300) NOT NULL DEFAULT '',
  due_on DATE NULL,
  first_staff_at DATETIME NULL,                 -- response time is measured to here, not to the automatic receipt
  receipt_status VARCHAR(12) NOT NULL DEFAULT '', -- queued, failed, none (no email chosen)
  decided_at DATETIME NULL,
  decided_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_fa_ref (ref),
  UNIQUE KEY uq_fa_idem (idem_key),
  KEY ix_fa_user (user_id),
  KEY ix_fa_status (status, created_at),
  KEY ix_fa_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friend_app_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  app_id BIGINT NOT NULL,
  actor_id BIGINT NULL,
  kind VARCHAR(24) NOT NULL,                    -- submitted, receipt, verified, assigned, note, clarify, reply, approved, declined, paused, withdrawn, resumed, contact_changed
  body VARCHAR(4000) NOT NULL DEFAULT '',
  private TINYINT NOT NULL DEFAULT 1,           -- 0: the applicant sees it (a clarification request, a decision message)
  created_at DATETIME NOT NULL,
  KEY ix_fae (app_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friends (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  org_id BIGINT NULL,                           -- set for the authorised contact of an Institutional Friend
  app_id BIGINT NOT NULL,
  friend_code VARCHAR(20) NOT NULL,             -- FOW-NG-0001: confirms approval
  kind VARCHAR(12) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'active', -- active, paused, withdrawn, revoked
  approved_at DATETIME NOT NULL,
  approved_by BIGINT NULL,
  activated_at DATETIME NULL,                   -- first opened the Friends dashboard after approval
  ended_at DATETIME NULL,
  UNIQUE KEY uq_fr_code (friend_code),
  KEY ix_fr_user (user_id, status),
  KEY ix_fr_org (org_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friend_intros (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NOT NULL,                     -- FI-2026-000045
  friend_id BIGINT NOT NULL,
  opportunity VARCHAR(24) NOT NULL,             -- woman, leader, friend, institution, expertise, need
  desk VARCHAR(40) NOT NULL,                    -- which HQ desk owns it
  network VARCHAR(8) NOT NULL DEFAULT '',
  country_code CHAR(2) NULL,
  place VARCHAR(200) NOT NULL DEFAULT '',
  details TEXT NULL,                            -- JSON of the fields for this opportunity (never private family records)
  contact_consent TINYINT NOT NULL DEFAULT 0,   -- the person agreed to her contact details being shared
  contact_name VARCHAR(160) NOT NULL DEFAULT '',
  contact_email VARCHAR(190) NOT NULL DEFAULT '',
  contact_phone VARCHAR(40) NOT NULL DEFAULT '',
  dedupe_key CHAR(40) NOT NULL DEFAULT '',      -- the same introduction twice is kept in the history but counted once
  dup_of BIGINT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'new',    -- new, in_progress, done, closed
  owner_id BIGINT NULL,
  next_action VARCHAR(300) NOT NULL DEFAULT '',
  due_on DATE NULL,
  outcome VARCHAR(24) NOT NULL DEFAULT '',      -- member, leader, friend, partner, programme, support, none
  friend_update VARCHAR(500) NOT NULL DEFAULT '', -- what the Friend may see about it
  first_staff_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  closed_at DATETIME NULL,
  UNIQUE KEY uq_fi_ref (ref),
  KEY ix_fi_friend (friend_id, created_at),
  KEY ix_fi_desk (desk, status),
  KEY ix_fi_dedupe (dedupe_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS friend_intro_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  intro_id BIGINT NOT NULL,
  actor_id BIGINT NULL,
  kind VARCHAR(24) NOT NULL,
  body VARCHAR(4000) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_fie (intro_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the visits to the public Friends address (the personal links count their visits in referral_visits, as every WDOS link does)
CREATE TABLE IF NOT EXISTS friend_visits (
  day DATE NOT NULL,
  source VARCHAR(16) NOT NULL,                  -- public, qr
  visits INT NOT NULL DEFAULT 0,
  PRIMARY KEY (day, source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- texts HQ keeps up to date for Friends: the three sample messages and the guides (Prince replaces the drafts)
CREATE TABLE IF NOT EXISTS friend_resources (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(16) NOT NULL,                    -- sample, guide, link
  title VARCHAR(200) NOT NULL,
  body TEXT NULL,
  url VARCHAR(500) NOT NULL DEFAULT '',
  file_id BIGINT NULL,
  sort INT NOT NULL DEFAULT 0,
  active TINYINT NOT NULL DEFAULT 1,
  updated_by BIGINT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- the Friends area for the HQ staff whose work it is (the Founder's handover: Laurel, Ayo, Prince, Catherine)
UPDATE users SET hq_features = CONCAT(hq_features, ',friends') WHERE staff_role IN ('admin_head','field_head','comms_lead','social_it','me_officer','wgmn_lead','wnnn_lead','admin_ops') AND hq_features IS NOT NULL AND hq_features <> '' AND FIND_IN_SET('friends', hq_features) = 0;
