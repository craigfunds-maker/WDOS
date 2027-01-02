#!/bin/bash
cd /home/woddicrm || exit 1; [ -f rel142c.done ] && exit 0
ROOT=/home/woddicrm/public_html; [ -f "$ROOT/api/index.php" ] || { echo "site root not found"; exit 2; }
mkdir -p rel142c-backup rel142c-new
curl -fsSL 'https://raw.githubusercontent.com/craigfunds-maker/WDOS/3d0f9f0b3560b0a7b156d8fe8d8742ad3f71c2e9/wdos-php/lib/people_fns.php' -o rel142c-new/lib_people_fns.php; [ "$(stat -c%s rel142c-new/lib_people_fns.php 2>/dev/null)" = '26049' ] || { echo 'bad size lib/people_fns.php'; echo "download failed, nothing changed"; exit 3; }
cp -p "$ROOT/lib/people_fns.php" rel142c-backup/lib_people_fns.php; cp rel142c-new/lib_people_fns.php "$ROOT/lib/people_fns.php"
touch rel142c.done; echo RELEASED 142c; date
