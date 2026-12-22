<?php
/**
 * A11 (#107): editace obsahu webu (red presentationAction) v panelu „Můj účet“ – přepínač přímo, bez tlačítka a modálu.
 * Include z editorAction.php při zapnutém vp.panel-uzivatele.
 */
use Red\Middleware\Redactor\Controler\PresentationActionControler;

/** @var bool $editContent */
?>
<div class="ui basic segment">
    <div class="ui tiny header">Editace</div>
    <form class="ui form" method="POST" action="red/v1/presentation/editoraction">
        <input type="hidden" name="hidden" value="hidden" />
        <div class="ui toggle checkbox">
            <input id="ucet-editace-obsahu" type="checkbox" name="<?= PresentationActionControler::FORM_PRESENTATION_EDIT_MODE ?>" <?= $editContent ? "checked" : "" ?> onchange="this.form.submit()">
            <label for="ucet-editace-obsahu">Editace obsahu webu</label>
        </div>
    </form>
</div>
