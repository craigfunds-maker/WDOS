#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel140b.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel140b-backup rel140b-new
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/fdb53b511ca31d5666ff25d221bfe59da986e81a/wdos-php/lib/friends.php' -o rel140b-new/lib_friends.php; [ "$(stat -c%s rel140b-new/lib_friends.php 2>/dev/null)" = '61508' ] || { echo 'bad size lib/friends.php, nothing changed'; exit 3; }
cp -p "$ROOT/lib/friends.php" rel140b-backup/lib_friends.php; cp rel140b-new/lib_friends.php "$ROOT/lib/friends.php"
touch rel140b.done; echo RELEASED 140b; date
