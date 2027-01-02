#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel145.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel145-backup rel145-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/5111f93b1c30855cc94905d7ce4dcdc443a9fb87/wdos-php/js/pages/liveqa.js' -o rel145-new/js_pages_liveqa.js; [ "$(stat -c%s rel145-new/js_pages_liveqa.js 2>/dev/null)" = '17668' ] || { echo 'bad size js/pages/liveqa.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/5111f93b1c30855cc94905d7ce4dcdc443a9fb87/wdos-php/sw.js' -o rel145-new/sw.js; [ "$(stat -c%s rel145-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/5111f93b1c30855cc94905d7ce4dcdc443a9fb87/wdos-php/lib/core.php' -o rel145-new/lib_core.php; [ "$(stat -c%s rel145-new/lib_core.php 2>/dev/null)" = '16513' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
[ -f "$ROOT/js/pages/liveqa.js" ] && cp -p "$ROOT/js/pages/liveqa.js" rel145-backup/js_pages_liveqa.js; cp rel145-new/js_pages_liveqa.js "$ROOT/js/pages/liveqa.js"
[ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel145-backup/sw.js; cp rel145-new/sw.js "$ROOT/sw.js"
[ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel145-backup/lib_core.php; cp rel145-new/lib_core.php "$ROOT/lib/core.php"
touch rel145.done; echo RELEASED 145; date
