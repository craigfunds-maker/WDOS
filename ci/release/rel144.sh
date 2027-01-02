#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel144.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel144-backup rel144-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/lib/liveqa.php' -o rel144-new/lib_liveqa.php; [ "$(stat -c%s rel144-new/lib_liveqa.php 2>/dev/null)" = '11334' ] || { echo 'bad size lib/liveqa.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/lib/support.php' -o rel144-new/lib_support.php; [ "$(stat -c%s rel144-new/lib_support.php 2>/dev/null)" = '18843' ] || { echo 'bad size lib/support.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/js/app.js' -o rel144-new/js_app.js; [ "$(stat -c%s rel144-new/js_app.js 2>/dev/null)" = '59633' ] || { echo 'bad size js/app.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/js/pages/liveqa.js' -o rel144-new/js_pages_liveqa.js; [ "$(stat -c%s rel144-new/js_pages_liveqa.js 2>/dev/null)" = '17597' ] || { echo 'bad size js/pages/liveqa.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/api/index.php' -o rel144-new/api_index.php; [ "$(stat -c%s rel144-new/api_index.php 2>/dev/null)" = '48581' ] || { echo 'bad size api/index.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/sw.js' -o rel144-new/sw.js; [ "$(stat -c%s rel144-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/2bab0583f8a6ca49629f94a5fbf2d0b6b4c32059/wdos-php/lib/core.php' -o rel144-new/lib_core.php; [ "$(stat -c%s rel144-new/lib_core.php 2>/dev/null)" = '16513' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/liveqa.php" ] && cp -p "$ROOT/lib/liveqa.php" rel144-backup/lib_liveqa.php; cp rel144-new/lib_liveqa.php "$ROOT/lib/liveqa.php"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/support.php" ] && cp -p "$ROOT/lib/support.php" rel144-backup/lib_support.php; cp rel144-new/lib_support.php "$ROOT/lib/support.php"
mkdir -p "$ROOT/js"; [ -f "$ROOT/js/app.js" ] && cp -p "$ROOT/js/app.js" rel144-backup/js_app.js; cp rel144-new/js_app.js "$ROOT/js/app.js"
mkdir -p "$ROOT/js/pages"; [ -f "$ROOT/js/pages/liveqa.js" ] && cp -p "$ROOT/js/pages/liveqa.js" rel144-backup/js_pages_liveqa.js; cp rel144-new/js_pages_liveqa.js "$ROOT/js/pages/liveqa.js"
mkdir -p "$ROOT/api"; [ -f "$ROOT/api/index.php" ] && cp -p "$ROOT/api/index.php" rel144-backup/api_index.php; cp rel144-new/api_index.php "$ROOT/api/index.php"
mkdir -p "$ROOT/."; [ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel144-backup/sw.js; cp rel144-new/sw.js "$ROOT/sw.js"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel144-backup/lib_core.php; cp rel144-new/lib_core.php "$ROOT/lib/core.php"
touch rel144.done; echo RELEASED 144; date
