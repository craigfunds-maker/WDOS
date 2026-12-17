-- v109.120 (Azeez, 17 Dec 2026): the leaders' document repository and its reminders, the HQ staff activity log, and quiet
-- hours for phone notifications. Additive only. To roll back:
--   DROP TABLE leader_doc_meta; DROP TABLE leader_doc_nudges; DROP TABLE staff_audit; ALTER TABLE push_outbox DROP COLUMN send_after;
-- What each file sent to leaders is about and why it matters (written by HQ, or drafted by the AI and marked so).
CREATE TABLE IF NOT EXISTS leader_doc_meta (
  announcement_id BIGINT NOT NULL,
  file_id BIGINT NOT NULL,
  why TEXT NULL,
  why_by VARCHAR(10) NOT NULL DEFAULT '',
  summary TEXT NULL,
  summary_at DATETIME NULL,
  updated_by BIGINT NULL,
  updated_at DATETIME NULL,
  PRIMARY KEY (announcement_id, file_id)
) DEFAULT CHARSET=utf8mb4;
-- Each reminder a leader received about a file she has not opened, so she is never reminded too often.
CREATE TABLE IF NOT EXISTS leader_doc_nudges (
  user_id BIGINT NOT NULL,
  announcement_id BIGINT NOT NULL,
  file_id BIGINT NOT NULL,
  times INT NOT NULL DEFAULT 0,
  last_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, announcement_id, file_id),
  KEY ldn_last (last_at)
) DEFAULT CHARSET=utf8mb4;
-- Every change an HQ staff login makes, whatever the page: who, what, when and the answer WDOS gave. No form contents are kept.
CREATE TABLE IF NOT EXISTS staff_audit (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT NOT NULL,
  method VARCHAR(8) NOT NULL,
  path VARCHAR(255) NOT NULL,
  what VARCHAR(190) NOT NULL DEFAULT '',
  status SMALLINT NOT NULL DEFAULT 200,
  ip VARCHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY sa_actor (actor_id, created_at),
  KEY sa_when (created_at)
) DEFAULT CHARSET=utf8mb4;
-- A phone notification that is not urgent waits for her morning when it would arrive at night where she lives.
ALTER TABLE push_outbox ADD COLUMN send_after DATETIME NULL;
