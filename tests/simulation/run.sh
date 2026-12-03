#!/usr/bin/env bash
# Remet la base de simulation à zéro puis rejoue l'import.
# Usage : bash tests/simulation/run.sh   (MySQL local sur 127.0.0.1:3307, root sans mot de passe)
set -e
cd "$(dirname "$0")/../.."
MYSQL="${MYSQL:-/c/wamp64/bin/mysql/mysql8.3.0/bin/mysql.exe}"
PORT="${PORT:-3307}"
"$MYSQL" -h127.0.0.1 -P"$PORT" -uroot < tests/simulation/schema_sim.sql
"$MYSQL" -h127.0.0.1 -P"$PORT" -uroot < tests/simulation/seed_sim.sql
for f in db/migrations/*.sql; do "$MYSQL" -h127.0.0.1 -P"$PORT" -uroot blue_sim < "$f"; done
php -d error_reporting=E_ALL^E_DEPRECATED tests/simulation/run_import_sim.php 127.0.0.1 "$PORT" root ""
