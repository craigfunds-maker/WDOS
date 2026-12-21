<?php
/* v109.125 (Azeez, 21 Dec 2026): "user must be able to delete their account/data".
 * The right to erasure, built into WDOS:
 *  - erase_request(): she asks in WDOS. Confirmed with her PIN or password (or a Google sign-in from the last 15 minutes).
 *    WDOS signs her out everywhere, pauses her messages, emails her the date, and erases on that date (14 days later).
 *    Signing in again before then cancels it (shared phones and second thoughts are real).
 *  - person_erase(): removes her personal data. Work that belongs to the network (reports, tasks, meetings, messages she sent to
 *    others, region chats) stays, shown as "Deleted member". Safeguarding cases stay, restricted, as the privacy policy says.
 *  - erase_automations(): runs due erasures and the keeping periods of the privacy and data policy.
 * HQ staff logins and the owner are not erased here: a super administrator deletes staff logins. Demo accounts use demo_delete(). */

const ERASE_GRACE_DAYS = 14;              // days to change her mind
const KEEP_WITHDRAWN_MONTHS = 24;         // a closed membership is erased 24 months after it was closed
const KEEP_TRACKING_MONTHS = 24;          // email open, click and viewing records
const KEEP_READ_NOTIFICATIONS_MONTHS = 12;

/** Rows that exist only because of her and serve nobody else. Deleted outright. [table, column] */
const ERASE_DELETE = [
  ['sessions', 'user_id'], ['webauthn_credentials', 'user_id'], ['push_subscriptions', 'user_id'], ['password_resets', 'user_id'],
  ['auth_challenges', 'user_id'], ['notification_prefs', 'user_id'], ['notifications', 'user_id'], ['user_days', 'user_id'],
  ['user_photos', 'user_id'], ['birthday_media', 'user_id'], ['dob_asks', 'user_id'], ['detail_asks', 'user_id'], ['signin_packs', 'user_id'],
  ['idem_keys', 'user_id'], ['upload_parts', 'user_id'], ['dm_drafts', 'user_id'], ['course_drafts', 'user_id'], ['course_notes', 'user_id'],
  ['course_place', 'user_id'], ['course_progress', 'user_id'], ['course_attempts', 'user_id'], ['course_starts', 'user_id'], ['certificates', 'user_id'],
  ['onboarding_progress', 'user_id'], ['member_journey_steps', 'user_id'], ['member_journeys', 'user_id'], ['engagement_nudges', 'user_id'], ['intakes', 'user_id'],
  ['eng_recipients', 'user_id'], ['eng_events', 'user_id'], ['announcement_reads', 'user_id'], ['announcement_recipients', 'user_id'],
  ['announcement_acks', 'user_id'], ['ann_poll_votes', 'user_id'], ['ann_form_answers', 'user_id'], ['envoy_accept_nudges', 'user_id'],
  ['leader_doc_nudges', 'user_id'], ['assistant_feedback', 'user_id'], ['room_reads', 'user_id'], ['space_members', 'user_id'],
  ['chapter_post_reports', 'user_id'], ['space_post_reports', 'user_id'], ['chapter_posts', 'user_id'], ['space_posts', 'user_id'],
  ['voice_group_people', 'user_id'], ['live_participants', 'user_id'], ['meeting_joins', 'user_id'], ['meeting_request_joins', 'user_id'],
  ['policy_acks', 'user_id'], ['cohort_people', 'user_id'], ['programme_people', 'user_id'], ['ai_calls', 'user_id'], ['consents', 'user_id'],
];

/** Who may delete her own account here, and why not. */
function erase_blocker(array $u): string {
  if (!empty($u['is_owner'])) return 'This is the WDOS owner account. It cannot be deleted.';
  if (is_hq($u)) return 'An HQ staff login is deleted by a super administrator, under HQ staff logins.';
  if (!empty($u['is_demo'])) return 'This is a WDOS demo account. HQ deletes demo accounts on the Demo page.';
  return '';
}

/** Her current session: how and when she signed in. */
function erase_session(): ?array {
  $tok = $_COOKIE[SESSION_COOKIE] ?? ''; if (!$tok) return null;
  return row('SELECT method, created_at FROM sessions WHERE token_hash=?', [hash('sha256', $tok)]);
}

/** Proof that the person at the screen is her: her PIN or password, or (no password) a Google or fingerprint sign-in in the last 15 minutes. */
function erase_confirm_identity(array $u): void {
  $k = 'erase:' . (int) $u['id']; throttle($k, 5, 900);
  if (!empty($u['password_hash'])) {
    if (!password_verify((string) (body()['password'] ?? ''), (string) $u['password_hash'])) { throttle_hit($k); fail(403, 'That PIN or password is not correct.', 'bad_credentials'); }
    return;
  }
  $s = erase_session();
  if (!$s || !in_array($s['method'], ['google', 'fingerprint'], true) || strtotime($s['created_at'] . ' UTC') < time() - 900)
    fail(403, 'For your safety, sign out, sign in again with Google, and come back here within 15 minutes.', 'fresh_signin');
}

