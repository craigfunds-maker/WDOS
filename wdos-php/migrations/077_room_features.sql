-- v109.134 (Azeez, 27 Dec 2026: "add the group features and ensure it works end to end and force instant messages when a message
-- drops in the group, ensure the hq can also see their conversation"). WhatsApp-style group features for the region rooms (050):
--  * room_msgs.reply_to: the chat message this one answers; mentions: the leaders named with @ (user ids, comma separated);
--    pinned_at/pinned_by: kept at the top of the room; options: a poll's choices (JSON list), kind 'poll'.
--  * room_reads.active_at: when she last had the room open, so a phone alert is not sent to someone reading it right now.
--  * room_settings: who may post (open, announce = the room's leaders only, locked = HQ only).
--  * room_mutes: a person who may not post in one room until a set time. room_reports: messages reported to leaders and HQ.
--  * room_votes: one vote per person per poll, changeable.
-- Additive only: no existing row changes meaning. Rollback: drop the four new tables; the new columns can stay (nullable or defaulted).
ALTER TABLE room_msgs ADD COLUMN reply_to BIGINT NULL;
ALTER TABLE room_msgs ADD COLUMN mentions VARCHAR(400) NOT NULL DEFAULT '';
ALTER TABLE room_msgs ADD COLUMN pinned_at DATETIME NULL;
ALTER TABLE room_msgs ADD COLUMN pinned_by BIGINT NULL;
ALTER TABLE room_msgs ADD COLUMN options TEXT NULL;
CREATE INDEX ix_room_pinned ON room_msgs (room, pinned_at);
CREATE INDEX ix_room_created ON room_msgs (created_at);
ALTER TABLE room_reads ADD COLUMN active_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS room_settings (
  room VARCHAR(190) NOT NULL PRIMARY KEY,
  mode VARCHAR(10) NOT NULL DEFAULT 'open',
  changed_by BIGINT NULL,
  changed_at DATETIME NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS room_mutes (
  room VARCHAR(190) NOT NULL,
  user_id BIGINT NOT NULL,
  until_at DATETIME NOT NULL,
  by_id BIGINT NOT NULL,
  reason VARCHAR(300) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  PRIMARY KEY (room, user_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS room_reports (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  msg_id BIGINT NOT NULL,
  room VARCHAR(190) NOT NULL,
  user_id BIGINT NOT NULL,
  reason VARCHAR(300) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL,
  handled_by BIGINT NULL,
  handled_at DATETIME NULL,
  outcome VARCHAR(20) NOT NULL DEFAULT '',
  UNIQUE KEY ux_report_once (msg_id, user_id),
  KEY ix_report_status (status, room)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS room_votes (
  msg_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  opt TINYINT NOT NULL,
  voted_at DATETIME NOT NULL,
  PRIMARY KEY (msg_id, user_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
