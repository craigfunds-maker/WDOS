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

## Not included (yet)
Breakout rooms, polls, cloud recording of the video, virtual backgrounds and a whiteboard. Up to 25 people are shown at a
time in gallery view; everyone is heard.
