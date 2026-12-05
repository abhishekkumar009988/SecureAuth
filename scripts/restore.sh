#!/bin/sh
set -eu
: "${AGE_IDENTITY:?Set the age identity file}"
: "${RESTORE_DATABASE:?Set a new empty restore database name}"
case "$RESTORE_DATABASE" in restore_[a-zA-Z0-9_]*) ;; *) echo 'Use a restore_ database.' >&2; exit 1;; esac
case "$RESTORE_DATABASE" in *[!a-zA-Z0-9_]*) exit 1;; esac
umask 077
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
age -d -i "$AGE_IDENTITY" -o "$tmp/restore.sql" "$1"
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "CREATE DATABASE $1"' sh "$RESTORE_DATABASE"
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$1"' sh "$RESTORE_DATABASE" <"$tmp/restore.sql"
