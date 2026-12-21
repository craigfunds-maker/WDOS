-- v109.128 (Azeez, 21 Dec 2026): the four Facebook ad Google Forms (WGMN and WNNN, leadership and membership) feed WDOS.
-- HQ imports a response tab (CSV) into Forms received; each person gets a WDOS sign-up link with her answers already filled in.
--  * intakes.first_name, last_name, dob: what WDOS sign-up needs, kept as she wrote them (the forms ask the date of birth).
--  * intakes.form_key: which Google Form (WGMN_LEAD, WGMN_MEMBER, WNNN_LEAD, WNNN_MEMBER); heard and referred_by: how she found WODDI.
--  * intakes.extra: the other answers (level applied for, hours, interests...), as JSON, shown to HQ.
--  * intakes.invite_token: the secret in her sign-up link that fills in her details; cleared once she has registered.
-- Additive only. Rollback: the columns can stay (all nullable or with defaults).
ALTER TABLE intakes ADD COLUMN first_name VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE intakes ADD COLUMN last_name VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE intakes ADD COLUMN dob DATE NULL;
ALTER TABLE intakes ADD COLUMN form_key VARCHAR(16) NOT NULL DEFAULT '';
ALTER TABLE intakes ADD COLUMN heard VARCHAR(80) NOT NULL DEFAULT '';
ALTER TABLE intakes ADD COLUMN referred_by VARCHAR(160) NOT NULL DEFAULT '';
ALTER TABLE intakes ADD COLUMN extra TEXT NULL;
ALTER TABLE intakes ADD COLUMN invite_token VARCHAR(48) NULL;
CREATE UNIQUE INDEX in_token ON intakes (invite_token);