/** She asks WDOS to delete her account and personal data. */
function erase_request(array $u): string {
  if (($b = erase_blocker($u)) !== '') fail(422, $b, 'not_allowed');
  if (empty(body()['understand'])) fail(422, 'Tick the box to show you understand what will be deleted.', 'understand');
  erase_confirm_identity($u);
  $id = (int) $u['id']; $now = now(); $at = gmdate('Y-m-d H:i:s', time() + ERASE_GRACE_DAYS * 86400);
  q('UPDATE users SET erase_at=?, erase_requested_at=?, paused_at=COALESCE(paused_at, ?) WHERE id=?', [$at, $now, $now, $id]);
  q('DELETE FROM sessions WHERE user_id=?', [$id]);
  try { q('DELETE FROM push_subscriptions WHERE user_id=?', [$id]); } catch (PDOException $e) { }
  log_activity($id, $id, 'erase_requested', 'Erasure on ' . substr($at, 0, 10));
  if (function_exists('priv_rights_log')) priv_rights_log($id, 'deletion', 'open', 'Asked WDOS to delete her account and personal data. Erased on ' . substr($at, 0, 10) . ' unless she signs in again.', 'WDOS Help page');
  $seat = function_exists('current_seat') ? current_seat($id) : null;
  notify_hq('registration', 'A member asked WDOS to delete her account',
    ($u['member_no'] ?: ('Person ' . sprintf('WDP-%07d', $id))) . ' will be erased on ' . substr($at, 0, 10) . ' unless she signs in again before then.' . ($seat ? ' Her seat ' . seat_title($seat) . ' becomes vacant on that day.' : ''), '#/members/' . $id);
  erase_mail($u, 'scheduled', $at);
  return $at;
}

/** Any sign-in before the date cancels the deletion (called from session_start_for). */
function erase_cancel_on_signin(int $id): void {
  try { $u = row('SELECT id, email, first_name, lang, erase_at, erase_requested_at, paused_at FROM users WHERE id=?', [$id]); } catch (PDOException $e) { return; }   // before migration 073
  if (!$u || !$u['erase_at']) return;
  q('UPDATE users SET paused_at=IF(paused_at=erase_requested_at, NULL, paused_at), erase_at=NULL, erase_requested_at=NULL WHERE id=?', [$id]);   // MariaDB sets left to right: paused_at first
  log_activity($id, $id, 'erase_cancelled', 'Signed in again');
  try { q("UPDATE privacy_register SET status='done', done_at=?, data=JSON_SET(data, '$.outcome', 'Cancelled: she signed in again before the date', '$.responded_on', ?) WHERE kind='rights' AND user_id=? AND status='open' AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.request'))='deletion'", [now(), gmdate('Y-m-d'), $id]); } catch (PDOException $e) { }
  notify($id, 'account', 'Your account will not be deleted', 'You signed in again, so WDOS cancelled the deletion you asked for. Your account and history stay as they were.', '#/help');
  erase_mail($u, 'cancelled', '');
}

