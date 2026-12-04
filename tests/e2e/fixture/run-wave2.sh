#!/usr/bin/env bash
# Druhá vlna Z14: zbytek vrstvy B (A4, A10–A15, odesílatel D2).
# Běžící databázi nemaže. --reset ani docker compose down -v nevolá.
# Přepínače zapne jen na čas běhu a na konci je vrátí. Do gitu se nezapisují.
#
# Z kořene repa ve WSL:
#   bash tests/e2e/fixture/run-wave2.sh

set -euo pipefail

if [[ $# -gt 0 ]]; then
  echo "Druhá vlna nepřijímá argumenty. Volume se nemaže, --reset nepoužívejte." >&2
  exit 2
fi

FIXTURE_DIR=$(cd "$(dirname "$0")" && pwd)
E2E_DIR=$(cd "$FIXTURE_DIR/.." && pwd)
PREPARE="$FIXTURE_DIR/prepare.sh"

restore() {
  bash "$PREPARE" --flags restore || true
}
trap restore EXIT

echo "Druhá vlna Z14: A4, A10–A15 a odesílatel D2. Bez mazání volume."

bash "$PREPARE"

bash "$PREPARE" --flags on
(
  cd "$E2E_DIR"
  E2E_AUTH_FLAGS=on npx playwright test specs/b-auth-vlna2.spec.ts
)
