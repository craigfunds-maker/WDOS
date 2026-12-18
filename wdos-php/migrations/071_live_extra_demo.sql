-- v109.122 (Azeez, 18 Dec 2026): WDOS Live polls, breakout rooms and recording; the WDOS demo (HQ staff test every feature as a
-- volunteer would, in a demo country, without touching real leaders). Additive only. To roll back:
--   DROP TABLE live_poll_votes; DROP TABLE live_polls; DROP TABLE live_recordings;
--   ALTER TABLE live_participants DROP COLUMN room; ALTER TABLE users DROP COLUMN is_demo, DROP COLUMN demo_mail_to;
CREATE TABLE IF NOT EXISTS live_polls (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  question VARCHAR(400) NOT NULL,
  options TEXT NOT NULL,
  multi TINYINT NOT NULL DEFAULT 0,
  anonymous TINYINT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  shared TINYINT NOT NULL DEFAULT 0,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  opened_at DATETIME NULL,
  closed_at DATETIME NULL,
  KEY lpo_meeting (meeting_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS live_poll_votes (
  poll_id BIGINT NOT NULL,
  participant_id BIGINT NOT NULL,
  choice VARCHAR(200) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (poll_id, participant_id)
) DEFAULT CHARSET=utf8mb4;
-- A recording: the host's browser films the meeting and sends it in short pieces; the file is kept in the private storage folder.
CREATE TABLE IF NOT EXISTS live_recordings (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  started_by BIGINT NULL,
  mime VARCHAR(60) NOT NULL DEFAULT 'video/webm',
  bytes BIGINT NOT NULL DEFAULT 0,
  pieces INT NOT NULL DEFAULT 0,
  seconds INT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'recording',
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  KEY lr_meeting (meeting_id)
) DEFAULT CHARSET=utf8mb4;
ALTER TABLE live_participants ADD COLUMN room INT NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN is_demo TINYINT NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN demo_mail_to VARCHAR(190) NOT NULL DEFAULT '';
