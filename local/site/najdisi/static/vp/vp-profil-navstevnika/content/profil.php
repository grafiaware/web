<?php
use Pes\View\Renderer\PhpTemplateRendererInterface;

use Site\ConfigurationCache;
use Access\Enum\RoleEnum;

use Pes\Core\Text\Text;
use Pes\Core\Text\Html;

/** @var PhpTemplateRendererInterface $this */
/** @var PaperAggregateInterface $paperAggregate */

?>
    <div class="profil">
        <div class="ui stackable centered grid">
            <div class="column">
                <div class="ui styled fluid accordion">
                    <?php if( $role!== RoleEnum::REPRESENTATIVE && !isset($adminArea))   // v oblasti Můj profil: stránka Pracovní údaje a dokumenty
                        {include ConfigurationCache::eventTemplates()['templates'].'visitor-data/osobni-udaje-profil.php';} ?>
                    
                    <?= '';//$this->insert(__DIR__.'/profil/igelitka.php', $igelitka); ?>
                    <?php include 'profil/harmonogram.php' ?>
                </div>
                <br/>
            </div>
        </div>

    </div>