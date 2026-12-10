# Archiv vyplněných protokolů ručních testů

Vyplněné scénáře z testovacích větví, uložené tak, jak je odevzdal tester (jen s hlavičkou: tester, datum, testovaný kód).
Scénáře o úroveň výš (`docs/vp/testy/*.md`) zůstávají prázdné předpisy pro další kolo testů.
Archivované soubory se už neupravují. Postup hlášení: [README scénářů](../README.md#jak-hlásit-výsledky). Nálezy se řeší v issues; opakovaný test se zapisuje do nového protokolu.

Název souboru: `YYYY-MM-DD-<balíky>-test-<co>.md`, datum = den dokončení testu.

| Protokol | Balíky | Tester | Testovaný kód | Nálezy (issues) |
|---|---|---|---|---|
| [2026-11-13-A6-test-zakladani-uctu.md](2026-11-13-A6-test-zakladani-uctu.md) | A6 (před sloučením A9) | vlse2610 | `b430f8bc` | #154 |
| [2026-11-19-D1-D1c-test-losovani.md](2026-11-19-D1-D1c-test-losovani.md) | D1, D1c | vlse2610 | `818a6b68` | #152, #153, #155, #156, #157, #158 (scénář #159) |
| [2026-11-20-G0-test-program.md](2026-11-20-G0-test-program.md) | G0 | vlse2610 | `a4b44f7f` | #151 (scénář #159) |
| [2026-11-26-G0-test-program.md](2026-11-26-G0-test-program.md) | G0 (2. průchod) | vlse2610 | `07064863` | #187, #188, #189, #190, #191 (scénář #192) |
| [2026-11-27-G0-test-program.md](2026-11-27-G0-test-program.md) | G0 (3. průchod) | vlse2610 | `7534cfa6` | #195; trvá #188, #189, #190 (scénář #192) |
| [2026-12-07-N1-test-nasazeni.md](2026-12-07-N1-test-nasazeni.md) | N1 (1. průchod, jen Docker; výsledky s opatrností) | vlse2610 | `master-vp` do `5d947190` | #240 (panic.log), #241; scénář upraven pro opakování |
| [2026-12-07-P1-test-zajem-o-pozici.md](2026-12-07-P1-test-zajem-o-pozici.md) | P1 (1. průchod, části 1–2, jen Docker; výsledky s opatrností) | vlse2610 | `master-vp` do `5d947190` | #239; scénář upraven pro opakování |
| [2026-12-09-P1-test-zajem-o-pozici.md](2026-12-09-P1-test-zajem-o-pozici.md) | P1 (2. průchod, části 1–5, jen Docker; nedokončeno) | vlse2610 | `master-vp` `47850b37` | #257; synchronizace auth → events (Z1b, PR #250), stránka Přehled všech pozic; scénář přepsán jen pro server |
