<?php

namespace Site\NajdiSi;

/**
 * Souhlasy – logy cookie lišty (Common) a texty souhlasů C1 (#263, docs/vp/zadani/C1.md).
 *
 * @author pes2704
 */
class ConfigurationConsent extends \Site\Common\ConfigurationConsent {

    /**
     * C1: texty souhlasů podle účelu. Texty jsou PROVIZORNÍ (`provisional` true) až do finální verze před veletrhem.
     *
     * - `version` – změna verze u `visitor_data` = nové podmínky: návštěvníci se souhlasem starší verze musí souhlasit znovu
     *   (e-mail a výzva při přihlášení). Oprava textu bez změny verze = bez nového souhlasu.
     * - `text`, `info` – HTML (odkazy na zásady); `checkbox`, `button` – prostý text.
     * - `revokeDays` – lhůta mezi odvoláním souhlasu a smazáním údajů; `existingDataDeadline` – termín pro nový souhlas
     *   u údajů uložených před zavedením C1 (rozhodnutí Petra 11. 12. 2026).
     *
     * @return array<string, mixed>
     */
    public static function consentTexts(): array {
        // zásady ochrany osobních údajů jsou zatím jen v okně v patičce webu (A4 #73 – pak odkaz `policyUrl`)
        return [
            'policyUrl' => null,
            'revokeDays' => 7,
            'existingDataDeadline' => '2027-02-28 23:59:59',
            'newTermsLinkDays' => 7,
            'dataMailMaxBytes' => 15 * 1024 * 1024,
            'purposes' => [
                // krok 1 – po registraci a při přihlášení
                'visitor_data' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'title' => 'Souhlas se zpracováním osobních údajů',
                    'text' => '<p>Souhlasím, aby organizátor Veletrhu práce a vzdělávání uložil na tomto webu '
                        . 'osobní a pracovní údaje a dokumenty (životopis, motivační dopis), které do svého profilu zadám, '
                        . 'a poskytl je zaměstnavatelům, <b>pokud o to sám aktivně projevím zájem</b> – tlačítkem '
                        . '„Odeslat údaje zaměstnavateli“ u nabízené pozice, nebo tím, že nechám zástupce zaměstnavatele '
                        . 'na stánku naskenovat svůj QR kód. Údaje mohou vidět také poradci v poradenské zóně veletrhu.</p>'
                        . '<p>Souhlas mohu kdykoli odvolat ve svém profilu. Podrobnosti najdete v zásadách ochrany osobních '
                        . 'údajů (tlačítko „Ochrana osobních údajů“ v patičce webu).</p>',
                    'checkbox' => 'Souhlasím se zpracováním svých osobních údajů podle textu výše.',
                    'button' => 'Souhlasím',
                ],
                // krok 2a – zájem o pozici
                'send_to_employer' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'info' => 'Tlačítkem odešlete údaje ze svého profilu a přiložené dokumenty zaměstnavateli, který pozici nabízí. '
                        . 'Zaměstnavatel je dostane e-mailem a uvidí je na webu.',
                ],
                // krok 2b – sken QR na stánku (B3)
                'stand_scan' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'info' => 'Když necháte zástupce firmy na stánku naskenovat tento kód, firma dostane údaje z vašeho profilu '
                        . 'a životopis (jen pokud jste dali souhlas se zpracováním údajů).',
                ],
                // odvolání
                'revoke' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'title' => 'Odvolání souhlasu',
                    'text' => '<p>Po odvolání souhlasu budou vaše údaje <b>{days} dní uchovány</b> a potom <b>nevratně smazány</b> '
                        . 'všechny uložené osobní údaje, pracovní údaje a dokumenty – kromě údajů potřebných pro přihlášení '
                        . '(e-mailová adresa). Během lhůty můžete souhlas udělit znovu a údaje zůstanou. Den před smazáním '
                        . 'vám údaje a dokumenty pošleme e-mailem.</p>'
                        . '<p>Zaměstnavatelům, kterým jste údaje už odeslali, zůstanou údaje v e-mailech, které dostali.</p>',
                    'checkbox' => 'Rozumím, že po uplynutí lhůty budou mé údaje nevratně smazány.',
                    'button' => 'Odvolat souhlas',
                ],
                // e-mail s novými podmínkami
                'update_mail' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'subject' => 'Veletrh práce a vzdělávání – podmínky zpracování osobních údajů',
                    'intro' => '<p>Dobrý den,</p><p>na webu Veletrhu práce a vzdělávání máte uložené údaje. Abychom je mohli '
                        . 'dál uchovávat a poskytovat zaměstnavatelům, potřebujeme váš souhlas s těmito podmínkami:</p>',
                    'outro' => '<p>Bez souhlasu budou vaše údaje {deadline} smazány (kromě e-mailu pro přihlášení).</p>',
                    'button' => 'Přejít na web a souhlasit',
                ],
                // e-maily při smazání
                'deletion_mail' => [
                    'version' => '2027-01-v1',
                    'provisional' => true,
                    'scheduledSubject' => 'Veletrh práce a vzdělávání – odvolání souhlasu',
                    'scheduledText' => '<p>Dobrý den,</p><p>odvolali jste souhlas se zpracováním osobních údajů. Vaše údaje budou '
                        . '{due} nevratně smazány. Pokud si to rozmyslíte, přihlaste se a souhlas udělte znovu.</p>',
                    'dataSubject' => 'Veletrh práce a vzdělávání – vaše údaje před smazáním',
                    'dataText' => '<p>Dobrý den,</p><p>{due} budou vaše údaje na webu Veletrhu práce a vzdělávání smazány. '
                        . 'Posíláme vám je pro vaši potřebu – údaje z profilu jsou níže, dokumenty v příloze.</p>',
                ],
            ],
        ];
    }
}
