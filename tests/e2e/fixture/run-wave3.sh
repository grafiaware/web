#!/usr/bin/env bash
# Třetí vlna Z14: vrstva C, role a správa účtů (bez dumpu, bez Red CMS).
# Běžící databázi nemaže. --reset ani docker compose down -v nevolá.
# Prepare založí seed účtů. Přepínače K1, pak K2, pak K0 jen na čas běhu a na konci je vrátí.
# Po prepare je v kontejneru opcache.validate_timestamps=0, po běhu (i při pádu) zase 1.
#
# Z kořene repa ve WSL:
#   bash tests/e2e/fixture/run-wave3.sh

set -euo pipefail

if [[ $# -gt 0 ]]; then
  echo "Třetí vlna nepřijímá argumenty. Volume se nemaže, --reset nepoužívejte." >&2
  exit 2
fi

FIXTURE_DIR=$(cd "$(dirname "$0")" && pwd)
E2E_DIR=$(cd "$FIXTURE_DIR/.." && pwd)
ROOT=$(cd "$FIXTURE_DIR/../../.." && pwd)
PREPARE="$FIXTURE_DIR/prepare.sh"
cd "$ROOT"
# shellcheck source=opcache-e2e.sh
source "$FIXTURE_DIR/opcache-e2e.sh"

restore() {
  bash "$PREPARE" --flags restore || true
  opcache_e2e_restore || true
}
trap restore EXIT

echo "Třetí vlna Z14: role a správa účtů (K1, K2, K0). Bez mazání volume."

bash "$PREPARE"

docker compose exec -T web php tests/e2e/fixture/seed-accounts.php --check-pages

opcache_e2e_off

run_layer() {
  local layer="$1"
  bash "$PREPARE" --flags "$layer"
  (
    cd "$E2E_DIR"
    E2E_LAYER_C="$layer" npx playwright test specs/c-ucty.spec.ts
  )
}

run_layer k1
run_layer k2
run_layer k0
