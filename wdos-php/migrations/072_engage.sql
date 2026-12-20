-- v109.124 (Azeez, 20 Dec 2026): what HQ sends to the networks reaches and is followed.
--  * Announcements carry a large video (kept on disk, outside the web) with captions in each leader's language, polls and a form.
--  * Who it goes to: WGMN or WNNN leaders or members, envoys, HQ staff, in any mix (audience_groups), narrowed by place as before.
--  * Everyone it reaches also gets it by email in her language; HQ sees, per person, delivery, email opened or clicked, seen in WDOS,
--    video watched (quarters), captions language, poll answered, form filled, confirmed read, and the reminders WDOS sent.
--  * The same tracking covers the minutes of WDOS Live meetings.
-- Additive only. Rollback: DROP TABLE ann_videos, ann_video_cues, ann_polls, ann_poll_votes, ann_forms, ann_form_answers,
--   ann_item_texts, eng_items, eng_recipients, eng_events; the added columns can stay (they have defaults and are ignored by older code).
ALTER TABLE announcements ADD COLUMN audience_groups VARCHAR(120) NOT NULL DEFAULT '';
ALTER TABLE announcements ADD COLUMN smart_followup TINYINT NOT NULL DEFAULT 0;
ALTER TABLE announcements ADD COLUMN auto_translate TINYINT NOT NULL DEFAULT 0;
ALTER TABLE announcement_texts ADD COLUMN auto TINYINT NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS ann_videos (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  announcement_id BIGINT NULL,
  title VARCHAR(190) NOT NULL DEFAULT '',
  file_name VARCHAR(190) NOT NULL DEFAULT '',
  mime VARCHAR(80) NOT NULL DEFAULT 'video/mp4',
  size BIGINT NOT NULL DEFAULT 0,
  received BIGINT NOT NULL DEFAULT 0,
  pieces INT NOT NULL DEFAULT 0,
  seconds INT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'uploading',
  speech_lang VARCHAR(5) NOT NULL DEFAULT 'en',
  captions VARCHAR(12) NOT NULL DEFAULT 'none',
  has_poster TINYINT NOT NULL DEFAULT 0,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY av_ann (announcement_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_video_cues (
  video_id BIGINT NOT NULL,
  lang VARCHAR(5) NOT NULL,
  seq INT NOT NULL,
  start_ms INT NOT NULL,
  end_ms INT NOT NULL,
  text VARCHAR(400) NOT NULL,
  PRIMARY KEY (video_id, lang, seq)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_polls (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  announcement_id BIGINT NULL,
  question VARCHAR(400) NOT NULL,
  options TEXT NOT NULL,
  multi TINYINT NOT NULL DEFAULT 0,
  show_results TINYINT NOT NULL DEFAULT 1,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ap_ann (announcement_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_poll_votes (
  poll_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  choice VARCHAR(120) NOT NULL,
  voted_at DATETIME NOT NULL,
  PRIMARY KEY (poll_id, user_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_forms (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  announcement_id BIGINT NULL,
  title VARCHAR(190) NOT NULL,
  intro TEXT NOT NULL,
  questions MEDIUMTEXT NOT NULL,
  closes_at DATETIME NULL,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY af_ann (announcement_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_form_answers (
  form_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  answers MEDIUMTEXT NOT NULL,
  answered_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (form_id, user_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ann_item_texts (
  owner VARCHAR(8) NOT NULL,
  owner_id BIGINT NOT NULL,
  lang VARCHAR(5) NOT NULL,
  json MEDIUMTEXT NOT NULL,
  PRIMARY KEY (owner, owner_id, lang)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS eng_items (
  kind VARCHAR(16) NOT NULL,
  ref_id BIGINT NOT NULL,
  title VARCHAR(190) NOT NULL,
  sent_at DATETIME NOT NULL,
  smart TINYINT NOT NULL DEFAULT 1,
  tracked_email TINYINT NOT NULL DEFAULT 1,
  created_by BIGINT NULL,
  PRIMARY KEY (kind, ref_id),
  KEY ei_sent (sent_at)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS eng_recipients (
  kind VARCHAR(16) NOT NULL,
  ref_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  langs VARCHAR(40) NOT NULL DEFAULT '',
  token CHAR(24) NOT NULL,
  email_status VARCHAR(16) NOT NULL DEFAULT '',
  reminders TINYINT NOT NULL DEFAULT 0,
  last_reminder_at DATETIME NULL,
  PRIMARY KEY (kind, ref_id, user_id),
  UNIQUE KEY er_token (token),
  KEY er_user (user_id, last_reminder_at)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS eng_events (
  kind VARCHAR(16) NOT NULL,
  ref_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  event VARCHAR(24) NOT NULL,
  detail VARCHAR(40) NOT NULL DEFAULT '',
  first_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  times INT NOT NULL DEFAULT 1,
  PRIMARY KEY (kind, ref_id, user_id, event, detail),
  KEY ee_item (kind, ref_id, event)
) DEFAULT CHARSET=utf8mb4;
