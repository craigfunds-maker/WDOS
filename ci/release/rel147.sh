#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel147.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel147-backup rel147-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e257a4480d01370a3c47cc3e67e18a86ae34192e/wdos-php/lib/liveqa.php' -o rel147-new/lib_liveqa.php; [ "$(stat -c%s rel147-new/lib_liveqa.php 2>/dev/null)" = '16265' ] || { echo 'bad size lib/liveqa.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e257a4480d01370a3c47cc3e67e18a86ae34192e/wdos-php/sw.js' -o rel147-new/sw.js; [ "$(stat -c%s rel147-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/e257a4480d01370a3c47cc3e67e18a86ae34192e/wdos-php/lib/core.php' -o rel147-new/lib_core.php; [ "$(stat -c%s rel147-new/lib_core.php 2>/dev/null)" = '16513' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
[ -f "$ROOT/lib/liveqa.php" ] && cp -p "$ROOT/lib/liveqa.php" rel147-backup/lib_liveqa.php; cp rel147-new/lib_liveqa.php "$ROOT/lib/liveqa.php"
[ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel147-backup/sw.js; cp rel147-new/sw.js "$ROOT/sw.js"
[ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel147-backup/lib_core.php; cp rel147-new/lib_core.php "$ROOT/lib/core.php"
touch rel147.done; echo RELEASED 147; date
