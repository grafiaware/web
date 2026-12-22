<?php
use Pes\Core\Text\Html;
?>

<div class="prihlaseni">
            <?=
                Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"auth/v1/component/login",]) 
                . 
                Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"auth/v1/component/logout",]) 
                . 
                Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"auth/v1/component/register",]) 
                . 
                // A11 (#107): se zapnutým vp.panel-uzivatele jsou editační akce v panelu „Můj účet“ (status/panel/logout.php)
                (\Application\Feature\FeatureFlags::fromConfiguration()->isEnabled('vp.panel-uzivatele') ? '' :
                Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"red/v1/component/presentationAction",]) 
                .
                Html::tag('div', ['class'=>'cascade', 'data-red-apiuri'=>"events/v1/component/representativeAction",]))
        ;
            ?>
        </div>