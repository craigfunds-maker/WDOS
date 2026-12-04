-- v109.101: Ask WDOS learns from the people who use it (Azeez, 4 Dec 2026).
-- assistant_feedback: a thumbs up or down on one answer. The question and answer are kept so HQ can see what went wrong;
--   rows older than 90 days are deleted by the daily job. Only HQ reads this table.
-- assistant_teach: an answer HQ wrote for a question Ask WDOS got wrong, or any "how do I" answer HQ wants it to know.
--   It becomes part of what Ask WDOS searches (ai_vectors item_type 'kb_hq'). audience 'hq' keeps an answer to HQ only.
-- Rollback: DROP TABLE assistant_teach; DROP TABLE assistant_feedback; DELETE FROM ai_vectors WHERE item_type IN ('kb','kb_hq');
-- Nothing else reads these tables; removing them only removes the learning, Ask WDOS keeps answering.
CREATE TABLE IF NOT EXISTS assistant_feedback (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  is_hq TINYINT NOT NULL DEFAULT 0,
  lang VARCHAR(8) NOT NULL DEFAULT 'en',
  question VARCHAR(400) NOT NULL,
  answer TEXT NOT NULL,
  intent VARCHAR(30) NOT NULL DEFAULT '',
  rating TINYINT NOT NULL,
  note VARCHAR(400) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  KEY ix_af_status (status, created_at),
  KEY ix_af_user (user_id, created_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS assistant_teach (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(400) NOT NULL,
  answer TEXT NOT NULL,
  audience VARCHAR(8) NOT NULL DEFAULT 'all',
  feedback_id BIGINT NULL,
  archived TINYINT NOT NULL DEFAULT 0,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY ix_at_live (archived, updated_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
