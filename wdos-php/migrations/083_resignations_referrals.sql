-- v109.142: resignations recorded by HQ, and referral progress.
-- A resignation ends exactly one thing on its effective date: a leader's seat, an Envoy role, a Friend of WODDI role, or the whole
-- membership. Every count in WDOS then follows from the records themselves (open seats, active accounts), so the figures stay right.
-- `changes` keeps what was changed so that HQ can undo a mistake. Rollback: DROP TABLE resignations;

CREATE TABLE IF NOT EXISTS resignations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT NOT NULL,
  role VARCHAR(12) NOT NULL,                         -- leader, envoy, friend, member
  position_code VARCHAR(40) NOT NULL DEFAULT '',
  network VARCHAR(8) NOT NULL DEFAULT '',
  country_code CHAR(2) NULL,
  place VARCHAR(160) NOT NULL DEFAULT '',            -- the seat's place, for the register
  effective_on DATE NOT NULL,
  received_on DATE NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',
  source VARCHAR(20) NOT NULL DEFAULT 'letter',      -- letter, email, whatsapp, call, meeting, other
  letter_file_id BIGINT NULL,
  changes TEXT NULL,
  recorded_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  undone_at DATETIME NULL,
  undone_by BIGINT NULL,
  KEY ix_resign_user (user_id),
  KEY ix_resign_when (effective_on, role),
  KEY ix_resign_country (country_code, effective_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE users SET hq_features=CONCAT(hq_features, ',referrals,resignations')
 WHERE hq_features IS NOT NULL AND hq_features<>'' AND FIND_IN_SET('referrals', hq_features)=0;
