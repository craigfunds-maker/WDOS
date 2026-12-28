-- v109.136 (Azeez, 28 Dec 2026).
--  * users.staff_role: which approved WODDI HQ role a staff login holds (the roster is in lib/staff_roles.php). WDOS opens the
--    areas of that role and shows the role's work on the HQ dashboard. NULL for everyone who is not HQ staff.
--  * users.reports_to_role: when HQ changes whom a staff role reports to, the change is kept on each login of that role.
--  * thread_messages.sender_title and dm_messages.sender_title: the name and designation of the HQ person who wrote a message,
--    kept as it was when it was sent, so a leader always sees who answered her and in what role.
--  * live_recordings.part_no: a meeting recording is kept in parts of less than 20 MB each, numbered from 1.
--  * live_meetings.minutes_transcript: whether the full transcript is printed at the end of the minutes PDF (1, the default) or not.
-- Additive only. Rollback: the new columns can stay; the code of v109.135 does not read them.
ALTER TABLE users ADD COLUMN staff_role VARCHAR(40) NULL;
ALTER TABLE users ADD COLUMN reports_to_role VARCHAR(40) NULL;
ALTER TABLE thread_messages ADD COLUMN sender_title VARCHAR(250) NULL;
ALTER TABLE dm_messages ADD COLUMN sender_title VARCHAR(250) NULL;
ALTER TABLE live_recordings ADD COLUMN part_no INT NULL;
ALTER TABLE live_meetings ADD COLUMN minutes_transcript TINYINT NOT NULL DEFAULT 1
