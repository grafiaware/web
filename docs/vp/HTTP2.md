# HTTP/2 mimo Docker (WAMP / produkce)

Cascade (`public/site/common/js/cascade/cascade.js`) posílá desítky paralelních GET.
Na **HTTP/1.1** prohlížeč typicky omezí počet spojení na host (~6) a zbylé requesty čekají
ve frontě (**blocked** v DevTools). **HTTP/2** multiplexuje přes jedno spojení a frontu
u kaskády výrazně zkrátí.

## Rozsah („všude mimo Docker“)

| Prostředí | Tento dokument | Kde je Docker část |
|-----------|----------------|--------------------|
| **WAMP / XAMPP / Apache na hostu** (vývoj bez Dockeru) | ano — konfigurace vhostu + ověření | — |
| **Produkční hosting** (Apache s `.htaccess`; nginx jen pokud je v cestě před Apache) | ano — doporučená konfigurace + kontrola `.htaccess` | — |
| **Docker Desktop** (`docker/`, `docker-compose.yml`) | ne — neměnit zde | [PR #252](https://github.com/grafiaware/web/pull/252) |

Analýza HAR (Docker vs WAMP, obě HTTP/1.1): projektový store `docs/har-docker-vs-wamp.md`
(projekt *db migration*). Docker: opcache v #252; HTTP/2 na Apache `Protocols h2` s MPM prefork
**nefunguje** (AH10034) — oprava je edge Caddy (`proxy`) před Apachem, viz [DOCKER.md](DOCKER.md) § HTTP/2.

## Proč HTTPS

Prohlížeče jedou HTTP/2 prakticky jen jako **`h2` přes TLS** (ALPN). Cleartext **`h2c`**
prohlížeče nepoužívají — hodí se jen pro `curl --http2` / interní proxy. Pro WAMP i produkci
proto počítejte s **SSL vhostem** a důvěryhodným (nebo lokálně důvěryhodným) certifikátem.

Požadavky Apache: **2.4.17+**, modul **`mod_http2`**, **`mod_ssl`**, OpenSSL s ALPN.

---

## WAMP / Apache na Windows (vývoj)

### 1. Moduly

V `httpd.conf` (WAMP: Apache → httpd.conf / „LoadModule“) odkomentujte / doplňte:

```apache
LoadModule http2_module modules/mod_http2.so
LoadModule ssl_module modules/mod_ssl.so
LoadModule headers_module modules/mod_headers.so
```

Restart Apache. Bez `mod_http2` direktivu `Protocols` Apache ignoruje nebo odmítne.

### 2. SSL certifikát

Pro lokální HTTPS:

- **mkcert** (doporučeno): důvěryhodný cert pro `localhost` / váš hostname, nebo
- self-signed (prohlížeč varuje; DevTools i tak ukáže `h2`, pokud ALPN projde).

Cesty k `cert.pem` / `key.pem` nastavte ve VirtualHost (viz vzor níže).

### 3. VirtualHost

Vzor: [`apache-http2-ssl-vhost.example.conf`](apache-http2-ssl-vhost.example.conf).
Klíčové řádky ve `<VirtualHost *:443>`:

```apache
SSLEngine on
SSLCertificateFile "C:/cesta/k/cert.pem"
SSLCertificateKeyFile "C:/cesta/k/key.pem"

# Prohlížeč: h2. Fallback http/1.1. h2c jen cleartext (curl / proxy).
Protocols h2 h2c http/1.1
```

`DocumentRoot` / `RewriteBase` nechte podle stávajícího WAMP setupu
(v kořeni repa bývá `RewriteBase "/web/"` — viz root `.htaccess`; na hostingu `/`).

HTTP vhost (`*:80`) může mít `Protocols h2c http/1.1` pro testy přes curl; prohlížeč
pro vývoj používejte na **https://…**.

### 4. Ověření

**DevTools (Chrome / Edge / Firefox):**

1. Otevřete stránku přes **HTTPS**.
2. Síť → pravý klik na hlavičky sloupců → zapněte **Protocol** / **Protokol**.
3. U document i cascade XHR/fetch musí být **`h2`** (ne `http/1.1`).

**curl:**

```bash
curl -sI --http2 https://localhost/web/ | head -n 5
# očekávejte: HTTP/2 200  (nebo HTTP/2 30x)
```

Volitelně: `curl -sI --http2 -o /dev/null -w '%{http_version}\n' https://localhost/web/`
→ `2`.

**Typické chyby**

| Symptom | Co zkontrolovat |
|---------|-----------------|
| Pořád `http/1.1` v DevTools | Otevřený HTTP (ne HTTPS); chybí `mod_http2`; `Protocols` mimo SSL vhost |
| Apache nestartuje | Apache starší než 2.4.17; špatná cesta k `mod_http2.so` |
| `curl --http2` OK, prohlížeč ne | Self-signed + striktní klient; zkuste mkcert |

---

## Produkce (hosting)

Repo **nedodává** produkční vhost ani nginx conf — deploy je site NajdiSi + Apache
s `.htaccess` (`__hosting/.htaccess`, root `.htaccess_hosting`). HTTP/2 se zapíná
**ve VirtualHost / server config** u poskytovatele (nebo reverse proxy před Apache).

### Apache (typický shared / VPS)

Stejný princip jako WAMP:

```apache
Protocols h2 http/1.1
```

uvnitř SSL `<VirtualHost *:443>` (případně globálně pro SSL). Ujistěte se, že panel
hostingu / reverse proxy (Cloudflare, nginx) **nechá** ALPN `h2` na klientovi —
někdy TLS ukončí proxy a k Apache jde HTTP/1.1; to je v pořádku, pokud **prohlížeč↔proxy**
jede h2.

### nginx (jen pokud je před Apache / jako edge)

```nginx
listen 443 ssl http2;
# nebo nověji: listen 443 ssl; http2 on;
```

(konkrétní syntaxe dle verze nginx). Aplikace v tomto repu nginx conf necommituje.

### `.htaccess` v aplikaci

Kontrola v repu: root `.htaccess`, `public/.htaccess`, `__hosting/.htaccess`,
`.htaccess_hosting` — **žádná** direktiva nevnucuje HTTP/1.1, `Connection: close`
ani nevypíná keep-alive. `Protocols` do `.htaccess` nedávejte (patří do server/vhost;
na shared hostingu často `AllowOverride` stejně nepovolí).

### Nasazení / ověření na produkci

1. Po zapnutí h2 na vhostu / CDN: hard refresh, DevTools → Protocol = **`h2`**.
2. `curl -sI --http2 https://<produkční-host>/ | head`
3. Načíst stránku s cascade (např. nabídka pozic) — u paralelních GET by mělo
   klesnout **blocked** oproti HTTP/1.1 (TTFB samotné PHP se HTTP/2 nemění).
4. Regrese: přihlášení, upload, QR/skener (HTTPS už je nutné z jiných důvodů).

Pokud hosting h2 neumožní změnit sám: ticket na podporu („zapnout HTTP/2 / ALPN na SSL vhostu“).

---

## Aplikační strana (audit, beze změny chování)

Prohledáno: `cascade.js`, společné JS, `src` (Connection/Protocols), `.htaccess*`.

| Nález | Verdikt |
|-------|---------|
| Domain sharding / více hostů pro statiku | **není** |
| Umělé omezení paralelních `fetch` | **není** — vlna = `Promise.allSettled` na všechny `.cascade` najednou |
| `Connection: close` / keep-alive hacky v PHP/`.htaccess` | **není** |
| Vlastní hlavičky vynucující HTTP/1.1 | **není** (`X-Cascade` jen značí cascade GET) |
| `header("HTTP/1.1 …")` ve upload kontrolérech | status-line string; s h2 server mapuje na stejný status — **nechat** |
| `getCacheControl()` v cascade vrací natvrdo `'default'` | drobnost vůči frontě HTTP/1.1; měnit jen s jasným cache modelem |

**Návrhy do budoucna** (ne v tomto PR — změna chování / API, nesmí rozbít jiné sites):

1. Agregační endpoint (firma + joby + tagy v 1–2 odpovědích) — největší zisk na kritické cestě kaskády.
2. Méně zanořených loaderů ve static šablonách (méně sériových vln) — UX stejné možné.
3. Až bude všude h2, **nepřidávat** sharding ani limity concurrency v JS „pro jistotu“.

Sdílený `src` / `cascade.js` v tomto PR **neměníme**.

---

## Související

- Docker opcache: [PR #252](https://github.com/grafiaware/web/pull/252); Docker HTTP/2 (Caddy `proxy`): [DOCKER.md](DOCKER.md)
- Lokální setup bez Dockeru: [SETUP.md](SETUP.md)
- Vzor SSL vhostu: [`apache-http2-ssl-vhost.example.conf`](apache-http2-ssl-vhost.example.conf)
