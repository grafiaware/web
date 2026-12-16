<?php
namespace Auth\Middleware\Login\Controler;

use FrontControler\AdminPageControlerAbstract;

/** #170 (ADR 004): administrace – šablonové stránky modulu auth (účty, role); rozcestník je v events. */
class AdminPageControler extends AdminPageControlerAbstract {

    protected function module(): string {
        return 'auth';
    }
}
