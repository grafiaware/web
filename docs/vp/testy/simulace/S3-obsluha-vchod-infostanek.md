# S3 – Obsluha vchodu a infostánku

- **Role:** obsluha stanoviště (T-A) a váš návštěvník z S1 (T-B)
- **Zařízení:** T-A – telefon obsluhy; T-B – telefon s vaší vstupenkou z S1; PC – na obrazovce PDF kartiček
  stanovišť (z S0) a PDF vašich papírových lístků (README); kartičku i ústřižek skenujete z obrazovky
- **Předpoklad:** S0 (stanoviště, vaše jméno obsluhy s PINem, losování s kolem na dnešek), S1 (návštěvník zapojený do losování).
  Los vydaný u vchodu hraje nejdřív v kole **za 30 minut** od skenu: S3 dělejte aspoň 30 minut před kolem 18:00
  (a před S6, pokud v něm chcete mít i svého návštěvníka).
- **Doba:** asi 1 hodina

Situace: Je ráno v den veletrhu. Dostal(a) jste kartičku stanoviště Vchod a máte u vchodu „pípat“ vstupenky.
Pak vás pošlou vystřídat kolegu na infostánek.

## Příprava na PC (nehodnotí se)

1. Otevřete PDF kartiček stanovišť a najděte kartičku **Vchod** (pro S3.1).
2. V druhém okně otevřete PDF svých papírových lístků (pro S3.7). Lístek si „vyplňte“ v duchu – web vyplněný díl nevidí.

## Kroky

| Krok | Cíl | Kontrola | A–E |
|---|---|---|---|
| S3.1 | Přihlásit se telefonem na stanoviště Vchod pomocí kartičky. | Stránka „Obsluha veletrhu“ s názvem stanoviště Vchod. | |
| S3.2 | Dát najevo, kdo na stanovišti skenuje. | Na stránce obsluhy je vaše jméno, upozornění „Nezadali jste své jméno“ zmizelo. | |
| S3.3 | Připravit se ke skenování. | Skener je otevřený a kamera ukazuje obraz. | |
| S3.4 | Příchozí ukazuje vstupenku v telefonu (T-B) – zaznamenat ho. | Zelený výsledek se jménem návštěvníka a „Los vydán – hraje v kolech …“ (bez „(zkušební sken)“). | |
| S3.5 | Přišel registrovaný návštěvník, který zapomněl telefon (e-mail `sim.navstevnik.010@example.test`). Zaznamenat ho bez vstupenky. | Návštěvník je nalezený a zaznamenaný, los je vydaný nebo prodloužený. | |
| S3.6 | Návštěvník z T-B si odešel na oběd a vrací se (počkejte aspoň 3 minuty od S3.4). Zaznamenat ho znovu. | Výsledek „Přítomnost potvrzena, los platí do …“ – los se prodloužil. | |
| S3.7 | Přichází návštěvník bez telefonu i registrace s vyplněným papírovým anketním lístkem (ústřižek z PDF na PC). Odevzdaný lístek přijmout a jeho ústřižek zaznamenat. | Výsledek „Lístek č. …“ a „Los vydán …“. | |
| S3.8 | Kolega na infostánku musí odejít a kartičku infostánku má u sebe. Přihlásit se na infostánek bez kartičky. | Stránka obsluhy se stanovištěm Infostánek a vaším jménem. | |
| S3.9 | Na infostánek přišel návštěvník (T-B) a ptá se, jestli má platný los a do kdy. Zjistit to. | Výsledek ukazuje stav losu („los platí do …“). | |

## Nápovědy

| Krok | Nápověda 1 – kde hledat | Nápověda 2 – postup |
|---|---|---|
| S3.1 | Kartička má QR kód – naskenujte ho fotoaparátem telefonu, ne přes web. | Fotoaparát T-A → QR kartičky Vchod na obrazovce PC → otevřít odkaz → **Přihlásit na stanoviště**. |
| S3.2 | Na stránce obsluhy je výběr jména. | Stránka Obsluha veletrhu → Moje jméno: vybrat ze seznamu → **Uložit jméno**. |
| S3.3 | Skener se spouští ze stránky obsluhy. | **Skener** → **Zapnout kameru** → povolit kameru. |
| S3.4 | Návštěvník má vstupenku v profilu (Moje vstupenka). | T-B: Můj účet → Moje vstupenka. T-A: namiřit kameru skeneru na QR. |
| S3.5 | Skener umí najít návštěvníka i bez QR. | Skener → **Vyhledat návštěvníka (bez telefonu)** → e-mail nebo jméno → **Hledat** → u návštěvníka **Zaznamenat**. |
| S3.6 | Stejný sken jako u příchodu. Do 2 minut po prvním skenu web hlásí „Už zaznamenáno před chvílí“. | Namiřit skener na vstupenku T-B znovu. |
| S3.7 | Ústřižek má vlastní QR; skener ho pozná sám. Lístek zůstává organizátorovi, ústřižek návštěvníkovi. | Namiřit skener na QR ústřižku (nebo do pole **Kód ručně** napsat číslo lístku → **Odeslat**). Ústřižek vrátit návštěvníkovi. |
| S3.8 | Kdo nemá kartičku, přihlásí se PINem. Nejdřív se odhlaste z vchodu. | Stránka obsluhy → **Odhlásit** → otevřít `<web>/auth/v1/staff` → **Přihlášení PINem**: jméno, PIN, stanoviště Infostánek → **Přihlásit**. |
| S3.9 | Na infostánku se skenuje stejně jako u vchodu, jen se nový los nevydává. | **Skener** → **Zapnout kameru** → naskenovat vstupenku T-B. |
