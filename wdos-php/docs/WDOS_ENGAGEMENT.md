# Announcements with video, polls and forms; engagement reports; gentle follow-up (v109.124)

Requested by Azeez, 20 Dec 2026. Built on the existing announcements (it is not a second sending system).

## What HQ can send
- **Who receives it:** tick any mix of WGMN leaders, WNNN leaders, WGMN members, WNNN members, WODDI Envoys and WODDI HQ staff,
  then narrow by country, state, LGA, community or chapter as before. Leaving every group empty keeps the old Network / Who fields.
- **Before sending**, the form shows how many people it reaches, how many are leaders, the languages they read (her WDOS language
  plus her country's languages, such as French in Senegal), how many read a language other than English, and the email credits
  it needs against those left this month.
- **A large video** (from the Founder or HQ staff), any length up to `ANN_VIDEO_MAX_MB` (1 GB by default). HQ's browser sends it in
  8 MB pieces, so the server's upload limit never stops it and a broken connection resumes. It is kept on disk in `storage/ann/`
  (outside the web; `.htaccess` refuses it) and streamed with ranges, so a leader on a slow line starts watching at once.
- **Captions:** HQ's browser reads the sound of the video and sends it in pieces of about 25 seconds, cut at quiet moments;
  each is written down by speech-to-text with its timing. HQ can instead give an `.srt` or `.vtt` subtitles file. Captions are
  translated into each language the receivers read (by HQ with one tap, and by the 5-minute timer for anything left).
  If the AI answer does not line up line for line, each line is translated on its own; nothing is guessed.
- **Polls** (up to 5; one or several answers; results shown to her after she answers, or not) and **one form** (short or long
  answer, one or several choices, yes or no, number, date; required or not). Video, polls and form go together or alone.
- **Translation:** "Translate for me" fills the Arabic, French, Portuguese and Swahili versions for HQ to read and correct.
  Anything not done by hand (message, video title, poll and form) is translated automatically at sending for the languages the
  receivers read. Leaders see everything in their own language; the video defaults to captions in her language.
- **Email:** with "Also send it by email" (on by default) each person gets her own email, in her language first and then in the
  other language she reads, with a button and an opening picture that tell HQ she opened it. Leaders are emailed first when the
  month's credits (`MAIL_MONTHLY_BUDGET`, 4,500 by default) are short; anyone not emailed is marked (no email, no credits left).

## What is recorded (engagement)
Per person, per item: email sent / opened / button pressed, seen in WDOS, files opened, video started and watched to 25/50/75/100%,
captions language chosen, transcript read, poll answered, form filled, "I have read this", reminders sent. The minutes of WDOS Live
meetings are followed the same way (email opened, minutes opened in WDOS). Minutes sent before this release are listed, without
email tracking.

**What counts as done:** the form if there is one, otherwise the poll, otherwise watching at least half the video, otherwise opening it.

## Reports
HQ menu, Communication, **Engagement reports** (`#/hq/engagement`): every item with its "done" rate. Each report shows the figures,
how far it went, breakdowns by group, country and the languages they read, poll and form results, the reminders sent, and each
person with filters (not done, not reached, read another language, reminded). Downloads: **PDF report**, **people (CSV)** and
**form answers (CSV)**. WDOS demo accounts are left out of every figure unless the item went only to the demo.
Email opening is counted only where the person's email service allows it, so the real number may be higher.

## Gentle follow-up (automatic, per item, on by default)
- 2 days after sending: one reminder to those who have **not done it** (in the app, by phone notification, and by email to those
  who had not opened the email).
- 5 days after: a second reminder, only while fewer than 60% have done it (policy `engage_followup_below`, default 60).
- Never at night where she lives (08:00 to 19:00 her time), never more than 3 reminders of any kind in a week (WDOS's re-engagement
  nudges included), never more than 2 automatic reminders per item, never once she has done it, nothing after 14 days.
- HQ can switch it off per item, or press **Remind those who have not done it** (two taps; at most once a day per item; 3 per person
  per item in all). Items followed this way are skipped by the older 2-day announcement reminder.

## Settings (config.local.php)
`ANN_VIDEO_MAX_MB` (default 1024), `STORAGE_MAX_MB` (default 12288: videos and meeting recordings together; QServers allows 20 GB
for the whole account), `MAIL_MONTHLY_BUDGET` (default 4500), `PRIVATE_DIR` (default `storage/`).

## Routes
HQ: `POST /hq/announcements/preview`, `POST /hq/announcements/translate`, `GET /hq/ann/storage`, `POST /hq/ann/videos`,
`POST /hq/ann/videos/{id}/piece?seq=`, `/done`, `/sound?seq=&start_ms=&dur_ms=`, `/subs`, `/captions`, `/translate`, `/delete`;
`GET /hq/engagement`, `GET /hq/engagement/{announcement|minutes}/{id}` (+ `/report.pdf`, `/people.csv`, `/form.csv` for announcements),
`POST .../remind`, `POST .../smart`.
Everyone (only for what was sent to her): `GET /ann/videos/{id}/stream` (ranges; `?download=1`), `/poster`, `/captions/{lang}.vtt`,
`/transcript?lang=`; `POST /announcements/{id}/track`, `/polls/{pid}/vote`, `/form`. Email links: `GET /t/o/{token}.gif`, `GET /t/c/{token}`.

## Data, privacy, backup, rollback
- Migration `072_engage.sql`, additive only (rollback steps in its header). Tables: `ann_videos`, `ann_video_cues`, `ann_polls`,
  `ann_poll_votes`, `ann_forms`, `ann_form_answers`, `ann_item_texts`, `eng_items`, `eng_recipients`, `eng_events`.
- Email tokens are random, one per person per item; an unknown token records nothing. Leaders cannot read reports; a person can
  only watch, answer or record against what was sent to her (checked on the server).
- AI: HQ's own broadcast (message, video sound, captions) uses the `broadcast` data class: published to the networks, so names are
  not removed before translation. Personal data keeps its existing classes.
- **Videos live on disk, not in the database.** The database backup does not include `storage/ann/`; keep the original video files,
  or back up `storage/` with cPanel's home-directory backup. Delete old videos to free space (Delete in the composer, or the route).
- Tests: `ci/full/t176.py` (server, 89 checks) and `ci/full/t177.py` (browser).
