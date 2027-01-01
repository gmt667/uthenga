#!/bin/bash
# Keeps a daily copy of Uthenga: bookings, accounts, payments, photos and settings. Never prints a password.
#   backup.sh           make today's copy and clear old ones
#   backup.sh install   make one now, and have cPanel do it every night at 03:17 Malawi time
#   backup.sh list      show the copies
# Fourteen days are kept, and the first of each month for six months. To put one back, see docs/BACKUP.md.
set -uo pipefail
umask 077
SITE="${UTHENGA_SITE:-$HOME/public_html}"; TO="${UTHENGA_BACKUPS:-$HOME/backups/daily}"
PHP="${PHP:-/opt/cpanel/ea-php83/root/usr/bin/php}"; [ -x "$PHP" ] || PHP=$(command -v php)
DUMP=$(command -v mariadb-dump || command -v mysqldump); APP="$SITE/php_app"
CNF=$(mktemp); PART=""; trap 'rm -f "$CNF"; [ -n "$PART" ] && rm -rf "$PART"' EXIT

tell() { # ok(1/0) bytes kept why: shown under Health in the office. A failure keeps the time of the last good copy.
  "$PHP" -d display_errors=0 -r 'chdir($argv[1]); require "config.php"; require_once "db.php"; $o=json_decode((string)getSetting("last_backup",""),true)?:[]; setSetting("last_backup", json_encode($argv[2]==="1" ? ["ok"=>1,"at"=>time(),"bytes"=>(int)$argv[3],"kept"=>(int)$argv[4]] : ["ok"=>0,"at"=>$o["at"]??0,"why"=>$argv[5]]));' "$APP" "$1" "$2" "$3" "$4" >/dev/null 2>&1
}
fail() { echo "Uthenga backup FAILED: $1"; tell 0 0 0 "$1"; exit 1; }

make() {
  mkdir -p "$TO" || fail "The backup folder could not be made."
  # The server is shared and nearly full, so never take the last of its room.
  [ "$(df -Pk "$TO" | awk 'NR==2{print $4}')" -gt 1048576 ] || fail "There is less than 1 GB free on the server."
  DB=$("$PHP" -d display_errors=0 -r 'require $argv[1]."/config.php"; $q=fn($v)=>"\"".addcslashes($v,"\\\"")."\""; file_put_contents($argv[2],"[client]\nuser=".$q(DB_USER)."\npassword=".$q(DB_PASS)."\n".(DB_SOCKET!==""?"socket=".$q(DB_SOCKET):"host=".$q(DB_HOST)."\nport=".DB_PORT)."\n"); echo DB_NAME;' "$APP" "$CNF")
  [ -n "$DB" ] || fail "The database settings could not be read."
  PART="$TO/.part-$$"; mkdir "$PART" || fail "The backup folder could not be written to."
  "$DUMP" --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers "$DB" 2>"$PART/err" | gzip > "$PART/database.sql.gz" || fail "The database could not be copied."
  gzip -dc "$PART/database.sql.gz" | tail -1 | grep -q 'Dump completed' || fail "The database copy is not complete."
  [ "$(gzip -dc "$PART/database.sql.gz" | grep -cE 'CREATE TABLE `(users|bookings|transactions)`')" -ge 3 ] || fail "The database copy has no bookings or accounts in it."
  local files=(); for f in uploads assets/images/events storage/papers storage/pictures storage/venue-media storage/accommodation-media storage/accommodation-documents .env config.local.php storage/data.key storage/push.key; do [ -e "$APP/$f" ] && files+=("$f"); done
  tar -C "$APP" -czf "$PART/files.tar.gz" "${files[@]}" 2>"$PART/err" && gzip -t "$PART/files.tar.gz" || fail "The photos could not be copied."
  git -C "$SITE" rev-parse HEAD > "$PART/version" 2>/dev/null; rm -f "$PART/err"
  local day; day=$(date +%Y-%m-%d); rm -rf "${TO:?}/$day"; mv "$PART" "$TO/$day" || fail "The copy could not be put in its place."; PART=""
  # Clear what is older than two weeks, only among folders named by date and only now that a new copy is safe.
  local old d; old=$(date -d '14 days ago' +%Y-%m-%d); local oldest; oldest=$(date -d '6 months ago' +%Y-%m-%d)
  for d in "$TO"/20[0-9][0-9]-[01][0-9]-[0-3][0-9]; do
    [ -d "$d" ] || continue; local n=${d##*/}
    if [[ "$n" < "$oldest" ]] || { [[ "$n" < "$old" ]] && [ "${n:8:2}" != 01 ]; }; then rm -rf "$d"; fi
  done
  local bytes kept; bytes=$(du -sk "$TO/$day" | cut -f1); kept=$(ls -d "$TO"/20*-*-* | wc -l); tell 1 $((bytes * 1024)) "$kept" ""
  echo "Backup $day done, $(du -sh "$TO/$day" | cut -f1), $kept kept."
}

case "${1:-}" in
'') make ;;
install)
  make; ME="$SITE/scripts/backup.sh"; HOUR=$(date -d "$(TZ=UTC date -d 'tomorrow 01:17' '+%Y-%m-%d %H:%M') UTC" '+%M %H')
  { crontab -l 2>/dev/null | grep -vF "$ME"; echo "$HOUR * * * /bin/bash $ME 2>&1 | grep FAILED"; } | crontab - && crontab -l | grep -F "$ME" ;;
list) du -sh "$TO"/20*-*-* 2>/dev/null ;;
*) sed -n 2,6p "$0" ;;
esac
