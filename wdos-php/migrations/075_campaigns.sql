-- v109.127 (Azeez, 21 Dec 2026): the four Founder's videos and the seasonal greetings (Video packs 1 to 4).
--  * eng_items.first_after_h: when the first gentle reminder goes (48 hours by default; Video 1 asks for 72).
--  * ann_forms.ack_text: what WDOS tells a leader, in the app and by email, once she sends the form (next steps).
--  * campaigns: a public page for one video (Videos 2 to 4), with its own link and QR code per channel, and the form that goes
--    with it: membership registration, African leadership interest, diaspora leadership interest, or none.
--  * campaign_stats: counts only (visits, plays, how far watched, form opened, submitted) per day and channel. No name, no
--    address, no IP, no cookie: nobody can be followed from these numbers.
--  * intakes and intake_log: what someone sent through a campaign form, its reference, the network and country it was routed to,
--    its stage (received, screening, interview, approved, declined...) with time, reason and who changed it. Never an appointment
--    by itself: HQ decides.
-- Additive only. Rollback: DROP TABLE campaigns, campaign_stats, intakes, intake_log; the two added columns can stay (defaults).
ALTER TABLE eng_items ADD COLUMN first_after_h INT NOT NULL DEFAULT 48;
ALTER TABLE ann_forms ADD COLUMN ack_text TEXT NULL;
CREATE TABLE IF NOT EXISTS campaigns (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL,
  title VARCHAR(190) NOT NULL,
  kind VARCHAR(16) NOT NULL DEFAULT 'video',
  network VARCHAR(8) NOT NULL DEFAULT '',
  video_id BIGINT NULL,
  intro TEXT NULL,
  cta VARCHAR(190) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  is_test TINYINT NOT NULL DEFAULT 0,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY camp_code (code)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS campaign_stats (
  campaign_id BIGINT NOT NULL,
  day DATE NOT NULL,
  channel VARCHAR(16) NOT NULL,
  event VARCHAR(16) NOT NULL,
  n INT NOT NULL DEFAULT 0,
  PRIMARY KEY (campaign_id, day, channel, event)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS intakes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(16) NOT NULL,
  campaign_id BIGINT NULL,
  kind VARCHAR(16) NOT NULL,
  network VARCHAR(8) NOT NULL DEFAULT '',
  network_choice VARCHAR(8) NOT NULL DEFAULT '',
  age_group VARCHAR(8) NOT NULL DEFAULT '',
  full_name VARCHAR(160) NOT NULL,
  contact_method VARCHAR(8) NOT NULL DEFAULT 'email',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  country_code VARCHAR(2) NOT NULL DEFAULT '',
  region VARCHAR(120) NOT NULL DEFAULT '',
  district VARCHAR(120) NOT NULL DEFAULT '',
  community VARCHAR(120) NOT NULL DEFAULT '',
  lang VARCHAR(5) NOT NULL DEFAULT 'en',
  chapter_status VARCHAR(12) NOT NULL DEFAULT '',
  chapter_name VARCHAR(160) NOT NULL DEFAULT '',
  interest VARCHAR(24) NOT NULL DEFAULT '',
  motivation TEXT NULL,
  capacity TEXT NULL,
  languages VARCHAR(190) NOT NULL DEFAULT '',
  notice_version VARCHAR(20) NOT NULL DEFAULT '',
  channel VARCHAR(16) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'received',
  status_at DATETIME NOT NULL,
  assigned_to BIGINT NULL,
  user_id BIGINT NULL,
  dedupe_hash CHAR(64) NOT NULL,
  submissions INT NOT NULL DEFAULT 1,
  is_test TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY in_ref (ref),
  UNIQUE KEY in_dedupe (kind, dedupe_hash),
  KEY in_kind (kind, status),
  KEY in_country (country_code, network),
  KEY in_camp (campaign_id),
  KEY in_updated (updated_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS intake_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  intake_id BIGINT NOT NULL,
  at DATETIME NOT NULL,
  by_id BIGINT NULL,
  status VARCHAR(16) NOT NULL,
  note VARCHAR(600) NOT NULL DEFAULT '',
  KEY il_intake (intake_id, at)
) DEFAULT CHARSET=utf8mb4;
