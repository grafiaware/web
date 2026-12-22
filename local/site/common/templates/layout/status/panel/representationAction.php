<?php
/**
 * A11 (#107): zastupovaná firma a editace údajů firmy (events representativeAction) v panelu „Můj účet“ – výběr firmy
 * a přepínač přímo, bez tlačítka a modálu. Include z representationAction.php při zapnutém vp.panel-uzivatele.
 */
use Pes\Core\Text\Html;
use Events\Middleware\Events\Controler\RepresentationControler;

/** @var string|null $companyName */
/** @var bool $isAdministrator */
/** @var array $idCompanyArray */
/** @var mixed $selectedCompanyId */
/** @var mixed $placeholderValue */
/** @var bool $editData */
$hasRepreCompany = (bool) ($companyName ?? false);
$mustSelectCompany = !$isAdministrator && (count($idCompanyArray) > 1);
?>
<div class="ui basic segment">
    <div class="ui tiny header">Firma</div>
    <form class="ui form" method="POST" action="events/v1/representation">
        <?php if ($mustSelectCompany): ?>
            <?= Html::select(
                    RepresentationControler::FORM_REPRESENTATION_COMPANY_ID,
                    "Zastupovaná firma",
                    [RepresentationControler::FORM_REPRESENTATION_COMPANY_ID => $selectedCompanyId],
                    $idCompanyArray,
                    ['required' => true, 'onchange' => 'this.form.submit()'],
                    $placeholderValue) ?>
        <?php elseif ($hasRepreCompany): ?>
            <div class="field"><i class="briefcase icon"></i><?= htmlspecialchars((string) $companyName) ?></div>
        <?php endif; ?>
        <?php if (!$mustSelectCompany || $hasRepreCompany): ?>
            <div class="ui toggle checkbox">
                <input id="ucet-editace-udaju" type="checkbox" name="<?= RepresentationControler::FORM_REPRESENTATION_EDIT_DATA ?>" <?= $editData ? "checked" : "" ?> onchange="this.form.submit()">
                <label for="ucet-editace-udaju">Editace údajů firmy</label>
            </div>
        <?php endif; ?>
    </form>
</div>
