<?php

namespace Events\Middleware\Events\Controler\Lottery;

use Access\Enum\RoleEnum;
use Access\Staff\StaffContext;
use Access\Staff\StaffStationKind;
use Events\Model\Repository\CompanyRepo;
use Events\Service\Lottery\LotteryService;
use Events\Service\Scan\ScanActor;
use Events\Service\Scan\ScanService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * B1 (#234): skener vstupenek na stanovištích a evidence skenů (docs/vp/zadani/B1.md, Rozsah 3). Přepínač vp.vstupenka.
 *
 * Skenuje: obsluha (role staff, stanoviště z kontextu v session – přihlášení kartičkou / PINem v modulu auth),
 * administrátor eventů (zvolí druh stanoviště) a zástupce firmy (stánek firmy, kterou zastupuje – po skenu vidí jen
 * „Návštěvník zaznamenán“).
 *
 * GET  events/v1/scanner                    – skener (?kind= pro administrátora, ?code= sken z fotoaparátu telefonu)
 * POST events/v1/scan                       – sken (JSON)
 * POST events/v1/scanner/manual             – záznam podle loginu (vyhledání, JSON)
 * GET  events/v1/scanner/search?q=          – vyhledání návštěvníka (JSON: login, jméno, e-mail)
 * POST events/v1/scan/claim/:winnerId       – převzetí výhry na výdeji (JSON)
 * GET  events/v1/admin/scans                – přehled skenů (?test=1 zkušební), …/csv export, POST …/deletetest
 */
class ScanControler extends LotteryControlerAbstract {

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            LotteryService $lotteries,
            private ScanService $scans,
            private ?CompanyRepo $companyRepo = null) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $lotteries);
    }

    /** Kdo skenuje a kde; null = nesmí skenovat (zpráva v $why). */
    private function actor(ServerRequestInterface $request, ?string &$why = null): ?ScanActor {
        $security = $this->statusSecurityRepo->get();
        $role = (string) $this->role();
        $login = $this->loginName();
        if ($role === RoleEnum::STAFF) {
            $station = StaffContext::station($security);
            if ($station === null) {
                $why = 'Přihlaste se na stanoviště kartičkou nebo PINem.';
                return null;
            }
            return new ScanActor($login, $role, $station['login'], $station['name'], $station['kind'], StaffContext::person($security));
        }
        if ($role === RoleEnum::EVENTS_ADMINISTRATOR) {
            $kind = (string) $this->param($request, 'kind', StaffStationKind::ENTRANCE);
            if (!StaffStationKind::isValid($kind) || $kind === StaffStationKind::MODERATOR) {
                $kind = StaffStationKind::ENTRANCE;
            }
            return new ScanActor($login, $role, $login, 'Administrátor – ' . StaffStationKind::label($kind), $kind);
        }
        if ($role === RoleEnum::REPRESENTATIVE) {
            $companyId = $security?->getRepresentativeActions()?->getRepresentative()?->getCompanyId();
            if ($companyId === null) {
                $why = 'Nejdřív vyberte firmu, kterou zastupujete (profil firmy).';
                return null;
            }
            $company = $this->companyRepo?->get($companyId);
            return new ScanActor($login, $role, $login, 'Stánek – ' . ($company?->getDisplayName() ?? (string) $companyId),
                StaffStationKind::STAND, null, (int) $companyId);
        }
        $why = 'Skener je jen pro obsluhu veletrhu a zástupce vystavovatelů. Přihlaste se.';
        return null;
    }

    public function scanner(ServerRequestInterface $request): ResponseInterface {
        $actor = $this->actor($request, $why);
        if ($actor === null) {
            return $this->page($request, 'Skener', 'text.php', ['text' => $why], 403);
        }
        return $this->page($request, 'Skener – ' . $actor->stationName, 'ticket-scanner.php', [
            'actor' => $actor,
            'kindLabel' => StaffStationKind::label($actor->stationKind),
            'kinds' => $actor->role === RoleEnum::EVENTS_ADMINISTRATOR
                ? array_diff_key(StaffStationKind::LABELS, [StaffStationKind::MODERATOR => true]) : [],
            'code' => (string) $this->param($request, 'code', ''),
            'jsQrUrl' => 'public/assets/lib/jsQR-1.4.0.min.js',
            // krok 4: odkazy na historii vylosovaných (výdej výher, infostánek)
            'historyLotteries' => in_array($actor->stationKind, [StaffStationKind::PRIZE_DESK, StaffStationKind::INFO_DESK], true)
                && $actor->isOrganizer() ? $this->lotteries->openLotteries() : [],
        ]);
    }

    public function scan(ServerRequestInterface $request): ResponseInterface {
        $actor = $this->actor($request, $why);
        if ($actor === null) {
            return $this->createJsonOKResponse(['ok' => false, 'result' => 'denied', 'message' => $why, 'name' => '']);
        }
        return $this->createJsonOKResponse($this->scans->scan((string) $this->param($request, 'code', ''),
            $this->param($request, 'scannedAt'), $actor));
    }

    public function manual(ServerRequestInterface $request): ResponseInterface {
        $actor = $this->actor($request, $why);
        if ($actor === null || !$actor->isOrganizer()) {
            return $this->createJsonOKResponse(['ok' => false, 'result' => 'denied', 'message' => $why ?? 'Jen pro obsluhu.', 'name' => '']);
        }
        return $this->createJsonOKResponse($this->scans->manual((string) $this->param($request, 'login', ''), $actor));
    }

    public function search(ServerRequestInterface $request): ResponseInterface {
        $actor = $this->actor($request);
        if ($actor === null || !$actor->seesVisitorDetail()) {
            return $this->createJsonOKResponse([]);
        }
        return $this->createJsonOKResponse($this->scans->search((string) $this->param($request, 'q', '')));
    }

    public function claim(ServerRequestInterface $request, $winnerId): ResponseInterface {
        $actor = $this->actor($request, $why);
        if ($actor === null) {
            return $this->createJsonOKResponse(['ok' => false, 'message' => $why]);
        }
        $ok = $this->scans->claimPrize((int) $winnerId, $actor);
        return $this->createJsonOKResponse(['ok' => $ok,
            'message' => $ok ? 'Výhra předána.' : 'Výhru nelze předat (už předaná, nebo nejste na výdeji výher).']);
    }

    ### přehled pro organizátora ###

    public function overview(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Přehled skenů je jen pro administrátora veletrhu.');
        }
        $test = (string) $this->param($request, 'test', '0') === '1';
        return $this->page($request, 'Přehled skenů', 'scan-overview.php', [
            'test' => $test,
            'data' => $this->scans->overview($test),
            'liveFrom' => $this->scans->config()->liveFrom?->format('j. n. Y H:i'),
        ]);
    }

    public function csv(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Export skenů je jen pro administrátora veletrhu.');
        }
        $test = (string) $this->param($request, 'test', '0') === '1';
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['čas', 'druh stanoviště', 'stanoviště', 'obsluha', 'login', 'jméno', 'firma', 'opakovaný'], ';', '"', '');
        foreach ($this->scans->exportRows($test) as $r) {
            fputcsv($out, [$r['scanned'], StaffStationKind::label((string) $r['station_kind']), $r['station_name'], $r['staff_person'],
                $r['visitor_login'], $r['visitor_name'], $r['company'], $r['repeated'] ? 'ano' : ''], ';', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        return $this->createStringOKResponse($csv)
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="skeny' . ($test ? '-zkusebni' : '') . '.csv"')
            ->withHeader('Cache-Control', 'no-store');
    }

    public function deleteTest(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Jen pro administrátora veletrhu.');
        }
        $n = $this->scans->deleteTestScans();
        $this->addFlashMessage("Smazáno zkušebních skenů: $n.", FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'events/v1/admin/scans?test=1');
    }

    /** Nadpis v hlavičce stránek (místo „Losování“). */
    protected function section(): string {
        return 'Skener vstupenek';
    }
}
