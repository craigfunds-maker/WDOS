# WDOS video campaigns and the Founder's videos (v109.127, 21 December 2026)

Source: the Founder's Video packs 1 to 4, the Seasonal Video Production and Deployment Instructions, and the Digital Ecosystem and WDOS Final Action Plan (Azeez, 21 Dec 2026).

## Which video goes where

| Video | Audience | How it goes out in WDOS | Form |
|---|---|---|---|
| Seasonal greetings (WGMN, WNNN) | Volunteer leaders of one network | Announcement, group "WGMN leaders" or "WNNN leaders", with the video | None (views and "I have read this" are tracked) |
| 1. From Commitment to Impact | All existing WGMN and WNNN leaders | Announcement to both leader groups, with the video and the form | Leadership Commitment and Action Form (button "Use the Leadership Commitment and Action Form" in Add a form). First reminder: choose 3 days (72 hours) |
| 2. Membership mobilisation | The public, through leaders, social media, WhatsApp | Campaign page, kind "Membership Registration Form" | Membership registration (no birth date) |
| 3. African expansion | The public in African countries | Campaign page, kind "African Leadership Expression of Interest" | African leadership interest (55 African Union entries) |
| 4. Diaspora expansion | The public outside Africa | Campaign page, kind "Diaspora Leadership Expression of Interest" | Diaspora leadership interest (every other country) |

## Video 1 on WDOS
- **The form:** Communications > New announcement > Add a form > "Use the Leadership Commitment and Action Form". The leader's name, network, country, role and level are shown from WDOS; she does not type them.
- **Table question:** Question 2 is a table: location, leadership level, status. She can tick "No gaps identified" instead.
- **Referrals:** Question 3 links to her own invitation link, so each woman she refers agrees herself.
- **Answers HQ must follow up:** a choice ending in " !" in the builder (for example "I am willing to serve but require support. !"), and the questions marked "Any answer needs HQ's attention". These are listed under **Needs HQ attention** in the engagement report.
- **Acknowledgement:** each leader gets one, once, in the app and by email in her language, with the next steps HQ wrote.
- **The report** (Engagement reports) shows:
  - responded and not yet, by group, network, leadership level, country and language;
  - the exceptions;
  - downloads in PDF and CSV.
- **Follow-up:** the first reminder goes after the wait HQ chose (24, 48, 72 or 96 hours); the second goes three days later, only while fewer than 60% have answered. Reminders need HQ > Data protection > "Gentle reminders" switched on and each leader's own yes (v109.126). Without them, HQ uses "Remind those who have not done it" or the report's "Not done yet" list.

## Campaign pages (Videos 2 to 4)
- **Create:** HQ > Video campaigns > New campaign: title, link name, form kind, video (captions are made from the sound and translated), status Draft, Live or Closed. A test campaign's forms are marked as tests and deleted after 30 days.
- **Links and QR codes:** one per channel (WhatsApp, YouTube / WODDI TV, Facebook, Instagram, TikTok, X, LinkedIn, Email, Text, QR code, Website, Partner, Leader). The form is `https://woddicrm.org/#/w/<link name>/<channel>`. Links carry no personal data. The QR code downloads as a PNG for Prince's closing screen.
- **Counts:** visits, plays, a quarter, half, the end, captions, transcript, form opened, form sent, per day and channel. They are numbers only: no name, no IP address, no cookie. A draft is not counted.
- **Forms:** each one gets a reference (WD-XXXXXXX) and is routed:
  - to a network by age group: WNNN 18 to 29, WGMN 30 and above, with her own choice kept beside it;
  - to the country she chose;
  - to the HQ officer chosen under "Who follows up", who is told at once.

  Under 18 is refused kindly and nothing is kept. Every form needs consent to be contacted and the privacy notice.
- **Duplicates:** the same email (or phone, when there is no email) on the same form updates the first one and keeps its reference. A person is counted once.
- **Existing members:** the page shows the same reply to everyone. The email tells an existing member to sign in. The form is marked "Already a member" and linked to her account.
- **Stages:**
  - Membership: Received, Contacted, Sign-up link sent, Registered, Linked to a chapter or pool, plus Not eligible, Withdrawn and Duplicate.
  - Leadership: Received, Screening, Clarification, Shortlisted, Interview, Recommended, Approved by HQ, Appointed, Reserve, Declined, Withdrawn, Not eligible.

  Every change keeps the time, who made it and a note. Declining, withdrawing and marking not eligible need a reason. "Approved by HQ" is limited to staff with the leadership-structure area. A form never appoints anyone and never makes anyone a verified member.
