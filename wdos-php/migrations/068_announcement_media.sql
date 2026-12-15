-- v109.111: messages to the networks carry documents, pictures, audio and video that leaders read inside WDOS, each in the
-- language copy that suits her, and HQ sees who has seen the message, opened each document and read it to the end.
-- Files live in doc_files/doc_links (owner_type 'announcement', role = the copy's language, '' = everyone).
-- Additive only. To roll back: DROP TABLE announcement_recipients; DROP TABLE announcement_reads; DROP TABLE doc_html;
CREATE TABLE IF NOT EXISTS announcement_recipients (
  announcement_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  langs VARCHAR(40) NOT NULL DEFAULT '',
  PRIMARY KEY (announcement_id, user_id),
  KEY ar_user (user_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS announcement_reads (
  announcement_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  file_id BIGINT NOT NULL DEFAULT 0,
  first_at DATETIME NOT NULL,
  last_at DATETIME NOT NULL,
  times INT NOT NULL DEFAULT 1,
  finished_at DATETIME NULL,
  PRIMARY KEY (announcement_id, user_id, file_id),
  KEY arr_user (user_id)
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS doc_html (
  file_id BIGINT NOT NULL PRIMARY KEY,
  html MEDIUMTEXT NOT NULL,
  made_at DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4;
