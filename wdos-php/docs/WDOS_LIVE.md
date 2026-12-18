# WDOS Live (v109.121, 18 Dec 2026)

Video meetings and voice calls inside WDOS, laid out like Zoom. A separate feature: the existing **Meetings** (Google Meet
links, `meetings` tables, `lib/meetdeliv.php`, `js/pages/meetings.js`) and **Voice calls** (`voice_calls`, `voice_groups`,
`lib/calls.php`, `lib/gcalls.php`) are not changed.

## What it does
- **HQ schedules** (`#/live/new`, HQ logins with the *Tasks* area): video meeting or voice call, title, agenda, start and
  length (in the scheduler's own time; everyone sees her own time), flier picture, who is invited (WGMN volunteer leaders,
  WNNN volunteer leaders, WODDI Envoys, WODDI HQ staff, WGMN or WNNN members, optionally one country) and guests by email.
  Options: waiting room for guests, guests allowed, join muted, AI minutes. **Start a meeting now** calls people in at once.
- **No overlaps:** a meeting for the same people (an audience in common, or the same host) at the same time is refused as a
  clash unless HQ chooses *Schedule anyway*. Two HQ-staff meetings never overlap silently. HQ-staff meetings have their own
  tab and are never shown to leaders.
- **Telling people:** in the app, by push and by email (with the flier, agenda, meeting ID, passcode and link) when invited,
  then a countdown: 2 to 30 days before (in the app), the day before and the morning of (app and email), one hour before (app
  and email), 15 minutes before (app), and when it starts (app and email). Every invited person sees it on her dashboard with
  a ticking countdown and the Join button from 30 minutes before. Notices and emails go in her WDOS language
  (templates `live_*` in `lib/notify_i18n.php`, editable on the Communications page).
- **Joining:** WDOS accounts join signed in, no passcode. Anyone else opens the link (`/#/meet/CODE?pwd=…`), types her name,
  and comes in through the waiting room. The page before joining checks camera and microphone.
- **The room** (`js/live/room.js`): gallery and speaker view, pin, spotlight, mute and video, device choice, screen share,
  participants panel (waiting room, admit, mute, ask to unmute, stop video, make co-host, rename, remove, lock, mute all,
  lower hands, host settings for chat, sharing, unmuting and renaming), chat to everyone or privately, reactions, raised
  hands, live captions, meeting info and invitation, full screen, keyboard shortcuts (Alt+A, V, S, H, U, Y).
- **Attendance:** every stretch each person spends in the room (`live_attendance`); HQ sees it against the invitation list
  and downloads it as a spreadsheet (CSV).
- **Minutes:** each person's own browser sends short WAV clips of her own speech (only while her microphone is on) to
  `/api/live/r/CODE/speech`; WDOS's AI service (Cloudflare Whisper) turns them into text with her name. When the meeting
  ends, the AI writes the minutes from the transcript and chat only (summary, discussion, decisions, action points), WDOS adds
  the agenda and the attendance, translates them into each invited leader's language, and sends them at once to everyone
  invited and every guest who came. HQ can correct and resend, or have the AI write them again. Everyone in the room is told
  it is transcribed. HQ can switch AI minutes off for one meeting, or for all (System rules: `live_ai_minutes`).

## Set-up it needs
- **Cloudflare Realtime (SFU)**: `CF_SFU_APP_ID` and `CF_SFU_APP_TOKEN` in `config.local.php`, the same relay the big group
  voice calls use (already set on woddicrm.org). Without it the room says so and nobody can connect. Optional
  `CF_TURN_KEY_ID` and `CF_TURN_KEY_API_TOKEN` add Cloudflare TURN for strict networks.
- **AI**: the AI keys WDOS already has (Cloudflare Workers AI first). Without AI the minutes hold attendance, agenda and chat.
- **Email**: the Brevo set-up WDOS already has.
- **Timer**: the 5-minute timer (`lib/cron_cli.php` from cPanel Cron Jobs) runs the reminders, ends empty rooms and retries
  minutes; the minutes are first sent straight away when the host ends the meeting.

