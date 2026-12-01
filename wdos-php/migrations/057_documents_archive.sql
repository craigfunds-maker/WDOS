-- v109.61: the WDOS documents archive, for the HQ dashboard only (Azeez, 1 Dec 2026: "any document that flows from WDOS
-- should be archived on WDOS, in folders, easy to search, not accessible to anyone but the HQ dashboard").
-- It replaces the v109.60 archive framework, which Azeez asked to undo. That archive was never used on the live site
-- (checked 1 Dec 2026: 0 records, 0 access grants, 0 evidence sets), so its tables are dropped.
-- Every file uploaded anywhere in WDOS (reports, tasks, meetings, leadership chats, activation evidence, old WDOS files,
-- library files and HQ uploads) gets one row here; meeting minutes are kept as text. Files are not copied: doc_files is
-- never deleted from. Library files and minutes are copied, because their originals can be deleted.
-- Rollback: DROP TABLE docs_folder_items, docs_folders, docs_items. Nothing else reads them; no other table is changed.
DROP TABLE IF EXISTS archive_requirements;
DROP TABLE IF EXISTS archive_sets;
DROP TABLE IF EXISTS archive_audit;
DROP TABLE IF EXISTS archive_saved;
DROP TABLE IF EXISTS archive_record_people;
DROP TABLE IF EXISTS archive_access;
DROP TABLE IF EXISTS archive_reviews;
DROP TABLE IF EXISTS archive_links;
DROP TABLE IF EXISTS archive_versions;
DROP TABLE IF EXISTS archive_records;
DROP TABLE IF EXISTS archive_subcollections;
DROP TABLE IF EXISTS archive_collections;
CREATE TABLE IF NOT EXISTS docs_items (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL,
  ref_id BIGINT NOT NULL,
  file_id BIGINT NULL,
  section VARCHAR(16) NOT NULL,
  network VARCHAR(8) NOT NULL DEFAULT '',
  country_code CHAR(2) NULL,
  year SMALLINT NOT NULL,
  month TINYINT NOT NULL,
  name VARCHAR(190) NOT NULL,
  mime VARCHAR(120) NOT NULL DEFAULT '',
  size INT NOT NULL DEFAULT 0,
  context VARCHAR(255) NOT NULL DEFAULT '',
  context_url VARCHAR(190) NOT NULL DEFAULT '',
  owner_id BIGINT NULL,
  owner_name VARCHAR(190) NOT NULL DEFAULT '',
  body MEDIUMTEXT NULL,
  search_text MEDIUMTEXT NULL,
  text_done TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  indexed_at DATETIME NOT NULL,
  UNIQUE KEY ux_docs_ref (kind, ref_id),
  KEY ix_docs_tree (section, network, year, month),
  KEY ix_docs_when (created_at),
  KEY ix_docs_text (text_done)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS docs_folders (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  parent_id BIGINT NULL,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_docs_folders_parent (parent_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS docs_folder_items (
  folder_id BIGINT NOT NULL,
  item_id BIGINT NOT NULL,
  added_by BIGINT NOT NULL,
  added_at DATETIME NOT NULL,
  PRIMARY KEY (folder_id, item_id),
  KEY ix_docs_fi_item (item_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
