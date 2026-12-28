#!/bin/bash
# Puts a new version of Uthenga on the cPanel account. Never prints a password.
#   golive.sh rehearse   copy the live database, update the copy, open the main pages
#   golive.sh live       back up, update the live site and database, check it, undo by itself on failure
#   golive.sh undo       put back the last backup
set -uo pipefail
umask 077
SITE="$HOME/public_html"; REL="$HOME/release"; BK="$HOME/backups"; COPY=uthenga_rehearsal; DOMAIN=uthenga.co
PHP="${PHP:-/opt/cpanel/ea-php83/root/usr/bin/php}"; REF="${REF:-origin/claude/shop-vendors-payments}"
CNF="$HOME/.golive.cnf"; trap 'rm -f "$CNF"' EXIT
# The web server reads the site as another user, so site files must be readable; settings stay private.
open_site() {
  find "$SITE" -path "$SITE/.git" -prune -o -type d -exec chmod 755 {} + ; find "$SITE" -path "$SITE/.git" -prune -o -type f -exec chmod 644 {} +
  chmod 750 "$SITE"; chmod 600 "$SITE/php_app/.env" "$SITE/php_app/config.local.php" "$SITE/php_app/storage/data.key" 2>/dev/null
}
stop() { echo "STOPPED: $*"; exit 1; }

