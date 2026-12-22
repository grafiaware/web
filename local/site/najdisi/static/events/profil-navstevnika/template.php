<?php
use Pes\Core\Text\Text;
use Pes\Core\Text\Html;
use Pes\View\Renderer\PhpTemplateRendererInterface;
/** @var PhpTemplateRendererInterface $this */
use Access\Enum\RoleEnum;

use Component\ViewModel\StatusViewModelInterface;
use Component\ViewModel\StatusViewModel;

/** @var StatusViewModelInterface $statusViewModel */
$statusViewModel = $container->get(StatusViewModel::class);
$role = $statusViewModel->getUserRole();
$loginName = $statusViewModel->getUserLoginName();

$isVisitor = (isset($role) AND $role==RoleEnum::VISITOR);

//echo Html::tag('div', 
//        [
//            'class'=>'cascade',
//            'data-red-apiuri'=>"events/v1/data/document/xx",
//        ]
//    );


if ($isVisitor) {
    // B3 (#259): navštívené stánky a pozice firem
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.stanek')) {
        echo Html::tag('div', ['class' => 'ui segment'],
            Html::tag('a', ['class' => 'ui button', 'href' => 'events/v1/visitor/stands'], 'Navštívené stánky a jejich pozice'));
    }
    // C1 (#263): souhlas se zpracováním údajů – stav, udělení, odvolání
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.souhlasy')) {
        include __DIR__ . '/content/souhlas.php';
    }
    // D1 (#46): blok Losování (zapojení s anketou, QR kód, stav losu) – stejný jako ve vp/vp-profil-navstevnika
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.losovani')) {
        include __DIR__ . '/../../vp/vp-profil-navstevnika/content/losovani.php';
    }
    // Balíček pracovních údajů a životopis s dopisem: v oblasti Můj profil samostatná stránka
    // (static/events/pracovni-udaje-navstevnika); v menu Red zůstávají tady
    if (!isset($adminArea)) {
echo Html::tag('div',
        [
            'class'=>'cascade',
            'data-red-apiuri'=>"events/v1/data/visitorprofile/$loginName"
        ]
    );
    // #180 (příprava): životopis a motivační dopis – jednoduchý formulář do rozhodnutí o UI (#170, Z15)
    if (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.profil-dokumenty')) {
        include __DIR__ . '/content/dokumenty.php';
    }
    }
} else {
    echo Html::tag('div', ["class"=>"ui blue segment"],
                    Html::p("Stránka je určena pouze přihlášenému návštěvníkovi.")
                            .
                '<i class="exclamation icon"></i>Přihlaste se jako návštěvník. <i class="user icon"></i> Přihlášení návštěvníci mohou posílat žádosti přímo zaměstnavateli. Pokud ještě nejste zaregistrování, nejprve se registrujte. <i class="address card icon"></i>'
            );

    
}