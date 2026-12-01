-- v109.62: HQ dashboard figures follow the official leadership list (Azeez, 1 Dec 2026). A seat can be kept but left out of
-- the dashboard counts, with the reason, by a super administrator; it is shown on the dashboard and can be counted again.
-- Rollback: ALTER TABLE seats DROP COLUMN dashboard_hidden, DROP COLUMN dashboard_note. Nothing else reads them.
ALTER TABLE seats ADD COLUMN dashboard_hidden TINYINT NOT NULL DEFAULT 0;
ALTER TABLE seats ADD COLUMN dashboard_note VARCHAR(190) NOT NULL DEFAULT '';
