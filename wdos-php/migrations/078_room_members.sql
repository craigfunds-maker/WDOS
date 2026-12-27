-- v109.135 (Azeez, 27 Dec 2026, from the Founder: members join the groups, with everything the WNNN Ghana Country Lead asked for).
--  * Members' groups live in the same room_msgs table under their own room key (…#all for a country, #ch<id> for a chapter), so the
--    leaders' earlier conversations stay in the leaders' rooms and are never opened to members.
--  * room_msgs.alerted: how many phones one message alerted (shown to HQ and the group's leaders). room_reads.quiet: this person muted
--    this group's alerts (mentions still reach her). room_reacts: one reaction per person per message, stored as a word, not an emoji.
-- Additive only. Rollback: drop room_reacts; the two new columns can stay.
ALTER TABLE room_msgs ADD COLUMN alerted INT NULL;
ALTER TABLE room_reads ADD COLUMN quiet TINYINT NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS room_reacts (
  msg_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  r VARCHAR(10) NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (msg_id, user_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
