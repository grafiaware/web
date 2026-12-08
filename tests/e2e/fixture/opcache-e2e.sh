# Přepnutí opcache.validate_timestamps na čas běhu vln Z14.
# Source z run-wave1.sh, run-wave2.sh, run-wave3.sh a run-wave4.sh, nespouštět samostatně.
#
# Vývojový obraz má validate_timestamps=1 a revalidate_freq=2.
# Tady se do kontejneru web zapíše krátké ini s 0 (řadí se až za 99-grafia-web.ini),
# web se restartuje a skript počká, až odpoví. Po testu, i když spadne,
# trap soubor smaže a web restartuje znovu, ať platí zase 1 a revalidate_freq=2.
# Volume databáze se nemaže. --reset ani docker compose down -v se odsud nevolá.
# php.ini v gitu se nepřepisuje.

if [[ "${BASH_SOURCE[0]}" == "$0" ]]; then
  echo "opcache-e2e.sh se sourceuje z run-wave1.sh, run-wave2.sh, run-wave3.sh a run-wave4.sh." >&2
  exit 2
fi

_opcache_fixture_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
_opcache_root=$(cd "$_opcache_fixture_dir/../../.." && pwd)
_opcache_e2e_ini=/usr/local/etc/php/conf.d/zz-e2e-opcache.ini
_opcache_e2e_applied=0

_opcache_compose() {
  docker compose --project-directory "$_opcache_root" "$@"
}

# Stejné čekání jako wait_http v prepare.sh.
_opcache_e2e_wait() {
  local i code
  for i in $(seq 1 60); do
    code=$(_opcache_compose exec -T web curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1/ || true)
    if [[ "$code" =~ ^[0-9]+$ && "$code" != "000" ]]; then
      return 0
    fi
    sleep 2
  done
  echo "Web v kontejneru neodpověděl na http://127.0.0.1/." >&2
  return 1
}

# Volat až po prepare: --reset udělá down -v a nový kontejner by ini ztratil.
opcache_e2e_off() {
  _opcache_e2e_applied=1
  echo "E2E: v kontejneru web opcache.validate_timestamps=0. Po běhu se vrátí 1 a revalidate_freq=2."
  printf '%s\n' 'opcache.validate_timestamps=0' | _opcache_compose exec -T web tee "$_opcache_e2e_ini" >/dev/null
  _opcache_compose restart web
  _opcache_e2e_wait
}

opcache_e2e_restore() {
  if [[ "${_opcache_e2e_applied:-0}" -ne 1 ]]; then
    return 0
  fi
  _opcache_e2e_applied=0
  echo "E2E: mazání dočasného ini, web znovu s opcache.validate_timestamps=1 a revalidate_freq=2."
  _opcache_compose exec -T web rm -f "$_opcache_e2e_ini" || true
  if ! _opcache_compose restart web; then
    echo "Nepodařilo se restartovat web po návratu opcache.validate_timestamps=1." >&2
    return 0
  fi
  _opcache_e2e_wait || echo "Web po návratu opcache.validate_timestamps=1 neodpověděl." >&2
  return 0
}
