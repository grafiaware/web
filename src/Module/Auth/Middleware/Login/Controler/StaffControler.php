<?php

namespace Auth\Middleware\Login\Controler;

use Access\Enum\RoleEnum;
use Access\Staff\StaffContext;
use Access\Staff\StaffStationKind;
use Auth\Model\Repository\LoginAggregateFullRepo;
use Auth\Service\Staff\StaffAccessService;
use Auth\Service\Staff\StaffException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * B1 (#234): přihlášení obsluhy veletrhu bez e-mailu (docs/vp/zadani/B1.md, Rozsah 1).
 *
 * GET  /auth/v1/staff                – přihlášená obsluha: stanoviště, volba jména, skener, odhlášení;
 *                                       jinak přihlášení jménem + PINem + stanovištěm
 * POST /auth/v1/staff                – přihlášení PINem
 * POST /auth/v1/staff/person         – zvolit / změnit jméno obsluhy (nepovinné)
 * GET  /auth/v1/staff/card/:token    – kartička: stránka s názvem stanoviště a tlačítkem (GET nic nespustí)
 * POST /auth/v1/staff/card/:token    – kartička: přihlášení na stanoviště
 */
class StaffControler extends LoginControlerAbstract {

    use StaffPagesTrait;

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private StaffAccessService $staff,
            private LoginAggregateFullRepo $loginAggregateFullRepo) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    private function role(): ?string {
        return $this->statusSecurityRepo->get()?->getLoginAggregate()?->getCredentials()?->getRoleFk();
    }

    public function home(ServerRequestInterface $request): ResponseInterface {
        $security = $this->statusSecurityRepo->get();
        $station = $this->role() === RoleEnum::STAFF ? StaffContext::station($security) : null;
        if ($station !== null) {
            return $this->staffPage($request, 'Obsluha – ' . $station['name'], 'home.php', [
                'station' => $station,
                'kindLabel' => StaffStationKind::label($station['kind']),
                'person' => StaffContext::person($security),
                'persons' => $this->staff->persons(true),
                'scannerEnabled' => $this->featureFlags()->isEnabled('vp.vstupenka'),
                'lotteryEnabled' => $this->featureFlags()->isEnabled('vp.losovani'),
            ]);
        }
        return $this->staffPage($request, 'Přihlášení obsluhy', 'pin.php', [
            'persons' => array_values(array_filter($this->staff->persons(true), fn($p) => $p['pin'])),
            'stations' => $this->staff->stations(true),
        ]);
    }

    public function pinLogin(ServerRequestInterface $request): ResponseInterface {
        try {
            [$person, $station] = $this->staff->verifyPin((int) $this->staffParam($request, 'person', '0'),
                $this->staffParam($request, 'pin'), $this->staffParam($request, 'station'));
        } catch (StaffException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/staff');
        }
        return $this->loginToStation($request, $station, $person['name'], 'pin');
    }

    public function cardPage(ServerRequestInterface $request, $token): ResponseInterface {
        $station = $this->staff->stationByCard((string) $token);
        if ($station === null) {
            return $this->staffPage($request, 'Kartička neplatí', 'card-invalid.php', [], 404);
        }
        return $this->staffPage($request, 'Přihlášení – ' . $station['name'], 'card.php', [
            'station' => $station,
            'kindLabel' => StaffStationKind::label($station['kind']),
            'token' => (string) $token,
        ]);
    }

    public function cardLogin(ServerRequestInterface $request, $token): ResponseInterface {
        $station = $this->staff->stationByCard((string) $token);
        if ($station === null) {   // POST formuláře (browser_form) – stránku nevrací, přesměruje s hláškou
            $this->addFlashMessage('Kartička neplatí – byla zneplatněna nebo nahrazena novou. Obraťte se na organizátora, nebo se přihlaste jménem a PINem.',
                    FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/staff');
        }
        return $this->loginToStation($request, $station, null, 'kartička');
    }

    public function setPerson(ServerRequestInterface $request): ResponseInterface {
        $security = $this->statusSecurityRepo->get();
        if ($this->role() !== RoleEnum::STAFF || StaffContext::station($security) === null) {
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/staff');
        }
        $id = (int) $this->staffParam($request, 'person', '0');
        $person = $id > 0 ? $this->staff->person($id) : null;
        StaffContext::setPerson($security, ($person && $person['active']) ? $person['name'] : null);
        $target = $this->staffParam($request, 'back');
        return $this->createResponseRedirectSeeOther($request, $target === 'scanner' ? 'events/v1/scanner' : 'auth/v1/staff');
    }

    private function loginToStation(ServerRequestInterface $request, array $station, ?string $person, string $method): ResponseInterface {
        $loginAggregateFull = $this->loginAggregateFullRepo->get($station['login']);
        if (!isset($loginAggregateFull) || $loginAggregateFull->getCredentials()?->getRoleFk() !== RoleEnum::STAFF) {
            $this->addFlashMessage('Účet stanoviště není v pořádku. Obraťte se na organizátora.', FlashSeverityEnum::ERROR);
            return $this->createResponseRedirectSeeOther($request, 'auth/v1/staff');
        }
        $security = $this->startUserContext($loginAggregateFull, $method);
        StaffContext::setStation($security, $station);
        StaffContext::setPerson($security, $person);
        $this->addFlashMessage("Přihlášeno na stanoviště {$station['name']}.", FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'auth/v1/staff');
    }
}
