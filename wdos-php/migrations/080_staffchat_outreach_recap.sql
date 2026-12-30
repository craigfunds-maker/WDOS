-- v109.138 (Azeez, 30 Dec 2026).
--  * staff_threads, staff_msgs, staff_reads: HQ staff chat. A direct conversation between two staff logins, and one team
--    conversation for all HQ staff. Messages carry text, links and files (the files are the WDOS document store, doc_files).
--  * voice_calls.video: a call between two people with video as well as sound (1) or sound only (0, as before).
--  * outreach_*: partner outreach to organisations (the Global Organisation Contacts list): the organisations, each email
--    campaign, every email sent with its own token (opened, links clicked, delivered, bounced, replied), the clicks, the
--    answers organisations give on their WDOS response page, and HQ's notes (replies received by email, calls).
--  * learn_nudges: each reminder HQ sends a leader about the Personal Development Courses.
--  * mne_checks: what the Monitoring & Evaluation Officer verified (a report, a task, a programme): verified or queried, with her note.
--  * live_recordings.kind / offset_ms / dur_ms: 'part' (what the host's browser sent), 'full' (all parts of a meeting joined into
--    one video by WDOS) or 'recap' (the short highlight video). offset_ms is where a part starts in the meeting; dur_ms its length.
--  * live_meetings.recap_json: the meeting recap (executive summary, who said what with the moment in the video, actions).
--  * live_meetings.minutes_transcript now defaults to 0: the minutes PDF gives the important points, not every word.
--  * Staff roles: the Programme, Monitoring & Evaluation Officer opens every area needed to monitor, verify and evaluate, and
--    the new Monitoring area (M&E dashboard, leader learning) is added to the roles that supervise leaders, and the new Outreach
--    area (partner emails) to the Heads, Communications and the Social Media Officer.
-- Additive. Rollback: the new tables and columns can stay; v109.137 does not read them. To undo the staff area change, set
-- users.hq_features back from the Staff structure page.
CREATE TABLE IF NOT EXISTS staff_threads (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL DEFAULT 'direct',
  lo_id BIGINT NOT NULL DEFAULT 0,
  hi_id BIGINT NOT NULL DEFAULT 0,
  title VARCHAR(160) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  last_at DATETIME NULL,
  last_sender BIGINT NULL,
  last_snippet VARCHAR(200) NOT NULL DEFAULT '',
  UNIQUE KEY st_pair (kind, lo_id, hi_id),
  KEY st_last (last_at)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS staff_msgs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  thread_id BIGINT NOT NULL,
  sender_id BIGINT NOT NULL,
  body TEXT NOT NULL,
  files VARCHAR(600) NOT NULL DEFAULT '',
  reply_to BIGINT NULL,
  created_at DATETIME NOT NULL,
  deleted_at DATETIME NULL,
  KEY sm_thread (thread_id, id),
  KEY sm_sender (sender_id, created_at)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS staff_reads (
  thread_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  last_id BIGINT NOT NULL DEFAULT 0,
  active_at DATETIME NULL,
  PRIMARY KEY (thread_id, user_id)
) DEFAULT CHARSET=utf8mb4;
ALTER TABLE voice_calls ADD COLUMN video TINYINT NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS outreach_orgs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  list_name VARCHAR(40) NOT NULL DEFAULT '',
  country VARCHAR(120) NOT NULL DEFAULT '',
  country_code CHAR(2) NOT NULL DEFAULT '',
  name VARCHAR(250) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  office VARCHAR(300) NOT NULL DEFAULT '',
  network_fit VARCHAR(10) NOT NULL DEFAULT '',
  research_status VARCHAR(40) NOT NULL DEFAULT '',
  outreach_level VARCHAR(60) NOT NULL DEFAULT '',
  approach TEXT NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  opted_out_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  KEY oo_email (email),
  KEY oo_country (country_code),
  KEY oo_status (status)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS outreach_campaigns (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  reply_to VARCHAR(190) NOT NULL DEFAULT '',
  audience TEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  per_hour INT NOT NULL DEFAULT 60,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  is_test TINYINT NOT NULL DEFAULT 0
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS outreach_sends (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT NOT NULL,
  org_id BIGINT NOT NULL,
  email VARCHAR(190) NOT NULL,
  token CHAR(24) NOT NULL,
  lang CHAR(2) NOT NULL DEFAULT 'en',
  status VARCHAR(12) NOT NULL DEFAULT 'queued',
  error VARCHAR(300) NOT NULL DEFAULT '',
  message_id VARCHAR(190) NOT NULL DEFAULT '',
  attempts INT NOT NULL DEFAULT 0,
  queued_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  delivered_at DATETIME NULL,
  opened_at DATETIME NULL,
  opens INT NOT NULL DEFAULT 0,
  clicked_at DATETIME NULL,
  clicks INT NOT NULL DEFAULT 0,
  bounced_at DATETIME NULL,
  bounce VARCHAR(40) NOT NULL DEFAULT '',
  replied_at DATETIME NULL,
  responded_at DATETIME NULL,
  UNIQUE KEY os_token (token),
  UNIQUE KEY os_once (campaign_id, org_id),
  KEY os_status (campaign_id, status),
  KEY os_msg (message_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS outreach_clicks (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  send_id BIGINT NOT NULL,
  link VARCHAR(40) NOT NULL,
  at DATETIME NOT NULL,
  KEY oc_send (send_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS outreach_responses (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  send_id BIGINT NULL,
  org_id BIGINT NOT NULL,
  choice VARCHAR(30) NOT NULL,
  contact_name VARCHAR(160) NOT NULL DEFAULT '',
  contact_role VARCHAR(160) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  message TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY or_org (org_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS outreach_notes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  org_id BIGINT NOT NULL,
  send_id BIGINT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'note',
  note TEXT NOT NULL,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  KEY on_org (org_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS mne_checks (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(16) NOT NULL,
  ref_id BIGINT NOT NULL,
  result VARCHAR(16) NOT NULL,
  note TEXT NULL,
  checked_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  KEY mc_ref (kind, ref_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS learn_nudges (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  sent_by BIGINT NULL,
  status VARCHAR(16) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ln_user (user_id, created_at)
) DEFAULT CHARSET=utf8mb4;
ALTER TABLE live_recordings ADD COLUMN kind VARCHAR(10) NOT NULL DEFAULT 'part';
ALTER TABLE live_recordings ADD COLUMN offset_ms BIGINT NULL;
ALTER TABLE live_recordings ADD COLUMN dur_ms BIGINT NULL;
ALTER TABLE live_meetings ADD COLUMN recap_json MEDIUMTEXT NULL;
ALTER TABLE live_meetings MODIFY COLUMN minutes_transcript TINYINT NOT NULL DEFAULT 0;
UPDATE live_meetings SET minutes_transcript=0;
UPDATE users SET hq_features='members,structure,chapters,referrals,reports,tasks,strategy,programmes,documents,campaigns,monitoring' WHERE staff_role='me_officer' AND role='hq_admin';
UPDATE users SET hq_features=CONCAT(hq_features, ',monitoring') WHERE staff_role IN ('admin_head','field_head','wnnn_lead','wgmn_lead') AND role='hq_admin' AND hq_features IS NOT NULL AND hq_features<>'' AND FIND_IN_SET('monitoring', hq_features)=0;
UPDATE users SET hq_features=CONCAT(hq_features, ',outreach') WHERE staff_role IN ('admin_head','field_head','comms_lead','social_it') AND role='hq_admin' AND hq_features IS NOT NULL AND hq_features<>'' AND FIND_IN_SET('outreach', hq_features)=0
