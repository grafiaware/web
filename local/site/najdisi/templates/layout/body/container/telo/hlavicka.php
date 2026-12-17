<?php
use Site\ConfigurationCache;
use Pes\View\Renderer\PhpTemplateRendererInterface;
use Red\Model\Entity\PaperAggregatePaperSectionInterface;
use Pes\Core\Text\Text;

/** @var PhpTemplateRendererInterface $this */
/** @var PaperAggregatePaperSectionInterface $paperAggregate */
?>

<?php if (isset($adminMenu)): /* #170 (ADR 004): administrace a profily – úzká hlavička bez banneru, nadpis oblasti, odkaz zpět na web */ ?>
            <div class="ui segment" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 1em;">
                <span class="ui large header" style="margin: 0;"><?= $adminTitle ?? 'Administrace' ?></span>
                <a class="ui button" href="index.php"><i class="arrow left icon"></i>Zpět na web</a>
            </div>
<?php else: ?>
            <a href="index.php" class="header-pc"><img class="logo-najdisi" src="layout-images/VPV_2025_webovy_banner2.jpg" width="100%" height="370"/></a>
            <a href="index.php" class="header-mobile"><img class="logo-najdisi-mobile" src="layout-images/VPV_2025_webovy_banner_mobile.jpg" width="auto" height="300"/></a>
<?php endif; ?>
            
            <div class="mobile-menu-bar" onclick="hamburger_open()"> <div class="nav-mobile active"><i class="bars big icon"></i><p>Menu</p></div></div>