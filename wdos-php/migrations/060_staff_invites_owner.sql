-- v109.65: HQ staff invitations by email, a protected owner account, and the kill switch (lockdown).
-- staff_invites keeps only a hash of each invitation link, so the table never holds a link someone could use.
-- users.is_owner marks the one account no other administrator can change, suspend, demote or delete. The first active
-- super administrator becomes the owner; the owner can hand it over later in HQ > Staff and logins.
-- users.locked_by_lockdown marks the logins the kill switch switched off, so they can be switched back on one by one.
-- Rollback: DROP TABLE staff_invites; ALTER TABLE users DROP COLUMN is_owner, DROP COLUMN locked_by_lockdown. No other table changes.
CREATE TABLE IF NOT EXISTS staff_invites (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  first_name VARCHAR(80) NOT NULL DEFAULT '',
  role VARCHAR(20) NOT NULL DEFAULT 'hq_admin',
  features TEXT NULL,
  designation VARCHAR(160) NOT NULL DEFAULT '',
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  invited_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  sent_count INT NOT NULL DEFAULT 0,
  accepted_at DATETIME NULL,
  accepted_user_id BIGINT NULL,
  accepted_with VARCHAR(16) NOT NULL DEFAULT '',
  revoked_at DATETIME NULL,
  revoked_by BIGINT NULL,
  UNIQUE KEY uq_staff_invite_token (token_hash),
  KEY ix_staff_invite_email (email)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE users ADD COLUMN is_owner TINYINT NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN locked_by_lockdown TINYINT NOT NULL DEFAULT 0;
UPDATE users u JOIN (SELECT MIN(id) id FROM users WHERE role='super_admin' AND status='active') m ON m.id=u.id SET u.is_owner=1 WHERE NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE is_owner=1) x);