- **Membership sign-up link:** "Email her the sign-up link" sends `https://woddicrm.org/?c=<link name>#/` in her language. The campaign is then kept on her account (source report).
- **Morning reminder:** officers get a daily reminder of forms waiting more than three days.
- **Keeping periods:**
  - forms that led nowhere: 12 months after the last change;
  - forms of people who joined or were appointed: 24 months;
  - test forms: 30 days.

  Erasing a member deletes the forms linked to her account. The privacy policy says this in five languages.
- **Who sees it:** the HQ area "campaigns" (Video campaigns and Forms received). The server refuses it to staff without that area. Grant it to Ayo, Mfon and whoever follows up. Prince and referrers see the aggregate figures only if HQ shares them; they have no access to applicants' details.
- **Delete:** a test campaign, or one with no real forms, is deleted at once. One with real forms needs a super administrator to type its link name; its forms, video file and figures go with it.

## Data model (migration 075)
- `eng_items.first_after_h` and `ann_forms.ack_text`: added columns with defaults.
- `campaigns`, `campaign_stats`, `intakes`, `intake_log`: new tables.

Rollback: drop the four tables. The two columns can stay.

## Tests
- `ci/full/t180.py`: 110 checks covering Video 1 and Videos 2 to 4.
- `ci/full/t177.py` (the browser test): it now waits for the report list itself.

## Not done yet
- **HQ-written text:** the campaign title, introduction and button text that HQ writes are shown as written. Write them in the language of the audience, or make one campaign per language.
- **HQ-only screens:** the screens for HQ staff (Video campaigns, Forms received, the form builder) are in English. The public page, the forms, the acknowledgements and the leader's form are in all five languages.
- **Vacancy-level routing:** EOI forms are routed by country and network. Routing to a specific vacant seat ID, and showing the open seats per country on the page, are not done (the page shows only whether each network is present).
- **Ayo's daily summary:** the funnel per network and country is in the campaign report. A daily email summary to Ayo is not built.

## v109.128 (21 Dec 2026): Facebook ads through Google Forms, and no leadership activation

### The four Google Forms (woddi.org@gmail.com)
- **The forms:** WGMN Leadership, WGMN Membership, WNNN Leadership and WNNN Membership, one per ad.
  - Each form asks the age group first: someone for the other network is sent to its form, and an under-18 leaves no details.
  - It then asks what WDOS sign-up needs: first name, surname, date of birth, email, phone or WhatsApp, preferred language, country (the 197 WDOS countries), state or region, LGA or district or city, and community or ward.
  - Then the network questions: leadership level, place, why, experience, hours and languages; or chapter and interests.
  - Last: how she heard, who referred her, and her agreement to be contacted and to the privacy notice.
- **The script:** `docs/google_forms/WODDI_ad_forms_builder.gs` builds all four forms and one response spreadsheet (a tab per form and an Index tab of links). The same file is in woddi.org@gmail.com's Drive as "WODDI ad forms builder (Apps Script code).txt".
  - Run it once, from script.google.com while signed in as woddi.org@gmail.com: New project, paste the code, Run `createWoddiAdForms`, and approve Google's permission screen.
  - The question titles are the contract with WDOS (`lib/gform_fns.php`, `GF_COLS`). Change both together.
- **Onboarding:** HQ > Forms received > Import Google Form responses. Choose the form, and upload its tab downloaded as CSV. Leave "Email each new person her WDOS sign-up link now" ticked if the links should go at once.
  - **Routing:** leadership forms go to African leadership (African Union country) or diaspora leadership. The network is checked against her date of birth, and someone under 18 is not imported.
  - **Records:** the same person twice is counted once, and an existing member is linked, not invited.
  - **Sign-up link:** her link (`?i=<token>`) fills in her WDOS sign-up. She chooses a password, and leaders also choose their position. When she registers, the form is marked Registered and the link stops working.
- **"Send the sign-up link to everyone listed who has not had it"** sends to the current filter of Forms received.

### Leadership activation switched off (policy `leader_activation`, default off)
- A woman who applies for, or is referred to, a free volunteer leadership seat is appointed at once. She then accepts the Volunteer Leadership Agreement as before.
- A seat already held never gets a second leader. She waits under "Direct appointment" for HQ, and WDOS seats her by itself once the seat is free.
- HQ > Referral and activation > Activation register shows the switch. A super administrator's button, "Appoint everyone still on an activation", seats the women who were part-way through one; their seats must be free.
- Switching the policy back to "on" restores the Day 1 to 3 and Day 1 to 7 activations unchanged.
- **Risk to note:** nobody checks a leader before she is seated. HQ can end a seat from the leadership structure if someone unsuitable is appointed.

