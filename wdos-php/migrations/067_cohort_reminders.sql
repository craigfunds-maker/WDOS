-- v109.109: Institute cohort referral drive. HQ switches reminders on for a cohort; leaders get a card, a notification and an email
-- twice a week until the cohort starts, and the people who join through a leader's link are recorded against her.
-- Additive only. To roll back: ALTER TABLE cohorts DROP COLUMN remind_on, DROP COLUMN remind_last; ALTER TABLE cohort_people DROP COLUMN source;
ALTER TABLE cohorts ADD COLUMN remind_on TINYINT NOT NULL DEFAULT 0;
ALTER TABLE cohorts ADD COLUMN remind_last DATE NULL;
ALTER TABLE cohort_people ADD COLUMN source VARCHAR(12) NOT NULL DEFAULT '';
