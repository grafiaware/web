# Veletrh práce – vývoj webu

Rozšíření webu pro akci Veletrh práce podle návrhů *Rozšíření služeb veletrhu* a *Zvýšení registrací návštěvníků* (říjen 2026).
Produkčně běží jako site **NajdiSi**.

| Dokument | Obsah |
|---|---|
| [ROADMAP.md](ROADMAP.md) | Větve roadmapy, pracovní balíky, závislosti, vlny |
| [SETUP.md](SETUP.md) | Lokální prostředí pro vývoj |
| [DOCKER.md](DOCKER.md) | Docker Desktop: Apache + PHP + MariaDB + HTTPS/LAN + Playwright |
| [DOCKER-WINDOWS.md](DOCKER-WINDOWS.md) | Windows PowerShell: krok za krokem včetně mobilu / CA |
| [HTTP2.md](HTTP2.md) | HTTP/2 mimo Docker (WAMP + produkce); Docker → [DOCKER.md](DOCKER.md) (Caddy `proxy`) |
| [MIGRACE.md](MIGRACE.md) | Pravidla pro migrace DB v balících VP |
| [PREHLED-ROLI-MENU-STRANEK.md](PREHLED-ROLI-MENU-STRANEK.md) | Role, přidělování rolí, menu Red, oblasti (Můj profil, Profil vystavovatele, Administrace), panel Můj účet, samostatné stránky a navigace na ně |
| [VYDANI.md](VYDANI.md) | Kontrolní seznam vydání do produkce (záloha, sloučení, migrace, přepínače, ověření, návrat) |
| [DEPLOY.md](DEPLOY.md) | CLI deploy souborů na hosting (FTP/SFTP, balík DEP) |
| [testy/](testy/) | Ruční testovací scénáře; [plán E2E](testy/E2E-PLAN.md) (Playwright) |
| [zadani/](zadani/) | Zadání jednotlivých balíků (`<kód>.md`), šablona `_SABLONA.md` |
| [../../AGENTS.md](../../AGENTS.md) | Pravidla pro lidi i agenty |

## Jak se pracuje

```
master  ← produkce (deploy site NajdiSi)
  └─ master-vp  ← integrace veletrhu, přes pull requesty (přímý push jen na pokyn Petra)
       ├─ vp/z8-prepinace      (řešitel A)
       ├─ vp/d1-losovani       (řešitel B)
       └─ vp/g2-hlasovani      (agent)
hotfix/<kód>  ← naléhavá oprava z master, sloučí se do master i master-vp
```

1. **Výběr:** balík s GitHub issue, přiřadit se jako řešitel. Zkontrolovat, že závislosti jsou v `master-vp`.
2. **Zadání:** `docs/vp/zadani/<kód>.md` podle šablony, schválí Petr (komentářem v issue nebo v PR se zadáním).
3. **Větev:** `vp/<kód>-<popis>` z aktuálního `master-vp`.
4. **Implementace:** kód, migrace, testy; nová funkce za přepínačem, výchozí stav vypnuto.
5. **Pull request do `master-vp`:** šablona PR, rebase na aktuální `master-vp`, zelené testy.
6. **Revize:** jiný člověk nebo agent než autor; lokální ověření podle postupu v PR.
7. **Sloučení:** člověk, squash merge; větev se maže; issue se zavře.
8. **Vydání:** `master-vp` → `master`, migrace na hostingu přes `/build`, deploy NajdiSi (`php scripts/deploy.php` — viz [DEPLOY.md](DEPLOY.md)), zapnutí přepínače.

### Štítky a milníky na GitHubu

- `vp`: vše k projektu Veletrh práce.
- `vp:Z`, `vp:V1` … `vp:V16`: větev roadmapy (technický základ, registrace, losování …).
- Milníky `VP úpravy` (jedna vlna, pořadí podle závislostí) a `VP později` (odložené balíky).

### Předávání práce

Rozpracovaný balík lze předat jinému vývojáři nebo agentovi: aktualizovat sekci **Stav a další krok** v zadání,
pushnout větev, napsat komentář do issue a změnit řešitele. Přebírající začíná zadáním a diskusí v PR.