### Countries
- WDOS holds all 197 countries with the same five levels: country, region, district, community cluster and chapter.
- Official region lists cover 195 countries, district lists 192 and ward lists 40. Communities and chapters are created by members and leaders.
- With no official list, the sign-up lets her type the place ("not listed"), so nobody is blocked:
  - no region list: Vatican City, Palestine;
  - no district list: Kosovo, Monaco, Marshall Islands;
  - partial district lists: 52 countries, for example Tunisia, Nepal, Greece and the United Kingdom.

## v109.129: onboarding the Facebook-ad applicants into WDOS (22 Dec 2026)

Global expansion, four pillars driven by HQ: (1) leadership recommitment and gap closure, (2) membership mobilisation and chapter
activation, (3) African expansion across the 55 AU states, (4) diaspora and global expansion towards 197 countries.

**Flow.** Google Form (one per Facebook ad) → response spreadsheet → HQ > Campaigns > Forms received > Import (CSV of one tab) →
*Then: Onboard each new person into WDOS now* (or onboard later, one by one or "Onboard everyone listed").

**What onboarding does** (`lib/onboard_fns.php`, `intake_onboard`):
- Makes her WDOS account from the answers (name, date of birth, email, phone, network by age, country, state or region, district,
  community, language, member number). No password: the email carries a 14-day "choose your password" link. Her form agreement is
  recorded as consent (source `google-form`). Members are placed in a chapter near her and start the first-week journey.
- Matches her state or region to the WDOS structure in **any** country: an existing unit, otherwise the official list for that country
  (the unit is created then, as the Leadership map does). "Enugu State", "enugu" and "Nairobi" (for "Nairobi City") all match.
- Leadership applicants are seated in the level they applied for, in their own place: principal seat if free, otherwise the deputy
  if free. Diaspora district tier = City Coordinator. **A seat held by a serving leader is never touched**: she becomes a member and
  waits under Direct appointment; WDOS seats her by itself if the seat frees, or HQ places her elsewhere. "Not sure", a different
  place to lead, an unmatched state or a missing district goes to HQ (HQ is notified).
- One email in her language (Arabic right to left), WODDI magenta and lemon green: "Welcome to WODDI: you are now <title>, <place>",
  or "a member of the <network>, <place>, number …", or that her application is with HQ because the seat is held.
- Someone already in WDOS is never given a second account. Already seated leaders are not moved.
- Not onboarded (reported to HQ): no email address, no date of birth, under 18, country not in the structure, country on hold.
- Test imports make test accounts; deleting the test form deletes its account.

Routes: `POST /hq/intakes/{id}/onboard`, `POST /hq/intakes/onboard-all` (current filter, `expect` must equal the count shown, max 300),
`POST /hq/intakes/import` with `onboard: true`. HQ only, enforced on the server. No migration. Test: `ci/full/t182.py` (46 checks).

Form logos: `docs/google_forms/WODDI_ad_forms_logos.gs` puts the WGMN logo on the two WGMN forms and the WNNN logo on the two WNNN
forms (logo files in the ad-forms Drive folder of woddi.org@gmail.com). Safe to run twice.

## v109.130 to v109.131: diaspora levels and the placement protocol (22 Dec 2026)

- v109.130: a diaspora applicant who chooses "State or region" or "Ward" is passed to HQ (the diaspora leads Country > City > Chapter).
- v109.131, placement protocol (agreed with the WODDI team): applicants whose seat is held, or whom HQ must place, appear under
  Forms received > Placement: "Needs placing" (and "Placement overdue" after 7 days; HQ is alerted once). The "Place her" panel on her
  form lists vacant seats only, in the agreed order: (1) same level nearby, (2) one level below in her own area, (3) Administrative
  Secretary at her level, (4) her chapter once it has reached its minimum. HQ chooses; the option is recomputed and checked vacant on
  the server (`pl_place`). She is appointed pending acceptance and emailed in her language; declining frees the seat and returns her
  to the waiting list (`pl_declined`). The waiting list now takes the deputy seat of the same place if that frees first (`ACT_DEPUTY`).
  Routes: GET/POST `/hq/placement/{userId}`. Test: `ci/full/t183.py` (31 checks). No migration.
