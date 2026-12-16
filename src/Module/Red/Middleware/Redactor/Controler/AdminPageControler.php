<?php
namespace Red\Middleware\Redactor\Controler;

use FrontControler\AdminPageControlerAbstract;

/** #170 (ADR 004): administrace – obsah šablonových stránek modulu red (sekce Administrace obsahu). */
class AdminPageControler extends AdminPageControlerAbstract {

    protected function module(): string {
        return 'red';
    }
}