/** Erase one person's personal data. Returns what was removed. */
function person_erase(int $id, ?int $byId, string $why): array {
  $u = row('SELECT * FROM users WHERE id=?', [$id]); if (!$u) return ['ok' => false, 'rows' => 0];
  if (!empty($u['erased_at'])) return ['ok' => true, 'rows' => 0, 'already' => true];
  if (!empty($u['is_demo']) && function_exists('demo_delete')) return ['ok' => true] + demo_delete([$id], (int) ($byId ?? $id));
  if (!empty($u['is_owner']) || is_hq($u)) throw new RuntimeException('HQ staff logins and the owner are not erased here.');
  $now = now(); $n = 0; $chapter = (int) ($u['chapter_id'] ?? 0);
  q("UPDATE seats SET ends_at=?, end_reason='erased' WHERE user_id=? AND ends_at IS NULL", [$now, $id]);
  if (function_exists('chapter_leave')) try { chapter_leave($id, 'erased'); } catch (Throwable $e) { error_log('[wdos erase] chapter: ' . $e->getMessage()); }
  try { q("UPDATE envoys SET status='removed' WHERE user_id=?", [$id]); } catch (PDOException $e) { }
  try { q('UPDATE referral_links SET active=0 WHERE owner_id=?', [$id]); } catch (PDOException $e) { }
  foreach (ERASE_DELETE as [$t, $c]) { try { $n += q("DELETE FROM `$t` WHERE `$c`=?", [$id])->rowCount(); } catch (PDOException $e) { /* table not in this build */ } }
  // the record of changes about her keeps what happened and when, not the words that named her
  try { q("UPDATE activity_log SET detail='' WHERE subject_id=?", [$id]); } catch (PDOException $e) { }
  try { q("UPDATE cohort_people SET name='Deleted member', email='', phone='', impact_note='' WHERE user_id=?", [$id]); } catch (PDOException $e) { }
  q("UPDATE users SET first_name='Deleted', last_name='member', email=?, phone='', dob=NULL, password_hash=NULL, google_sub=NULL, has_photo=0,
       member_no=NULL, lga='', community='', ward='', designation='', archive_reason='', demo_mail_to='', source='', campaign='', volunteer_interest='',
       tz='', status='deleted', must_change_password=0, erase_at=NULL, erase_requested_at=NULL, erased_at=? WHERE id=?",
    ["erased-$id@deleted.wdos.invalid", $now, $id]);
  log_activity($byId, $id, 'personal_data_erased', mb_substr($why, 0, 120));
  try {
    if (!val("SELECT 1 FROM privacy_register WHERE kind='rights' AND user_id=? AND status='open' AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.request'))='deletion'", [$id]) && $byId) priv_rights_log($id, 'deletion', 'open', mb_substr($why, 0, 400), 'Outside WDOS, erased by a super administrator');
    q("UPDATE privacy_register SET status='done', done_at=?, data=JSON_SET(data, '$.outcome', 'Personal data erased by WDOS', '$.responded_on', ?) WHERE kind='rights' AND user_id=? AND status='open' AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.request'))='deletion'", [$now, gmdate('Y-m-d'), $id]);
  } catch (Throwable $e) { }
  if (function_exists('priv_rights_anonymise')) priv_rights_anonymise($id);
  if ($chapter && function_exists('chapter_refresh')) try { chapter_refresh($chapter); } catch (Throwable $e) { }
  if (function_exists('lm_vacancy_scan')) after_response(function () { lm_vacancy_scan(); });
  return ['ok' => true, 'rows' => $n];
}

/** The timer: erasures that are due, and the keeping periods. */
function erase_automations(array &$done): void {
  try {
    $n = 0;
    foreach (rows('SELECT id FROM users WHERE erase_at IS NOT NULL AND erase_at<=? AND erased_at IS NULL LIMIT 50', [now()]) as $r) {
      try { person_erase((int) $r['id'], null, 'Her own request, after 14 days'); $n++; } catch (Throwable $e) { error_log('[wdos erase] ' . $r['id'] . ': ' . $e->getMessage()); }
    }
    if ($n) $done['erased'] = $n;
  } catch (PDOException $e) { return; }       // before migration 073
  $r = cron_once('keeping_periods', function () {
    $out = [];
    $cut = fn(int $months) => gmdate('Y-m-d H:i:s', strtotime("-$months months"));
    $w = 0; foreach (rows("SELECT id FROM users WHERE status='withdrawn' AND withdrawn_at IS NOT NULL AND withdrawn_at<? AND erased_at IS NULL AND is_owner=0 AND role NOT IN ('hq_admin','super_admin') LIMIT 200", [$cut(KEEP_WITHDRAWN_MONTHS)]) as $x)
      try { person_erase((int) $x['id'], null, 'Keeping period ended (membership closed 24 months ago)'); $w++; } catch (Throwable $e) { error_log('[wdos keep] ' . $e->getMessage()); }
    $out[] = $w . ' closed memberships erased';
    $pp = 0; foreach (rows("SELECT id FROM users WHERE status='pending_profile' AND created_at<? AND erased_at IS NULL AND is_owner=0 AND role NOT IN ('hq_admin','super_admin') LIMIT 200", [$cut(6)]) as $x)
      try { person_erase((int) $x['id'], null, 'Keeping period ended (sign-up never finished, 6 months)'); $pp++; } catch (Throwable $e) { }
    $out[] = $pp . ' unfinished sign-ups erased';
    try { $out[] = q('DELETE FROM eng_events WHERE last_at<?', [$cut(KEEP_TRACKING_MONTHS)])->rowCount() . ' old tracking records'; } catch (PDOException $e) { }
    try { $out[] = q('DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at<?', [$cut(KEEP_READ_NOTIFICATIONS_MONTHS)])->rowCount() . ' old notifications'; } catch (PDOException $e) { }
    try { q('DELETE FROM password_resets WHERE expires_at<?', [now()]); } catch (PDOException $e) { }
    try { q('DELETE FROM auth_challenges WHERE expires_at<?', [now()]); } catch (PDOException $e) { }
    return implode(', ', $out);
  });
  if ($r !== null) $done['keeping_periods'] = $r;
}

