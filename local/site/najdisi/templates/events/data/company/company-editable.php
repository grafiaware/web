<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */

?>
                     
                <div class="field">
                    <label>Název firmy</label>
                    <input type="text" name="name" placeholder="" maxlength="250" value="<?= $name ?? '' ?>" required>
                    <span></span>
                </div>  
                <?php if (!empty($presentedNameEditable)): /* I0b (#247) */ ?>
                <div class="field">
                    <label>Název pro prezentaci</label>
                    <input type="text" name="presented_name" placeholder="vyplňte jen, když se firma prezentuje jinak než jménem podle rejstříku" maxlength="250" value="<?= htmlspecialchars((string) ($presented_name ?? ''), ENT_QUOTES) ?>">
                    <span></span>
                </div>
                <?php endif; ?>
                <div class="field">
                    <input type="hidden" name="version_fk" placeholder="" maxlength="250" value="<?= $version_fk ?? '' ?>" readonly>
                    <span></span>
                </div>