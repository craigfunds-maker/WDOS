#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel137.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel137-backup rel137-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/b41c62183aa0267690ab25bf8bfdf0dd2f1920c1/wdos-php/lib/gform_fns.php' -o rel137-new/lib_gform_fns.php; [ "$(stat -c%s rel137-new/lib_gform_fns.php 2>/dev/null)" = '16684' ] || { echo 'bad size lib/gform_fns.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/b41c62183aa0267690ab25bf8bfdf0dd2f1920c1/wdos-php/sw.js' -o rel137-new/sw.js; [ "$(stat -c%s rel137-new/sw.js 2>/dev/null)" = '5923' ] || { echo 'bad size sw.js'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/b41c62183aa0267690ab25bf8bfdf0dd2f1920c1/wdos-php/lib/core.php' -o rel137-new/lib_core.php; [ "$(stat -c%s rel137-new/lib_core.php 2>/dev/null)" = '14929' ] || { echo 'bad size lib/core.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/gform_fns.php" ] && cp -p "$ROOT/lib/gform_fns.php" rel137-backup/lib_gform_fns.php; cp rel137-new/lib_gform_fns.php "$ROOT/lib/gform_fns.php"
mkdir -p "$ROOT/."; [ -f "$ROOT/sw.js" ] && cp -p "$ROOT/sw.js" rel137-backup/sw.js; cp rel137-new/sw.js "$ROOT/sw.js"
mkdir -p "$ROOT/lib"; [ -f "$ROOT/lib/core.php" ] && cp -p "$ROOT/lib/core.php" rel137-backup/lib_core.php; cp rel137-new/lib_core.php "$ROOT/lib/core.php"
touch rel137.done; echo RELEASED 137; date
