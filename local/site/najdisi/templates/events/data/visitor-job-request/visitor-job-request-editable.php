<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;


/** @var PhpTemplateRendererInterface $this */

?>
            <div class="field">
                <p class="text velky primarni-barva zadne-okraje">Zájem o pracovní pozici</p>
            </div>
                <!--<form class="ui huge form" action="events/v1/visitor" method="POST">-->
            <div class="four fields">
                <div class="three wide field">
                    <label>Titul před</label>
                    <input   type="text" name="prefix" placeholder="" maxlength="45" value="<?= $prefix ?? ''; ?>">
                </div>
                <div class="five wide field">
                    <label>Jméno</label>
                    <input  type="text" name="name" placeholder="Jméno" maxlength="90" value="<?= $name ?? ''; ?>">
                </div>
                <div class="five wide field">
                    <label>Příjmení</label>
                    <input  type="text" name="surname" placeholder="Příjmení" maxlength="90" value="<?= $surname ?? ''; ?>">
                </div>
                <div class="three wide field">
                    <label>Titul za</label>
                    <input  type="text" name="postfix" placeholder="" maxlength="45" value="<?= $postfix ?? ''; ?>">
                </div>
            </div>
            <div class="two fields">
                <div class="field">
                    <label>E-mail (zde nelze zadat/opravit)</label>
                    <input type="email" name="email" placeholder="email" readonly value="<?= $email ?? '';  ?>">
                </div>
                <div class="field">
                    <label>Telefon</label>
                    <input  type="tel" name="phone" placeholder="+420 777 888 555" pattern="[+]?[0-9 ]{9,17}" maxlength="45" value="<?= $phone ?? ''; ?>">
                </div>
            </div>
            <div class="two fields">
                <div class="field">
                    <label>Vzdělání, kurzy</label>
                    <textarea name="cv-education-text" class="edit-userinput"><?= $cvEducationText ?? ''; ?></textarea>
                </div>
                <div class="field">
                    <label>Pracovní zkušenosti, dovednosti</label>
                    <textarea name="cv-skills-text" class="edit-userinput"><?= $cvSkillsText ?? ''; ?></textarea>
                </div>
            </div>
<?php if (isset($profileDocuments)): // H2d (#333): výběr dokumentů z profilu, které se přiloží k zájmu ?>
            <input type="hidden" name="documents-form" value="1">
            <div class="grouped fields">
                <label>Přiložit dokumenty z profilu (nejvýše <?= (int) $profileDocumentsMax ?>)</label>
                <?php if (!$profileDocuments): ?>
                <p>V profilu nemáte žádné dokumenty (Můj profil → Pracovní údaje a dokumenty).</p>
                <?php endif; ?>
                <?php foreach ($profileDocuments as $doc): ?>
                <div class="field">
                    <div class="ui checkbox">
                        <input type="checkbox" name="documents[]" value="<?= (int) $doc['id'] ?>"<?= in_array((int) $doc['id'], $profileDocumentsSelected, true) ? ' checked' : '' ?>>
                        <label><?= \Pes\Core\Text\Text::esc((string) $doc['type_title']) ?><?= $doc['label'] ? ' – ' . \Pes\Core\Text\Text::esc((string) $doc['label']) : '' ?>: <?= \Pes\Core\Text\Text::esc((string) $doc['filename']) ?></label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
<?php endif; ?>
