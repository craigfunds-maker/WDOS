-- v109.87 (Azeez, 4 Dec 2026): the agenda as the host edits it in WDOS, and the agenda files read again keeping their layout.
-- meetings.agenda_md: the agenda in simple Markdown as the host edited it; when set, it is what leaders read and what is translated.
--   NULL means WDOS uses the typed agenda and the words of the agenda files, as before.
-- doc_texts is only a cache of words read out of files; it is emptied so every file is read again with the reader that keeps
--   headings and tables. The translations follow by themselves, because the agenda they came from has changed.
-- Rollback: ALTER TABLE meetings DROP COLUMN agenda_md; (the files are read again either way).
ALTER TABLE meetings ADD COLUMN agenda_md MEDIUMTEXT NULL;
DELETE FROM doc_texts;
