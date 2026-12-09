<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */
?>
        <div class="ui grid">
            <div class="sixteen wide column">
                <p>
                    <i class="icons">
                        <i class="building icon"></i>
                        <i class="corner user icon"></i>
                    </i>
                    <?= $name ?? '' ?><?php if (!empty($presented_name)): /* I0b (#247) */ ?> <span class="ui small text">(prezentuje se jako <?= htmlspecialchars((string) $presented_name, ENT_QUOTES) ?>)</span><?php endif; ?></p>
            </div>    
        </div>