<?php

namespace Auth\Middleware\Login\Controler;

use Access\Enum\RoleEnum;
use Access\Staff\StaffStationKind;
use Auth\Service\Qr\QrImageGenerator;
use Auth\Service\Staff\StaffAccessService;
use Auth\Service\Staff\StaffException;
use Psr\Http\Message\ResponseInterface;
use Auth\Service\Remember\RememberLoginService;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * B1 (#234): administrace obsluhy veletrhu – stanoviště, jména obsluhy a PINy, kartičky (tisk vizitek), zneplatnění
 * po stanovištích (docs/vp/zadani/B1.md, Rozsah 1). Přístup: global_role_grantor, auth_role_grantor, events_administrator.
 *
 * Kartička se zobrazí jen jednou – v odpovědi na POST, který ji vygeneroval (v DB je jen hash tokenu).
 */
class StaffAdminControler extends LoginControlerAbstract {

    use StaffPagesTrait;

    public const ADMIN_ROLES = [RoleEnum::GLOBAL_ROLE_GRANTOR, RoleEnum::AUTH_ROLE_GRANTOR, RoleEnum::EVENTS_ADMINISTRATOR];

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            private StaffAccessService $staff,
            private QrImageGenerator $qr) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo);
    }

    private function isAdmin(): bool {
        $role = $this->statusSecurityRepo->get()?->getLoginAggregate()?->getCredentials()?->getRoleFk();
        return in_array($role, self::ADMIN_ROLES, true);
    }

    private function denied(ServerRequestInterface $request): ResponseInterface {
        return $this->staffPage($request, 'Přístup odepřen', 'denied.php', [], 403);
    }

    private function back(ServerRequestInterface $request, string $anchor = ''): ResponseInterface {
        return $this->createResponseRedirectSeeOther($request, 'auth/v1/admin/staff' . $anchor);
    }

    /** @param callable(): string $action vrací text úspěchu */
    private function run(ServerRequestInterface $request, callable $action, string $anchor): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->denied($request);
        }
        try {
            $this->addFlashMessage($action(), FlashSeverityEnum::SUCCESS);
        } catch (StaffException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
        }
        return $this->back($request, $anchor);
    }

    public function page(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->denied($request);
        }
        return $this->staffPage($request, 'Obsluha veletrhu – administrace', 'admin.php', [
            'adminNav' => true,
            'stations' => $this->staff->stations(),
            'persons' => $this->staff->persons(),
            'kinds' => StaffStationKind::LABELS,
            'wide' => true,
            'rememberEnabled' => \Application\Feature\FeatureFlags::fromConfiguration()->isEnabled(RememberLoginService::FEATURE),   // A10
        ]);
    }

    /** A10: zneplatní všechna trvalá přihlášení „Zůstat přihlášen“ (např. po veletrhu, ztracený telefon). */
    public function revokeRemembered(ServerRequestInterface $request): ResponseInterface {
        return $this->run($request, function () {
            $count = $this->container->get(RememberLoginService::class)->revokeAll();
            return "Zrušeno trvalých přihlášení: {$count}. Uživatelé se přihlásí znovu, až jim vyprší session.";
        }, '#trvale');
    }

    ### stanoviště ###

    public function createStation(ServerRequestInterface $request): ResponseInterface {
        return $this->run($request, function () use ($request) {
            $this->staff->createStation($this->staffParam($request, 'name'), $this->staffParam($request, 'kind'));
            return 'Stanoviště je založené. Vytiskněte pro něj kartičku.';
        }, '#stanoviste');
    }

    public function renameStation(ServerRequestInterface $request, $login): ResponseInterface {
        return $this->run($request, function () use ($request, $login) {
            $this->staff->renameStation((string) $login, $this->staffParam($request, 'name'));
            return 'Název stanoviště je uložený (na vytištěné kartičce zůstává starý).';
        }, '#stanoviste');
    }

    public function activateStation(ServerRequestInterface $request, $login): ResponseInterface {
        return $this->run($request, function () use ($login) {
            $this->staff->activateStation((string) $login);
            return 'Stanoviště je aktivní. Vytiskněte pro něj novou kartičku.';
        }, '#stanoviste');
    }

    public function deactivateStation(ServerRequestInterface $request, $login): ResponseInterface {
        return $this->run($request, function () use ($login) {
            $this->staff->deactivateStation((string) $login);
            return 'Stanoviště je zneplatněné: kartička ani PIN na něj nepřihlásí. Už přihlášená obsluha doběhne do konce přihlášení.';
        }, '#stanoviste');
    }

    ### kartičky ###

    /** POST – nová kartička jednoho stanoviště (stará přestane platit) → stránka k tisku. */
    public function issueCard(ServerRequestInterface $request, $login): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->denied($request);
        }
        try {
            $token = $this->staff->issueCard((string) $login);
        } catch (StaffException $e) {
            $this->addFlashMessage($e->getMessage(), FlashSeverityEnum::WARNING);
            return $this->back($request, '#stanoviste');
        }
        return $this->cardsPage($request, [(string) $login => $token]);
    }

    /** POST – nové kartičky všech aktivních stanovišť (sada pro konání veletrhu) → stránka k tisku. */
    public function issueCardSet(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->denied($request);
        }
        $tokens = $this->staff->issueCardSet();
        if (!$tokens) {
            $this->addFlashMessage('Žádné aktivní stanoviště.', FlashSeverityEnum::WARNING);
            return $this->back($request, '#stanoviste');
        }
        return $this->cardsPage($request, $tokens);
    }

    /** @param array<string, string> $tokens login stanoviště => token */
    private function cardsPage(ServerRequestInterface $request, array $tokens): ResponseInterface {
        $cards = [];
        foreach ($tokens as $login => $token) {
            $station = $this->staff->station($login);
            $url = $this->absoluteUrl($request, 'auth/v1/staff/card/' . rawurlencode($token));
            $cards[] = [
                'name' => $station['name'] ?? $login,
                'kind' => StaffStationKind::label($station['kind'] ?? ''),
                'qr' => $this->qr->generate($url)->getDataUri(),
                'url' => $url,   // QR v PDF kartiček (staff-cards-pdf.js) – kartička se zobrazí jen teď
            ];
        }
        return $this->staffPage($request, 'Kartičky stanovišť – tisk', 'cards.php', ['cards' => $cards, 'wide' => true, 'adminNav' => true]);
    }

    ### jména obsluhy ###

    public function createPerson(ServerRequestInterface $request): ResponseInterface {
        return $this->run($request, function () use ($request) {
            $id = $this->staff->createPerson($this->staffParam($request, 'name'));
            $pin = $this->staffParam($request, 'pin');
            if ($pin !== '') {
                $this->staff->setPin($id, $pin);
            }
            return 'Jméno je v seznamu.';
        }, '#jmena');
    }

    public function renamePerson(ServerRequestInterface $request, $id): ResponseInterface {
        return $this->run($request, function () use ($request, $id) {
            $this->staff->renamePerson((int) $id, $this->staffParam($request, 'name'));
            return 'Jméno je uložené.';
        }, '#jmena');
    }

    public function setPin(ServerRequestInterface $request, $id): ResponseInterface {
        return $this->run($request, function () use ($request, $id) {
            $pin = $this->staffParam($request, 'pin');
            $this->staff->setPin((int) $id, $pin);
            return $pin === '' ? 'PIN je smazaný.' : 'PIN je nastavený.';
        }, '#jmena');
    }

    public function activatePerson(ServerRequestInterface $request, $id): ResponseInterface {
        return $this->run($request, function () use ($id) {
            $this->staff->setPersonActive((int) $id, true);
            return 'Jméno je aktivní.';
        }, '#jmena');
    }

    public function deactivatePerson(ServerRequestInterface $request, $id): ResponseInterface {
        return $this->run($request, function () use ($id) {
            $this->staff->setPersonActive((int) $id, false);
            return 'Jméno je vyřazené ze seznamu (PINem se nepřihlásí).';
        }, '#jmena');
    }
}
