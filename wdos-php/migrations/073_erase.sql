-- v109.125 (Azeez, 21 Dec 2026): "user must be able to delete their account/data".
--  * A member, leader or envoy deletes her own account and personal data in WDOS. She confirms with her PIN or password
--    (or a fresh Google sign-in). Deletion is scheduled 14 days ahead; signing in again within those days cancels it.
--  * On the day, WDOS erases her personal data: her profile is replaced by "Deleted member", her photo, sign-ins, devices,
--    notifications, learning, tracking, votes and answers are removed; work records (reports, tasks, meetings) stay without her name.
--  * A super administrator can run the same erasure at once for a privacy request received by email.
--  * The privacy and data policy's keeping periods are applied by the timer (old tracking events, read notifications, and
--    withdrawn accounts after 24 months).
-- Additive only. Rollback: the columns can stay (NULL by default and ignored by older code); DROP INDEX users_erase_at.
ALTER TABLE users ADD COLUMN erase_at DATETIME NULL;
ALTER TABLE users ADD COLUMN erase_requested_at DATETIME NULL;
ALTER TABLE users ADD COLUMN erased_at DATETIME NULL;
CREATE INDEX users_erase_at ON users (erase_at);
