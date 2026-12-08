#!/usr/bin/env bash
# Čtvrtá vlna Z14: vrstva D, losování bez kamery a bez dumpu.
# Běžící databázi nemaže. --reset ani docker compose down -v nevolá.
# Prepare nechá seed účtů. Přepínač vp.losovani jen na čas běhu a na konci ho vrátí.
# Po prepare je v kontejneru opcache.validate_timestamps=0, po běhu (i při pádu) zase 1.
#
# Z kořene repa ve WSL:
#   bash tests/e2e/fixture/run-wave4.sh

set -euo pipefail

if [[ $# -gt 0 ]]; then
  echo "Čtvrtá vlna nepřijímá argumenty. Volume se nemaže, --reset nepoužívejte." >&2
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

echo "Čtvrtá vlna Z14: losování bez kamery (vp.losovani, pak vypnuto). Bez mazání volume."

bash "$PREPARE"

opcache_e2e_off

run_layer() {
  local layer="$1"
  bash "$PREPARE" --flags "$layer"
  (
    cd "$E2E_DIR"
    E2E_LAYER_D="$layer" npx playwright test specs/d-losovani.spec.ts
  )
}

run_layer d
run_layer d0
