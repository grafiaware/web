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
                    <?php if ($role !== RoleEnum::REPRESENTATIVE && !isset($adminArea)): // v oblasti Můj profil je to stránka Pracovní údaje a dokumenty ?>
                    <?php // H2c: místo starého formuláře z VP online (osobni-udaje-profil.php) komponenta balíčku a dokumenty jako v Můj profil ?>
                    <div class="active title">
                        <i class="dropdown icon"></i>
                        Balíček pracovních údajů a dokumenty
                    </div>
                    <div class="active content">
                        <?= Html::tag('div', ['class' => 'cascade', 'data-red-apiuri' => "events/v1/data/visitorprofile/$loginName"]) ?>
                        <?php if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.profil-dokumenty')) {
                            include __DIR__ . '/../../../events/profil-navstevnika/content/dokumenty.php';
                        } ?>
                    </div>
                    <?php endif; ?>
                    
                    <?= '';//$this->insert(__DIR__.'/profil/igelitka.php', $igelitka); ?>
                    <?php include 'profil/harmonogram.php' ?>
                </div>
                <br/>
            </div>
        </div>

    </div>