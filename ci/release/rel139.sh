#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel139.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel139-backup rel139-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e937dbfc1c94a133566d24606137702fbd5582d4/wdos-php/lib/live_extra.php' -o rel139-new/lib_live_extra.php; [ "$(stat -c%s rel139-new/lib_live_extra.php 2>/dev/null)" = '26217' ] || { echo 'bad size lib/live_extra.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e937dbfc1c94a133566d24606137702fbd5582d4/wdos-php/lib/live_rec_fns.php' -o rel139-new/lib_live_rec_fns.php; [ "$(stat -c%s rel139-new/lib_live_rec_fns.php 2>/dev/null)" = '17463' ] || { echo 'bad size lib/live_rec_fns.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e937dbfc1c94a133566d24606137702fbd5582d4/wdos-php/sw.js' -o rel139-new/sw.js; [ "$(stat -c%s rel139-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e937dbfc1c94a133566d24606137702fbd5582d4/wdos-php/lib/core.php' -o rel139-new/lib_core.php; [ "$(stat -c%s rel139-new/lib_core.php 2>/dev/null)" = '14929' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/live_extra.php" ] && cp -p "$ROOT/lib/live_extra.php" rel139-backup/lib_live_extra.php; cp rel139-new/lib_live_extra.php "$ROOT/lib/live_extra.php"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/live_rec_fns.php" ] && cp -p "$ROOT/lib/live_rec_fns.php" rel139-backup/lib_live_rec_fns.php; cp rel139-new/lib_live_rec_fns.php "$ROOT/lib/live_rec_fns.php"
mkdir -p "$ROOT/."; [ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel139-backup/sw.js; cp rel139-new/sw.js "$ROOT/sw.js"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel139-backup/lib_core.php; cp rel139-new/lib_core.php "$ROOT/lib/core.php"
touch rel139.done; echo RELEASED 139; date
