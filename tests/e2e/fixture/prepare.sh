#!/usr/bin/env bash
# Fixture první vlny Z14. Klikací testy nespouští.
#
# Z kořene repa nebo odkudkoli:
#   bash tests/e2e/fixture/prepare.sh              # schéma, pokud chybí, a pending migrace přes CLI
#   bash tests/e2e/fixture/prepare.sh --reset      # docker compose down -v a znovu
#   bash tests/e2e/fixture/prepare.sh --dump DIR   # volitelný dump mimo repo, pak CLI migrace
#   bash tests/e2e/fixture/prepare.sh --flags on|off|k1|k2|k0|d|d0|restore
#
# Seed účtů vrstvy C zakládá (heslo jen do gitignore .seed.json).
# Vrstva D si losování založí v UI, sem se neseeduje.
# Na Windows: Git Bash nebo WSL. Přepínače v gitu zůstávají vypnuté (restore).
# --flags: on|off (vrstva B), k1|k2|k0 (vrstva C), d|d0 (vrstva D), restore.

set -euo pipefail

FIXTURE_DIR=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$FIXTURE_DIR/../../.." && pwd)
cd "$ROOT"

FEATURES="app/Site/NajdiSi/ConfigurationFeatures.php"
BACKUP="$FIXTURE_DIR/.features.php.bak"
RESET=0
DUMP=""
FLAGS=""

while [[ $# -gt 0 ]]; do
  case "$1" in
    --reset) RESET=1; shift ;;
    --dump) DUMP="${2:-}"; shift 2 ;;
    --flags) FLAGS="${2:-}"; shift 2 ;;
    *) echo "Neznámý argument: $1" >&2; exit 2 ;;
  esac
done

sql_client() {
  if docker compose exec -T db mariadb --version >/dev/null 2>&1; then
    echo mariadb
  else
    echo mysql
  fi
}

wait_http() {
  local i code
  for i in $(seq 1 60); do
    code=$(docker compose exec -T web curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/ || true)
    if [[ "$code" =~ ^[0-9]+$ && "$code" != "000" ]]; then
      return 0
    fi
    sleep 2
  done
  echo "Web v kontejneru neodpověděl na http://127.0.0.1/." >&2
  exit 1
}

# Po zápisu ConfigurationFeatures.php. Restart je jen služba web, volume
# databáze se nemaže. Konfigurace site je na opcache blacklistu, takže se
# z disku načte i při validate_timestamps=0 (vlna e2e to na čas běhu zapne).
reload_web_php() {
  if docker compose ps --status running --services 2>/dev/null | grep -qx web; then
    docker compose restart web
    wait_http
  fi
}

apply_flags() {
  local mode="$1"
  if [[ "$mode" == "restore" ]]; then
    if [[ -f "$BACKUP" ]]; then
      cp "$BACKUP" "$FEATURES"
      rm -f "$BACKUP"
      reload_web_php
    fi
    return 0
  fi
  if [[ "$mode" != "on" && "$mode" != "off" && "$mode" != "k1" && "$mode" != "k2" && "$mode" != "k0" && "$mode" != "d" && "$mode" != "d0" ]]; then
    echo "--flags chce on, off, k1, k2, k0, d, d0 nebo restore." >&2
    exit 2
  fi
  if [[ ! -f "$BACKUP" ]]; then
    cp "$FEATURES" "$BACKUP"
  fi
  python3 "$FIXTURE_DIR/set-flags.py" "$FEATURES" "$mode"
  reload_web_php
}

# Stejný MigrationRunner jako /build, bez HTTP. Routa /build má Firewall HasRole SUPERVISOR
# a curl bez session dostane 403. Heslo ani výjimku pro localhost sem nedávejte.
migrate_pending() {
  if ! docker compose exec -T web php scripts/db-rebuild.php --migrate --target=auth,events,red; then
    echo "Migrace auth, events nebo red selhala (CLI, bez /build)." >&2
    exit 1
  fi
}

pick_dump() {
  local dir="$1" name
  shift
  for name in "$@"; do
    if [[ -f "$dir/$name" ]]; then
      echo "$dir/$name"
      return 0
    fi
  done
  return 1
}

import_dump() {
  local dir="$1" client auth events red
  client=$(sql_client)
  auth=$(pick_dump "$dir" auth.sql single_login.sql) || { echo "V dumpu chybí auth.sql nebo single_login.sql." >&2; exit 1; }
  events=$(pick_dump "$dir" events.sql) || { echo "V dumpu chybí events.sql." >&2; exit 1; }
  red=$(pick_dump "$dir" red.sql najdisi.sql) || { echo "V dumpu chybí red.sql nebo najdisi.sql." >&2; exit 1; }
  docker compose exec -T db "$client" -uroot -proot --default-character-set=utf8mb4 single_login < "$auth"
  docker compose exec -T db "$client" -uroot -proot --default-character-set=utf8mb4 events < "$events"
  docker compose exec -T db "$client" -uroot -proot --default-character-set=utf8mb4 najdisi < "$red"
}

table_count() {
  local client schema table
  client=$(sql_client)
  schema="$1"
  table="$2"
  docker compose exec -T db "$client" -uroot -proot -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${schema}' AND table_name='${table}'"
}

if [[ -n "$FLAGS" ]]; then
  apply_flags "$FLAGS"
  exit 0
fi

if [[ "$RESET" -eq 1 ]]; then
  docker compose down -v
fi

docker compose up -d --wait
wait_http

site=$(docker compose exec -T web php -r 'echo require "app/Site/active-site.php";')
if [[ "$site" != "NajdiSi" ]]; then
  echo "Aktivní site je '${site}'. E2E první vlny čeká NajdiSi (soubor neměňte v gitu)." >&2
  exit 1
fi

if ! docker compose exec -T web test -f vendor/autoload.php; then
  echo "Chybí vendor/. V kontejneru: docker compose exec web composer install" >&2
  exit 1
fi

if [[ -n "$DUMP" ]]; then
  import_dump "$DUMP"
else
  reg=$(table_count single_login registration || echo 0)
  if [[ "${reg//[[:space:]]/}" == "0" ]]; then
    docker compose exec -T web php scripts/db-rebuild.php --target=all --yes
  fi
fi

migrate_pending

if ! docker compose exec -T web php tests/e2e/fixture/seed-accounts.php; then
  echo "Seed účtů vrstvy C selhal." >&2
  exit 1
fi

echo "Fixture: auth, events a red nemají pending migrace. Seed účtů vrstvy C je v DB."
