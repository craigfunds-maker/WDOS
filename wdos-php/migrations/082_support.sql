-- v109.141: WDOS Help and Support. Every person who uses WDOS (members, volunteer leaders, Envoys, Friends of WODDI, HQ staff, and
-- visitors who are not signed in) asks for help inside WDOS. The AI answers from WDOS's own knowledge; what it cannot answer goes to the
-- HQ desk responsible, which is emailed and notified. Every conversation, answered or escalated, is kept for the HQ dashboard.
-- Rollback: DROP TABLE support_events; DROP TABLE support_tickets; and remove 'support' from users.hq_features.

CREATE TABLE IF NOT EXISTS support_tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(20) NOT NULL,
  user_id INT NULL,                                  -- NULL for a visitor who is not signed in
  token CHAR(40) NOT NULL,                           -- the private link a visitor follows her request with
  name VARCHAR(160) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  who VARCHAR(20) NOT NULL DEFAULT 'visitor',        -- member, leader, envoy, friend, hq, visitor: what she is in WDOS when she asks
  lang VARCHAR(5) NOT NULL DEFAULT 'en',
  page VARCHAR(120) NOT NULL DEFAULT '',             -- the screen she asked from
  question TEXT NOT NULL,
  ai_answer TEXT NULL,
  ai_answered TINYINT NOT NULL DEFAULT 0,            -- the AI found an answer in WDOS's knowledge
  desk VARCHAR(30) NOT NULL DEFAULT 'general',
  urgent TINYINT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'ai',          -- ai (answered, not sent to HQ), pending, ongoing, resolved
  owner_id INT NULL,
  escalated_at DATETIME NULL,
  first_staff_at DATETIME NULL,
  resolved_at DATETIME NULL,
  resolved_by INT NULL,
  rating TINYINT NULL,                               -- 1 the answer helped, -1 it did not
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_support_ref (ref),
  UNIQUE KEY uq_support_token (token),
  KEY ix_support_user (user_id, created_at),
  KEY ix_support_queue (status, desk, owner_id),
  KEY ix_support_owner (owner_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS support_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  actor_id INT NULL,                                 -- NULL for the AI or WDOS itself
  kind VARCHAR(20) NOT NULL,                         -- question, ai, escalated, reply, staff, note, status, assigned, rating, email
  body TEXT NOT NULL,
  private TINYINT NOT NULL DEFAULT 0,                -- HQ only
  created_at DATETIME NOT NULL,
  KEY ix_support_events (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE users SET hq_features=CONCAT(hq_features, ',support')
 WHERE hq_features IS NOT NULL AND hq_features<>'' AND FIND_IN_SET('support', hq_features)=0;
