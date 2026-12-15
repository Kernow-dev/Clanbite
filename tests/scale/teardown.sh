#!/bin/bash
# Drops the throwaway database. Refuses any name that does not end in _scale_test.
set -eu
MYSQL=${MYSQL:-mysql}
MYSQL_ARGS=${MYSQL_ARGS:-}
DB=${DB:-clanbite_scale_test}
case "$DB" in *_scale_test) ;; *) echo "Refusing: DB must end in _scale_test (got $DB)." >&2; exit 2;; esac
"$MYSQL" $MYSQL_ARGS -e "DROP DATABASE IF EXISTS \`$DB\`;"
echo "Dropped $DB."
