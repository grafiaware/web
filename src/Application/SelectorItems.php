<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

namespace Application;

use Pes\Application\AppInterface;
use Pes\Application\Middleware\SelectorInterface;

use Auth\Middleware\Login\Login;
use Firewall\Middleware\Firewall;
use Firewall\Middleware\Rule\IsLogged;
use Firewall\Middleware\Rule\HasRole;

use Ping\Middleware\Ping;
use Web\Middleware\Page\Web;

use Red\Middleware\Redactor\Redactor;
use Transformator\Middleware\Transformator\Transformator;
use Events\Middleware\Events\ValidateUser;
use Events\Middleware\Events\Events;

use Build\Middleware\Build\Build;
use Firewall\Middleware\OperatorAccess\OperatorAccess;
use Firewall\Middleware\OperatorAccess\OperatorArea;
use Auth\Middleware\AuthMail\AuthMail;
use Firewall\Middleware\AuthMailAccess\AuthMailAccess;
use Sendmail\Middleware\Sendmail\Sendmail;
use Build\Middleware\MigrationDrift\MigrationDriftMiddleware;
use ResponseTime\Middleware\ResponseTime;
use Consent\Middleware\ConsentLogger\ConsentLogger;

use Status\Middleware\FlashStatus;
use Status\Middleware\PresentationStatus;
use Status\Middleware\SecurityStatus;
use Auth\Middleware\RememberLogin\RememberLogin;
use Status\Middleware\UnlockStatus;
use Application\TestRecord\TestRecordMiddleware;

use Access\Enum\RoleEnum;

/**
 * Middleware stacky selektoru — jen prefixy zapnuté v {@see DeployComposition}.
 *
 * @author pes2704
 */
class SelectorItems {

    /**
     * @var AppInterface
     */
    private $app;

    /**
     * @var array<string, callable>
     */
    private $items;

    /**
     * @var DeployComposition
     */
    private $composition;

    /**
     * @param AppInterface|null $app
     * @param DeployComposition|null $composition null = sestava aktivní site
     */
    public function __construct(?AppInterface $app = null, ?DeployComposition $composition = null) {
        $this->app = $app;
        $this->composition = $composition ?? DeployComposition::forActiveSite();
        $allowed = array_flip($this->composition->selectorPrefixes());
        $this->items = array_intersect_key($this->defineAllStacks(), $allowed);
    }

    public function getComposition(): DeployComposition {
        return $this->composition;
    }

    /**
     * Všechny známé stacky (katalog). Deploy vybere podmnožinu.
     *
     * @return array<string, callable>
     */
    private function defineAllStacks(): array {
        $default = function () {
            return [
                new TestRecordMiddleware(),  // T3: záznam průchodu testu (jen vp.zaznam-testu + cookie průchodu)
                new ResponseTime(),
                new MigrationDriftMiddleware(),
                new SecurityStatus(),
                new RememberLogin(),        // A10: obnova přihlášení „Zůstat přihlášen“ (jen s vp.zustat-prihlasen)
                new Login(),
                new FlashStatus(),
                new PresentationStatus(),
                new UnlockStatus(),
                new Transformator(),
                new Web(),
            ];
        };

        return [
            '/web' => $default,
            '/ping' =>
            function () {
                return [
                    new ResponseTime(),
                    new Ping(),
                ];
            },
            '/red' =>
            function () {
                return [
                    new TestRecordMiddleware(),
                    new ResponseTime(),
                    new SecurityStatus(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new UnlockStatus(),
                    new Transformator(),
                    new Redactor(),
                ];
            },
            '/authmail' =>     // testovací e-mail auth a schránky; musí být před '/auth' (Selector: první shoda prefixu)
            function () {
                return [
                    new TestRecordMiddleware(),
                    new SecurityStatus(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new AuthMailAccess(),
                    new UnlockStatus(),
                    new AuthMail(),
                ];
            },
            '/sendmail' =>     // kampaně; přístup OperatorAccess (build_operator / global_build_operator), bez supervisora
            function () {
                return [
                    new SecurityStatus(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new OperatorAccess(OperatorArea::sendMail()),
                    new UnlockStatus(),
                    new Sendmail(),
                ];
            },
            '/auth' =>
            function () {
                return [
                    new TestRecordMiddleware(),
                    new ResponseTime(),
                    new SecurityStatus(),
                    new RememberLogin(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new UnlockStatus(),
                    new Login(),
                ];
            },
            '/events' =>
            function () {
                return [
                    new TestRecordMiddleware(),
                    new ResponseTime(),
                    new SecurityStatus(),
                    new RememberLogin(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new UnlockStatus(),
                    new ValidateUser(),     // #284: za UnlockStatus – následný požadavek stránky nedrží zámek session (ověření u auth dělá jen hlavní požadavek)
                    new Events(),
                ];
            },
            '/build' =>
            function () {
                return [
                    new SecurityStatus(),
                    new FlashStatus(),
                    new PresentationStatus(),
                    new OperatorAccess(OperatorArea::build()),     // ADR 003: role build_operator, nebo účet global_build_operator z konfigurace
                    new UnlockStatus(),
                    new Build(),
                ];
            },
            '/consent' =>
            function () {
                return [
                    new PresentationStatus(),      // consent je první request - musí vzniknout status
                    new ConsentLogger(),
                ];
            },
            '/' => $default,
            '/rs' =>
            function () {
                return [
                    new SecurityStatus(),
                    new Firewall(new IsLogged($this->app)),
                    new UnlockStatus(),
                    new \Middleware\Rs\Transformator(),
                    new \Middleware\Rs\Rs(),
                ];
            },
            '/edun' =>
            function () {
                return [
                    new SecurityStatus(),
                    new Firewall(new IsLogged($this->app)),
                    new UnlockStatus(),
                    new \Middleware\Edun\Transformator(),
                    new \Middleware\Edun\Edun(),
                ];
            },
            '/staffer' =>
            function () {
                return [
                    new SecurityStatus(),
                    new Firewall(new IsLogged($this->app)),
                    new UnlockStatus(),
                    new \Middleware\Staffer\Transformator(),
                    new \Middleware\Staffer\Staffer(),
                ];
            },
        ];
    }

    /**
     * @return SelectorInterface
     */
    public function addItems(SelectorInterface $selector) {
        $selector->addItemsArray($this->items);
        return $selector;
    }

    /**
     * @return list<string>
     */
    public function getSelectorPrefixes(): array {
        return array_keys($this->items);
    }

    /**
     * Id API katalogů pro whitelist ResourceRegistry.
     *
     * @return list<string>
     */
    public function getEnabledApiModuleIds(): array {
        return $this->composition->apiModuleIds();
    }
}
