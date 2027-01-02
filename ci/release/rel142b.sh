#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel142b.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel142b-backup rel142b-new; ok=1
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/77c144415d099fa82bfc6442b02462a335e69881/wdos-php/lib/people_fns.php' -o rel142b-new/lib_people_fns.php; [ "$(stat -c%s rel142b-new/lib_people_fns.php 2>/dev/null)" = '25408' ] || { echo 'bad size lib/people_fns.php'; ok=0; }
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/77c144415d099fa82bfc6442b02462a335e69881/wdos-php/api/index.php' -o rel142b-new/api_index.php; [ "$(stat -c%s rel142b-new/api_index.php 2>/dev/null)" = '47784' ] || { echo 'bad size api/index.php'; ok=0; }
[ $ok = 1 ] || { echo "download failed, nothing changed"; exit 3; }
[ -f "$ROOT/lib/people_fns.php" ] && cp -p "$ROOT/lib/people_fns.php" rel142b-backup/lib_people_fns.php; cp rel142b-new/lib_people_fns.php "$ROOT/lib/people_fns.php"
[ -f "$ROOT/api/index.php" ] && cp -p "$ROOT/api/index.php" rel142b-backup/api_index.php; cp rel142b-new/api_index.php "$ROOT/api/index.php"
touch rel142b.done; echo RELEASED 142b; date
