#!/bin/bash
# Creates the throwaway database and copies the TABLE STRUCTURE (no data) of a WordPress site that has Clanbite and its add-ons active,
# so the seeded tables match the real schema. Read-only on the source database.
#
#   MYSQL / MYSQLDUMP   clients (defaults: mysql, mysqldump)
#   MYSQL_ARGS          connection options (see seed.sh)
#   SOURCE_DB           database to copy the structure from (required; it is only read)
#   DB                  database to create; must end in _scale_test (default: clanbite_scale_test)
set -eu
MYSQL=${MYSQL:-mysql}
MYSQLDUMP=${MYSQLDUMP:-mysqldump}
MYSQL_ARGS=${MYSQL_ARGS:-}
DB=${DB:-clanbite_scale_test}
: "${SOURCE_DB:?Set SOURCE_DB to the database whose table structure should be copied}"
case "$DB" in *_scale_test) ;; *) echo "Refusing: DB must end in _scale_test (got $DB)." >&2; exit 2;; esac
[ "$DB" = "$SOURCE_DB" ] && { echo "Refusing: DB and SOURCE_DB are the same." >&2; exit 2; }
"$MYSQL" $MYSQL_ARGS -e "CREATE DATABASE \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;"
"$MYSQLDUMP" $MYSQL_ARGS --no-data --skip-add-drop-table --skip-comments "$SOURCE_DB" | "$MYSQL" $MYSQL_ARGS "$DB"
echo "Created $DB with the structure of $SOURCE_DB. Now run: tests/scale/seed.sh"
