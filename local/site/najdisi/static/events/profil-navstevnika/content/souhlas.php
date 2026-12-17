<?php
/**
 * C1 (#263): stav souhlasu se zpracováním údajů v profilu návštěvníka – udělit / odvolat, odpočet před smazáním.
 * Stav ze session (ConsentState – nastavuje auth po přihlášení). Jen čtení přes getClone(): profil se načítá kaskádou
 * a session je po UnlockStatus zavřená (get() by vyhodil SessionFinishedException).
 */
use Access\Consent\ConsentState;
use Status\Model\Repository\StatusSecurityRepo;

$consentState = ConsentState::get($container->get(StatusSecurityRepo::class)->getClone());
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<div class="ui segment">
    <h3 class="ui header">Souhlas se zpracováním osobních údajů</h3>
    <?php if ($consentState !== null && $consentState['deletionDue'] !== null): ?>
        <div class="ui warning message">
            Souhlas je odvolán. Vaše údaje budou smazány <b><?= $h((new DateTimeImmutable($consentState['deletionDue']))->format('j. n. Y H:i')) ?></b>.
            Pokud souhlas udělíte znovu, údaje zůstanou.
        </div>
        <a class="ui primary button" href="auth/v1/consent">Udělit souhlas znovu</a>
    <?php elseif ($consentState !== null && $consentState['granted']): ?>
        <p>Souhlas je udělen. Údaje z profilu dostane zaměstnavatel jen tehdy, když mu je sami odešlete (zájem o pozici,
           sken vašeho QR kódu na stánku).</p>
        <a class="ui button" href="auth/v1/consent">Zobrazit podmínky</a>
        <a class="ui basic red button" href="auth/v1/consent/revoke">Odvolat souhlas</a>
    <?php else: ?>
        <div class="ui info message">Údaje, životopis a dopis můžete do profilu ukládat až po udělení souhlasu.
            Návštěvy stánků, poraden a přihlášky na akce se zaznamenávají i bez něj.</div>
        <a class="ui primary button" href="auth/v1/consent">Udělit souhlas</a>
    <?php endif; ?>
</div>
