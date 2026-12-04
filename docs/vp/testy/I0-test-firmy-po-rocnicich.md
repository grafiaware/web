# I0 – ruční test: firmy po ročnících (převzetí údajů a pozic)

Zadání: [`docs/vp/zadani/I0.md`](../zadani/I0.md), issue #181, #182. Prostředí: Docker (NajdiSi).

## Příprava

- P1. Build panel → migrace events (`20261204000001_i0_company_year`). V `company_version` je `2027` a sloupec `archive`.
- P2. `app/Site/NajdiSi/ConfigurationFeatures.php`: `'vp.firmy-rocniky' => true` (lokálně, necommitovat).
- P3. `app/Site/NajdiSi/ConfigurationEvents.php`: `companyYear()['current'] => '2027'` (lokálně, necommitovat).
- P4. Účty: administrátor eventů (`events_administrator`), zástupce firmy A (role `representative`), která vystavovala v roce 2026
  (a případně i 2025) a má pozice.

## 1. IČ firem (administrátor)

1.1 Administrace firem → oddíl „IČ firem“: firmě A vyplnit IČ, nechat „všem ročníkům“, Uložit → hláška „IČ uloženo (firem: N)“,
    IČ mají všechny ročníky firmy A.
1.2 IČ s lomítkem (`12/34`) → hláška o povolených znacích, nic se neuloží.
1.3 Stejné IČ jiné firmě téhož ročníku → hláška „Firma s tímto IČ už ve stejném ročníku je“.

## 2. Převzetí údajů o firmě (zástupce)

2.1 Zástupce A → profil firmy: oddíl „Ročník 2027“ nabízí „Převzít údaje do ročníku 2027“ u firmy A (ročník 2026).
2.2 Převzít → hláška „Údaje o firmě jsou převzaté do ročníku 2027…“. Výběr zastupované firmy nabízí jen firmu A (2027).
2.3 Profil firmy 2027: info, kontakty, adresa, sítě jako v roce 2026; pozice žádné; firma „nezveřejněná“.
2.4 Firma A (2026) v administraci a na stránce ročníku 2026 beze změny (pozice, kontakty).
2.5 Znovu převzetí (např. druhým oknem s formulářem) → hláška „Firma už v ročníku 2027 je“.
2.6 Firma bez IČ → v nabídce „firma nemá vyplněné IČ…“, tlačítko chybí.

## 3. Převzetí pozic

3.1 Oddíl „Převzít pozice z minulých ročníků“: pozice po ročnících (2026, 2025 …).
3.2 Vybrat dvě pozice z různých ročníků → „Převzato pozic: 2“. Pozice v profilu nezveřejněné, se štítky.
3.3 Převzaté pozice jsou v seznamu „(už převzato)“ a nejdou zaškrtnout.
3.4 Upravit pozici a zaškrtnout „zveřejněno“ → pozice zveřejněná.

## 4. Zveřejnění a nabídka pozic

4.1 Před zveřejněním: stránka „nabídka pracovních pozic“ firmu A (2027) nenabízí.
4.2 „Zveřejnit firmu“ → hláška „Firma je zveřejněná“; nabídka pozic ukazuje firmu A se zveřejněnými pozicemi.
4.3 „Skrýt firmu“ → firma z nabídky zmizí.

## 5. Stránky ročníků (presenter)

5.1 Položka menu firmy A se šablonou `presenter/2026` (current 2027, 2026 není archivní): údaje, kontakty, adresa, pozice.
5.2 `company_version.archive = 1` pro 2026 (SQL v Dockeru) → stejná stránka ukáže jen údaje o firmě a adresu a názvy pozic.
5.3 Šablona `presenter/2025`: archiv (bez kontaktů, jen názvy pozic).
5.4 Šablona `presenter/2027`: nezveřejněná firma → „Firma zatím není zveřejněná“; po zveřejnění vše.

## 6. Bez přepínače

6.1 `vp.firmy-rocniky` = false, `current` = 2026: profil firmy bez oddílu „Ročník“, výběr zastupované firmy jako dřív,
    routy `…/takeover` → 404; nabídka pozic 2026 jako dřív.
