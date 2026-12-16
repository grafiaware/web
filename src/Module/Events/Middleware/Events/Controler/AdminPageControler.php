<?php
namespace Events\Middleware\Events\Controler;

use FrontControler\AdminPageControlerAbstract;

/** #170 (ADR 004): administrace – rozcestník a šablonové stránky modulu events (katalog v konfiguraci site). */
class AdminPageControler extends AdminPageControlerAbstract {

    protected function module(): string {
        return 'events';
    }
}