/** Her email, in her language: the deletion date, or that it was cancelled. */
const ERASE_MAIL = [
  'en' => ['scheduled' => ['Your WDOS account will be deleted', 'Hello {name}, you asked WDOS to delete your account and personal data. It will be deleted on {date}. Until then your account is paused and you are signed out. Changed your mind? Simply sign in to WDOS before {date} and the deletion is cancelled. If you did not ask for this, sign in now and change your PIN or password.', 'Sign in to WDOS'],
           'cancelled' => ['Your WDOS account will not be deleted', 'Hello {name}, you signed in again, so WDOS cancelled the deletion of your account. Everything stays as it was.', 'Open WDOS']],
  'fr' => ['scheduled' => ['Votre compte WDOS sera supprimé', 'Bonjour {name}, vous avez demandé à WDOS de supprimer votre compte et vos données personnelles. Ils seront supprimés le {date}. D\'ici là, votre compte est en pause et vous êtes déconnectée. Vous avez changé d\'avis ? Connectez-vous simplement à WDOS avant le {date} et la suppression est annulée. Si vous n\'avez rien demandé, connectez-vous maintenant et changez votre code PIN ou votre mot de passe.', 'Se connecter à WDOS'],
           'cancelled' => ['Votre compte WDOS ne sera pas supprimé', 'Bonjour {name}, vous vous êtes reconnectée, donc WDOS a annulé la suppression de votre compte. Tout reste comme avant.', 'Ouvrir WDOS']],
  'pt' => ['scheduled' => ['A sua conta WDOS será eliminada', 'Olá {name}, pediu ao WDOS para eliminar a sua conta e os seus dados pessoais. Serão eliminados em {date}. Até lá, a sua conta fica em pausa e a sessão foi terminada. Mudou de ideias? Basta entrar no WDOS antes de {date} e a eliminação é cancelada. Se não fez este pedido, entre agora e mude o seu PIN ou a sua palavra-passe.', 'Entrar no WDOS'],
           'cancelled' => ['A sua conta WDOS não será eliminada', 'Olá {name}, entrou novamente, por isso o WDOS cancelou a eliminação da sua conta. Tudo fica como estava.', 'Abrir o WDOS']],
  'sw' => ['scheduled' => ['Akaunti yako ya WDOS itafutwa', 'Habari {name}, uliomba WDOS ifute akaunti yako na taarifa zako binafsi. Zitafutwa tarehe {date}. Hadi wakati huo akaunti yako imesimamishwa na umetolewa kwenye mfumo. Umebadili nia? Ingia tu kwenye WDOS kabla ya {date} na ufutaji utaghairiwa. Kama hukuomba hili, ingia sasa ubadilishe PIN au nenosiri lako.', 'Ingia kwenye WDOS'],
           'cancelled' => ['Akaunti yako ya WDOS haitafutwa', 'Habari {name}, umeingia tena, kwa hiyo WDOS imeghairi ufutaji wa akaunti yako. Kila kitu kinabaki kama kilivyokuwa.', 'Fungua WDOS']],
  'ar' => ['scheduled' => ['سيُحذف حسابك في WDOS', 'مرحباً {name}، طلبتِ من WDOS حذف حسابك وبياناتك الشخصية. سيتم الحذف في {date}. حتى ذلك الحين يبقى حسابك متوقفاً وقد تم تسجيل خروجك. هل غيّرتِ رأيك؟ ما عليكِ إلا تسجيل الدخول إلى WDOS قبل {date} فيُلغى الحذف. إذا لم تطلبي ذلك، سجّلي الدخول الآن وغيّري رمزك أو كلمة المرور.', 'تسجيل الدخول إلى WDOS'],
           'cancelled' => ['لن يُحذف حسابك في WDOS', 'مرحباً {name}، سجّلتِ الدخول مرة أخرى، لذلك ألغى WDOS حذف حسابك. يبقى كل شيء كما كان.', 'فتح WDOS']],
];
function erase_mail(array $u, string $what, string $at): void {
  if (!function_exists('mail_queue') || empty($u['email'])) return;
  $l = in_array($u['lang'] ?? 'en', ['en', 'fr', 'pt', 'sw', 'ar'], true) ? $u['lang'] : 'en'; [$subject, $body, $btn] = ERASE_MAIL[$l][$what];
  $text = strtr($body, ['{name}' => (string) $u['first_name'], '{date}' => $at !== '' ? gmdate('j M Y', strtotime($at . ' UTC')) : '']);
  $html = mail_wrap($subject, '<p style="line-height:1.6' . ($l === 'ar' ? ';direction:rtl;text-align:right' : '') . '">' . htmlspecialchars($text) . '</p>', $btn, app_origin() . '/#/login');
  try { if (mail_queue((string) $u['email'], (string) $u['first_name'], $subject, $html) && function_exists('mail_drain')) after_response(fn() => mail_drain(5)); } catch (Throwable $e) { error_log('[wdos erase mail] ' . $e->getMessage()); }
}