settings() { # $1 = php_app folder
  "$PHP" -d display_errors=0 -r 'require $argv[1]."/config.php"; file_put_contents($argv[2], "[client]\nuser=\"".addslashes(DB_USER)."\"\npassword=\"".addslashes(DB_PASS)."\"\n".(DB_SOCKET!==""?"socket=".DB_SOCKET:"host=".DB_HOST."\nport=".DB_PORT)."\n"); echo DB_NAME," ",DB_USER;' "$1" "$CNF"
}
counts() { mariadb --defaults-extra-file="$CNF" -N "$1" -e "SELECT 'users',COUNT(*) FROM users UNION ALL SELECT 'listings',COUNT(*) FROM listings UNION ALL SELECT 'bookings',COUNT(*) FROM bookings" | tr '\t\n' '= '; echo; }
backup() {
  DIR="$BK/$(date +%Y%m%d-%H%M%S)"; mkdir -p "$DIR"
  mariadb-dump --defaults-extra-file="$CNF" --single-transaction --routines --triggers "$DB" | gzip > "$DIR/database.sql.gz" || stop "database backup failed"
  gzip -dc "$DIR/database.sql.gz" | tail -1 | grep -q 'Dump completed' || stop "database backup is incomplete"
  tar -C "$HOME" --exclude=public_html/.git -czf "$DIR/site.tar.gz" public_html || stop "site backup failed"
  git -C "$SITE" rev-parse HEAD > "$DIR/version"; echo "$DIR" > "$BK/last"
  echo "Backup: $DIR ($(du -sh "$DIR" | cut -f1))"
}
pages() { # $1 = base address; prints one line per page, fails if any is wrong
  local bad=0 u out code
  for u in '' events.php hotels.php transport.php shop.php tourism.php login.php register.php vendor/register.php about.php contact.php; do
    out=$(curl -skL -m 25 -w '\n%{http_code}' "$1/$u"); code=${out##*$'\n'}
    if [ "$code" != 200 ] || grep -qE '(Fatal error|Parse error|Uncaught|<b>Warning)' <<<"$out" || [ ${#out} -lt 2000 ]; then echo "  BAD  $code /$u"; bad=1; else echo "  ok   /$u"; fi
  done; return $bad
}

case "${1:-}" in
rehearse)
  git -C "$SITE" fetch -q origin || stop "could not reach GitHub"
  [ -d "$REL" ] && git -C "$SITE" worktree remove --force "$REL" 2>/dev/null
  git -C "$SITE" worktree prune; git -C "$SITE" worktree add -q --detach "$REL" "$REF" || stop "could not unpack the new version"
  cp "$SITE/php_app/config.local.php" "$REL/php_app/"
  "$PHP" -r 'echo "PHP ",PHP_VERSION,"\n"; foreach(["pdo_mysql","gd","curl","mbstring","openssl","fileinfo","json"] as $e) if(!extension_loaded($e)) echo "MISSING $e\n";'
  read -r DB USER_ <<<"$(settings "$REL/php_app")"; [ -n "$DB" ] || stop "no database settings"
  echo "Live database $DB: $(counts "$DB")"; backup
  uapi Mysql create_database name=$COPY >/dev/null; uapi Mysql set_privileges_on_database user="$USER_" database=$COPY privileges=ALL%20PRIVILEGES >/dev/null
  mariadb --defaults-extra-file="$CNF" $COPY -e "SELECT 1" >/dev/null || stop "could not open the copy"
  mariadb --defaults-extra-file="$CNF" -N $COPY -e "SHOW FULL TABLES" | while read -r t k; do [ "$k" = VIEW ] && echo "DROP VIEW \`$t\`;" || echo "DROP TABLE \`$t\`;"; done | { echo 'SET FOREIGN_KEY_CHECKS=0;'; cat; } | mariadb --defaults-extra-file="$CNF" $COPY
  gzip -dc "$DIR/database.sql.gz" | sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g' | mariadb --defaults-extra-file="$CNF" $COPY || stop "could not fill the copy"
  (cd "$REL/php_app" && DB_NAME=$COPY UTHENGA_DB_NAME=$COPY "$PHP" run_migrations.php) > "$BK/rehearsal.log" 2>&1
  echo "Updates applied: $(grep -c 'Applied successfully' "$BK/rehearsal.log")"; grep -iE '❌|FATAL|SQLSTATE' "$BK/rehearsal.log" | cut -c1-230 | head -12
  echo "Copy after update: $(counts $COPY)"
  cd "$REL/php_app"; DB_NAME=$COPY UTHENGA_DB_NAME=$COPY UTHENGA_BASE_URL=http://127.0.0.1:8099/ UTHENGA_ENV=development "$PHP" -S 127.0.0.1:8099 >"$BK/pages.log" 2>&1 & S=$!
  sleep 2; pages http://127.0.0.1:8099 && DB_NAME=$COPY UTHENGA_DB_NAME=$COPY "$PHP" "$REL/scripts/walk.php" "$REL/php_app" http://127.0.0.1:8099 && echo "REHEARSAL PASSED" || echo "REHEARSAL FOUND PROBLEMS"; kill $S ;;
live)
  read -r DB USER_ <<<"$(settings "$REL/php_app")"; [ -n "$DB" ] || stop "no database settings"
  git -C "$SITE" config core.fileMode false
  [ -z "$(git -C "$SITE" status -s | grep -v error_log)" ] || stop "the live site has files that are not ours; check them first"
  backup; echo "Before: $(counts "$DB")"
  git -C "$SITE" merge -q --ff-only "$(git -C "$REL" rev-parse HEAD)" || stop "could not move to the new version; nothing changed"
  # Settings the new version needs. Secrets are made here and never shown.
  E="$SITE/php_app/.env"; touch "$E"; chmod 600 "$E" "$SITE/php_app/config.local.php"
  need() { "$PHP" -d display_errors=0 -r 'require $argv[1]."/config.php"; exit(uthenga_env($argv[2],"")===""?0:1);' "$SITE/php_app" "$1" && echo "$1=$2" >> "$E" && echo "Added setting $1"; }
  need UTHENGA_BASE_URL https://uthenga.co/
  need UTHENGA_TICKET_SIGNATURE_SECRET "$("$PHP" -r 'echo bin2hex(random_bytes(32));')"
  need UTHENGA_DATA_KEY "$("$PHP" -r 'echo bin2hex(random_bytes(32));')"
  cp "$E" "$DIR/env-after"; mkdir -p "$SITE/php_app/uploads"; rm -f "$SITE"/php_app/cache/*.cache
  uapi LangPHP php_set_vhost_versions version=ea-php83 vhost="$DOMAIN" | grep -q 'status: 1' && echo "PHP is now 8.3" || echo "PHP version was not changed"
  (cd "$SITE/php_app" && "$PHP" run_migrations.php) > "$BK/live.log" 2>&1
  echo "Updates applied: $(grep -c 'Applied successfully' "$BK/live.log")"; echo "After: $(counts "$DB")"
  open_site; uapi NginxCaching clear_cache >/dev/null 2>&1; sleep 12
  if grep -qE '❌|FATAL' "$BK/live.log" || ! pages "https://$DOMAIN"; then echo "Something is wrong, putting the old version back"; exec bash "$0" undo; fi
  echo "LIVE" ;;
undo)
  DIR=$(cat "$BK/last"); [ -s "$DIR/database.sql.gz" ] || stop "no backup"
  read -r DB USER_ <<<"$(settings "$SITE/php_app")"
  git -C "$SITE" reset -q --hard "$(cat "$DIR/version")"; open_site
  mariadb --defaults-extra-file="$CNF" -N "$DB" -e "SHOW FULL TABLES" | while read -r t k; do [ "$k" = VIEW ] && echo "DROP VIEW \`$t\`;" || echo "DROP TABLE \`$t\`;"; done | { echo 'SET FOREIGN_KEY_CHECKS=0;'; cat; } | mariadb --defaults-extra-file="$CNF" "$DB"
  gzip -dc "$DIR/database.sql.gz" | mariadb --defaults-extra-file="$CNF" "$DB" && echo "Old version is back"
  uapi LangPHP php_set_vhost_versions version=inherit vhost="$DOMAIN" >/dev/null; uapi NginxCaching clear_cache >/dev/null 2>&1 ;;
*) sed -n 2,6p "$0" ;;
esac
