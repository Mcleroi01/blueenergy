#!/usr/bin/env bash
# Remet la base de simulation à zéro puis rejoue l'import.
# Usage : bash tests/simulation/run.sh   (MariaDB/MySQL local sur 127.0.0.1:3307, root sans mot de passe)
#   MySQL 8 de WAMP en mode strict comme un serveur par défaut :
#   PORT=3306 SIM_SQL_MODE="ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION" bash tests/simulation/run.sh
set -e
cd "$(dirname "$0")/../.."
MYSQL="${MYSQL:-/c/wamp64/bin/mysql/mysql8.3.0/bin/mysql.exe}"
PORT="${PORT:-3307}"
"$MYSQL" -h127.0.0.1 -P"$PORT" -uroot < tests/simulation/schema_sim.sql
"$MYSQL" -h127.0.0.1 -P"$PORT" -uroot < tests/simulation/seed_sim.sql
INIT="SET SESSION sql_mode='${SIM_SQL_MODE:-}'"
[ -z "${SIM_SQL_MODE+x}" ] && INIT="SELECT 1"
for f in db/migrations/*.sql; do "$MYSQL" -h127.0.0.1 -P"$PORT" -uroot --default-character-set=utf8mb4 --init-command="$INIT" blue_sim < "$f"; done
php -d error_reporting=E_ALL^E_DEPRECATED tests/simulation/run_import_sim.php 127.0.0.1 "$PORT" root ""