## Data (migration `070_live_meetings.sql`, additive only)
`live_meetings`, `live_guest_invites`, `live_participants`, `live_attendance`, `live_events`, `live_transcript`,
`live_minutes_texts`. Connection messages (`live_events` kind `sig`) are deleted after 6 hours. Guests' emails are shown only
to the host and co-hosts.

**Rollback:** put back the previous release's files (the release script keeps them in `rel121_backup`). The new tables can
stay (nothing else reads them) or be dropped: `DROP TABLE live_minutes_texts, live_transcript, live_events, live_attendance,
live_participants, live_guest_invites, live_meetings;`

## Tests
`ci/full/t172.py` (93 checks: scheduling, audiences, clashes, HQ-only, notices and emails in French, waiting room, passcode,
host controls, relay with a stand-in, captions, attendance, minutes in each language, reminders, cancel, edit, instant call,
existing meetings and calls untouched) and `ci/full/t173.py` (browser: dashboard countdown, scheduler, room, waiting room,
admit, chat, reactions, end for all, attendance page). Real sound and pictures through Cloudflare are checked on the live site.

## Polls, breakout rooms and recording (v109.122)
- **Polls.** The host writes a question with 2 to 10 answers (one or many choices, named or anonymous), launches it, ends
  it and may share the results. Everyone answers from the Polls panel. Results go into the AI minutes and onto the meeting
  page. Routes: `GET/POST /api/live/r/CODE/polls`, `POST /api/live/r/CODE/polls/{id}/vote`.
- **Breakout rooms.** The host makes 1 to 50 rooms (shared at random, placed by hand, or chosen by participants), opens them,
  sends a message to every room, joins any room, and closes them with a 60-second countdown. People see, hear and chat only
  with their own room. The transcript marks who spoke in which room. Route: `GET/POST /api/live/r/CODE/breakout`.
- **Recording.** The host's browser (Chrome or Edge on a computer) films the meeting: the shared screen, or up to nine people
  with their names, and everyone's sound. Pieces of five seconds go to the server in order and are kept in
  `storage/live/` (outside the web, blocked by `.htaccess`), up to 1.5 GB each. Everyone sees "Recording". The recording is on
  the meeting page for the people invited, with Download; HQ can delete it. Disk space on the host is the limit: delete old
  recordings you no longer need. Seeking in a long WebM recording may be slow in some browsers; download it to watch.
- **Delete a meeting.** HQ can delete a meeting that is not live (for test meetings and mistakes): attendance, chat,
  transcript, minutes, polls and recordings go with it. The button asks for a second tap.

## WDOS demo (v109.122)
`#/hq/demo` lets HQ staff use WDOS exactly as volunteers do, without involving real volunteer leaders.
- **Make the demo** creates the *WODDI Demo Country* (code `ZZ`, with Demo State, Demo District, Demo Ward and a WGMN and a
  WNNN demo chapter) and accounts for the Founder, Azeez, Mfon, Ayo, Chibuzor and Prince, each with a demo designation
  ("... (Demo)"). Add more testers with **Add another demo account**.
- **Open X's dashboard** switches into that account; a banner on every page says so, with **Back to HQ**.
- **Change the designation** moves the account to any level and network (leader, envoy or member) to test another dashboard.
- **Email**: demo addresses (`@wdos-demo.test`) never receive mail. Set a real inbox per account to get its emails marked
  `[WDOS demo]`, or leave it empty to send none. **Make a password** lets a tester sign in on a phone (shown once).
- **Isolation**: demo accounts are `users.is_demo=1`, their seats are not counted (`dashboard_hidden=1`), the demo country is
  hidden from country lists for everyone except HQ and demo accounts, and HQ, world and envoy figures leave them out.
- **Delete**: reset one account to fresh, delete one account with everything it did, or (super administrator) delete the
  whole demo by typing DELETE. Test meetings in WDOS Live have their own Delete button.
Tested by `ci/full/t174.py`.

## Not included (yet)
Virtual backgrounds and a whiteboard. Up to 25 people are shown at a
time in gallery view; everyone is heard.
