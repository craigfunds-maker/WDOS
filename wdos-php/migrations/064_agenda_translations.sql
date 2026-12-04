-- v109.85 (Azeez, 4 Dec 2026): the meeting agenda, typed and in files, read inside WDOS in each leader's own language.
-- doc_texts: the words read out of an uploaded file (Word, PowerPoint, PDF, picture), kept so a file is read once.
-- meeting_agenda_texts: the agenda (typed words and the words of its files) translated into each language WDOS offers.
--   src_hash ties a translation to the agenda it came from; when the agenda or its files change, it is translated again.
--   source 'ai' is a working translation; 'hq' is one HQ corrected by hand and is never overwritten.
-- Rollback: DROP TABLE meeting_agenda_texts; DROP TABLE doc_texts; (nothing else reads them; the agenda and files are untouched).
CREATE TABLE IF NOT EXISTS doc_texts (
  file_id BIGINT NOT NULL PRIMARY KEY,
  body MEDIUMTEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  tries INT NOT NULL DEFAULT 0,
  note VARCHAR(300) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS meeting_agenda_texts (
  meeting_id BIGINT NOT NULL,
  lang VARCHAR(5) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  src_hash CHAR(40) NOT NULL,
  source VARCHAR(8) NOT NULL DEFAULT 'ai',
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (meeting_id, lang)
) DEFAULT CHARSET=utf8mb4;
