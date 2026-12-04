#!/bin/bash
set -euo pipefail

# Aplikace v konfiguraci míří na 127.0.0.1:3306 a SMTP localhost:25.
# V Docker síti jsou služby `db` a `mail` — přesměrujeme je na localhost v kontejneru,
# aby nebylo nutné měnit Configuration*.php všech sites.
DB_UPSTREAM_HOST="${WEB_DB_UPSTREAM_HOST:-db}"
DB_UPSTREAM_PORT="${WEB_DB_UPSTREAM_PORT:-3306}"
MAIL_UPSTREAM_HOST="${WEB_MAIL_UPSTREAM_HOST:-mail}"
MAIL_UPSTREAM_PORT="${WEB_MAIL_UPSTREAM_PORT:-25}"

if command -v socat >/dev/null 2>&1; then
  socat TCP-LISTEN:3306,bind=127.0.0.1,fork,reuseaddr "TCP:${DB_UPSTREAM_HOST}:${DB_UPSTREAM_PORT}" &
  socat TCP-LISTEN:25,bind=127.0.0.1,fork,reuseaddr "TCP:${MAIL_UPSTREAM_HOST}:${MAIL_UPSTREAM_PORT}" &
fi

# TLS vhost zapnout jen když existují certifikáty (jinak běží jen HTTP).
if [[ -f /etc/apache2/ssl/cert.pem && -f /etc/apache2/ssl/key.pem ]]; then
  a2ensite grafia-web-ssl >/dev/null 2>&1 || true
else
  a2dissite grafia-web-ssl >/dev/null 2>&1 || true
  echo "WARN: chybí docker/certs/cert.pem nebo key.pem — HTTPS vypnuto. Spusťte docker/certs/generate-certs.sh" >&2
fi

# ServerName globálně (platí mimo VirtualHost). ServerAlias smí být JEN uvnitř
# <VirtualHost> — jinak AH00526 a Apache padá (viz conf-enabled/servername.conf).
SERVER_NAME="${WEB_PUBLIC_HOST:-${WEB_SERVER_NAME:-web.local}}"
SERVER_NAME="${SERVER_NAME%%:*}"
echo "ServerName ${SERVER_NAME}" > /etc/apache2/conf-available/servername.conf
a2enconf servername >/dev/null 2>&1 || true

# Jména pro HTTP i HTTPS vhost (Include v docker/apache/vhost*.conf)
{
  echo "ServerName ${SERVER_NAME}"
  echo "ServerAlias localhost"
  DEV_HOSTS="${WEB_DEV_HOSTS:-ps.dev.local,vs.dev.local,ks.dev.local}"
  IFS=',' read -ra NAMES <<< "$DEV_HOSTS"
  for n in "${NAMES[@]}"; do
    n="$(echo "$n" | xargs)"
    n="${n%%:*}"
    if [[ -n "$n" && "$n" != "localhost" && "$n" != "$SERVER_NAME" ]]; then
      echo "ServerAlias ${n}"
    fi
  done
} > /etc/apache2/grafia-server-names.inc

# Aplikace volá sama sebe přes HTTP(S) na jméno z prohlížeče (ValidatingService → auth/v1/validuser po přihlášení).
# 1) Vývojová jména (WEB_DEV_HOSTS, WEB_PUBLIC_HOST) kontejner nezná – míří na 127.0.0.1 (vlastní Apache).
# 2) Vývojový certifikát (mkcert ca.pem, jinak self-signed cert.pem) přidat mezi důvěryhodné, jinak PHP odmítne HTTPS
#    („certificate verify failed“) a uživatel dostane hlášku „Spojení s auth serverem se nezdařilo“.
{
  for n in "${NAMES[@]}" "$SERVER_NAME"; do
    n="$(echo "$n" | xargs)"
    n="${n%%:*}"
    if [[ -n "$n" && "$n" != "localhost" ]] && ! grep -qE "[[:space:]]${n//./\\.}([[:space:]]|$)" /etc/hosts; then
      echo "127.0.0.1 ${n}" >> /etc/hosts
    fi
  done
} 2>/dev/null || true

DEV_CA=""
if [[ -f /etc/apache2/ssl/ca.pem ]]; then
  DEV_CA=/etc/apache2/ssl/ca.pem
elif [[ -f /etc/apache2/ssl/cert.pem ]]; then
  DEV_CA=/etc/apache2/ssl/cert.pem
fi
if [[ -n "$DEV_CA" ]] && command -v update-ca-certificates >/dev/null 2>&1; then
  cp "$DEV_CA" /usr/local/share/ca-certificates/grafia-web-dev.crt
  update-ca-certificates >/dev/null 2>&1 || echo "WARN: update-ca-certificates selhalo – HTTPS volání aplikace na sebe sama nemusí fungovat" >&2
fi

exec "$@"
