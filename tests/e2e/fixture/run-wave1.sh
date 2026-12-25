#!/usr/bin/env bash
# První vlna Z14: fixture, pak Playwright A (kouř + last GET) + B se zapnutými přepínači, pak C1/C4 s vypnutými.
# Přepínače se na konci vrátí (i když test spadne). Do gitu se nezapisují.
# Po prepare je v kontejneru opcache.validate_timestamps=0, po běhu (i při pádu) zase 1.
#
#   bash tests/e2e/fixture/run-wave1.sh
#   bash tests/e2e/fixture/run-wave1.sh --reset

set -euo pipefail

FIXTURE_DIR=$(cd "$(dirname "$0")" && pwd)
E2E_DIR=$(cd "$FIXTURE_DIR/.." && pwd)
PREPARE="$FIXTURE_DIR/prepare.sh"
# shellcheck source=opcache-e2e.sh
source "$FIXTURE_DIR/opcache-e2e.sh"

restore() {
  bash "$PREPARE" --flags restore || true
  opcache_e2e_restore || true
}
trap restore EXIT

args=()
if [[ "${1:-}" == "--reset" ]]; then
  args+=(--reset)
fi

bash "$PREPARE" "${args[@]}"

opcache_e2e_off

bash "$PREPARE" --flags on
(
  cd "$E2E_DIR"
  E2E_AUTH_FLAGS=on npx playwright test specs/smoke.spec.ts specs/a-last-get.spec.ts specs/b-auth.spec.ts
)

bash "$PREPARE" --flags off
(
  cd "$E2E_DIR"
  E2E_AUTH_FLAGS=off npx playwright test specs/b-auth.spec.ts
)
