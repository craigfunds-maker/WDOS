#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel143.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel143-backup rel143-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/lib/setup.php' -o rel143-new/lib_setup.php; [ "$(stat -c%s rel143-new/lib_setup.php 2>/dev/null)" = '28575' ] || { echo 'bad size lib/setup.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/lib/v109_fns.php' -o rel143-new/lib_v109_fns.php; [ "$(stat -c%s rel143-new/lib_v109_fns.php 2>/dev/null)" = '47671' ] || { echo 'bad size lib/v109_fns.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/js/pages/meetings.js' -o rel143-new/js_pages_meetings.js; [ "$(stat -c%s rel143-new/js_pages_meetings.js 2>/dev/null)" = '57411' ] || { echo 'bad size js/pages/meetings.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/js/ui.js' -o rel143-new/js_ui.js; [ "$(stat -c%s rel143-new/js_ui.js 2>/dev/null)" = '47891' ] || { echo 'bad size js/ui.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/api/index.php' -o rel143-new/api_index.php; [ "$(stat -c%s rel143-new/api_index.php 2>/dev/null)" = '48485' ] || { echo 'bad size api/index.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/sw.js' -o rel143-new/sw.js; [ "$(stat -c%s rel143-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/849132956500eb0e42347ba47d2cf4625ddc943a/wdos-php/lib/core.php' -o rel143-new/lib_core.php; [ "$(stat -c%s rel143-new/lib_core.php 2>/dev/null)" = '16513' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/setup.php" ] && cp -p "$ROOT/lib/setup.php" rel143-backup/lib_setup.php; cp rel143-new/lib_setup.php "$ROOT/lib/setup.php"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/v109_fns.php" ] && cp -p "$ROOT/lib/v109_fns.php" rel143-backup/lib_v109_fns.php; cp rel143-new/lib_v109_fns.php "$ROOT/lib/v109_fns.php"
mkdir -p "$ROOT/js/pages"; [ -f "$ROOT/js/pages/meetings.js" ] && cp -p "$ROOT/js/pages/meetings.js" rel143-backup/js_pages_meetings.js; cp rel143-new/js_pages_meetings.js "$ROOT/js/pages/meetings.js"
mkdir -p "$ROOT/js"; [ -f "$ROOT/js/ui.js" ] && cp -p "$ROOT/js/ui.js" rel143-backup/js_ui.js; cp rel143-new/js_ui.js "$ROOT/js/ui.js"
mkdir -p "$ROOT/api"; [ -f "$ROOT/api/index.php" ] && cp -p "$ROOT/api/index.php" rel143-backup/api_index.php; cp rel143-new/api_index.php "$ROOT/api/index.php"
mkdir -p "$ROOT/."; [ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel143-backup/sw.js; cp rel143-new/sw.js "$ROOT/sw.js"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel143-backup/lib_core.php; cp rel143-new/lib_core.php "$ROOT/lib/core.php"
cp -p "$ROOT/.htaccess" rel143-backup/htaccess
if ! grep -q "frame-ancestors" "$ROOT/.htaccess"; then
  if grep -q "Header always set Referrer-Policy" "$ROOT/.htaccess"; then
    sed -i '/Header always set Referrer-Policy/a\  Header always set Content-Security-Policy "frame-ancestors '"'"'self'"'"' https://thewoddi.org https://www.thewoddi.org https://woddiinstitute.com https://www.woddiinstitute.com; object-src '"'"'none'"'"'; base-uri '"'"'self'"'"'"\n  Header always set Strict-Transport-Security "max-age=31536000" env=HTTPS' "$ROOT/.htaccess"
    echo "htaccess: headers added"
  else echo "htaccess: no Referrer-Policy line, left unchanged"; fi
else echo "htaccess: already has the headers"; fi
touch rel143.done; echo RELEASED 143; date
