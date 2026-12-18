-- v109.121 (Azeez, 18 Dec 2026): WDOS Live, video meetings and voice calls inside WDOS, separate from the existing meetings
-- (meetings, meeting_*) and voice calls (voice_calls, voice_group*), which are not touched. Additive only. To roll back:
--   DROP TABLE live_minutes_texts; DROP TABLE live_transcript; DROP TABLE live_events; DROP TABLE live_attendance;
--   DROP TABLE live_participants; DROP TABLE live_guest_invites; DROP TABLE live_meetings;
CREATE TABLE IF NOT EXISTS live_meetings (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(16) NOT NULL,
  passcode VARCHAR(12) NOT NULL,
  kind VARCHAR(8) NOT NULL DEFAULT 'video',
  title VARCHAR(190) NOT NULL,
  agenda TEXT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  host_id BIGINT NOT NULL,
  audience VARCHAR(400) NOT NULL DEFAULT '',
  country_code VARCHAR(4) NOT NULL DEFAULT '',
  flier_key VARCHAR(120) NOT NULL DEFAULT '',
  flier_mime VARCHAR(40) NOT NULL DEFAULT '',
  instant TINYINT NOT NULL DEFAULT 0,
  waiting_room TINYINT NOT NULL DEFAULT 1,
  allow_guests TINYINT NOT NULL DEFAULT 1,
  mute_on_entry TINYINT NOT NULL DEFAULT 1,
  ai_minutes TINYINT NOT NULL DEFAULT 1,
  locked TINYINT NOT NULL DEFAULT 0,
  settings VARCHAR(400) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'scheduled',
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  minutes_status VARCHAR(12) NOT NULL DEFAULT 'none',
  minutes_md MEDIUMTEXT NULL,
  minutes_note VARCHAR(400) NOT NULL DEFAULT '',
  minutes_at DATETIME NULL,
  minutes_sent INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  UNIQUE KEY lm_code (code),
  KEY lm_when (status, starts_at)
) DEFAULT CHARSET=utf8mb4;
-- People invited by email who have no WDOS account.
CREATE TABLE IF NOT EXISTS live_guest_invites (
  meeting_id BIGINT NOT NULL,
  email VARCHAR(190) NOT NULL,
  name VARCHAR(160) NOT NULL DEFAULT '',
  PRIMARY KEY (meeting_id, email)
) DEFAULT CHARSET=utf8mb4;
-- Everyone in the room (or waiting to be let in): WDOS accounts and guests alike. The token proves who is calling.
CREATE TABLE IF NOT EXISTS live_participants (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  name VARCHAR(160) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  token_hash CHAR(64) NOT NULL,
  device VARCHAR(64) NOT NULL DEFAULT '',
  role VARCHAR(10) NOT NULL DEFAULT 'attendee',
  state VARCHAR(10) NOT NULL DEFAULT 'waiting',
  audio_on TINYINT NOT NULL DEFAULT 0,
  video_on TINYINT NOT NULL DEFAULT 0,
  sharing TINYINT NOT NULL DEFAULT 0,
  hand_at DATETIME NULL,
  pub_session VARCHAR(80) NOT NULL DEFAULT '',
  sub_session VARCHAR(80) NOT NULL DEFAULT '',
  tracks VARCHAR(400) NOT NULL DEFAULT '',
  first_joined_at DATETIME NULL,
  joined_at DATETIME NULL,
  last_seen_at DATETIME NULL,
  left_at DATETIME NULL,
  seconds INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY lp_meeting (meeting_id, state),
  KEY lp_user (meeting_id, user_id)
) DEFAULT CHARSET=utf8mb4;
-- Attendance: one row for every stretch a person was in the room.
CREATE TABLE IF NOT EXISTS live_attendance (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  participant_id BIGINT NOT NULL,
  user_id BIGINT NULL,
  joined_at DATETIME NOT NULL,
  left_at DATETIME NULL,
  KEY la_meeting (meeting_id),
  KEY la_open (participant_id, left_at)
) DEFAULT CHARSET=utf8mb4;
-- Chat, reactions, host commands and (for small calls without the relay) connection messages between two browsers.
CREATE TABLE IF NOT EXISTS live_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  kind VARCHAR(10) NOT NULL,
  from_pid BIGINT NULL,
  to_pid BIGINT NULL,
  body MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL,
  KEY le_poll (meeting_id, id)
) DEFAULT CHARSET=utf8mb4;
-- What was said, line by line, with who said it, for the minutes and the live captions.
CREATE TABLE IF NOT EXISTS live_transcript (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  meeting_id BIGINT NOT NULL,
  participant_id BIGINT NULL,
  name VARCHAR(160) NOT NULL DEFAULT '',
  at_ms INT NOT NULL DEFAULT 0,
  text TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY lt_meeting (meeting_id, at_ms)
) DEFAULT CHARSET=utf8mb4;
-- The minutes in each leader's language.
CREATE TABLE IF NOT EXISTS live_minutes_texts (
  meeting_id BIGINT NOT NULL,
  lang VARCHAR(8) NOT NULL,
  md MEDIUMTEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (meeting_id, lang)
) DEFAULT CHARSET=utf8mb4;
