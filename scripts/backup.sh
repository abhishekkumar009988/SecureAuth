#!/bin/sh
set -eu
: "${BACKUP_RECIPIENT:?Set an age public recipient}"
dir=${BACKUP_DIR:-./backups}
umask 077
mkdir -p "$dir"
path="$dir/secureauth-$(date -u +%Y%m%dT%H%M%SZ).sql.age"
tmp=$(mktemp -d "$dir/.dump.XXXXXX")
trap 'rm -rf "$tmp"' EXIT
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --no-tablespaces -u"$MYSQL_USER" "$MYSQL_DATABASE"' >"$tmp/db.sql"
age -r "$BACKUP_RECIPIENT" -o "$tmp/encrypted" "$tmp/db.sql"
mv "$tmp/encrypted" "$path"
printf '%s\n' "$path"
