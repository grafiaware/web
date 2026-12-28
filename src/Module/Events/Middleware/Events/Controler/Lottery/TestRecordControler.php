<?php

namespace Events\Middleware\Events\Controler\Lottery;

use Application\TestRecord\SimpleXlsx;
use Application\TestRecord\TestRecordContext;
use Application\TestRecord\TestRecordPath;
use Application\TestRecord\TestRecordReport;
use Application\TestRecord\TestRecordStorage;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;

/**
 * T3 (docs/vp/zadani/T3.md): záznam průchodu testu – zahájení a ukončení na telefonu testera (bez přihlášení),
 * události tlačítka „Záznam testu“, přehled průchodů a export pro administrátora veletrhu.
 * Samostatné stránky v layoutu losování (Pages/zaznam-*.php). Celé za přepínačem vp.zaznam-testu (routy).
 */
class TestRecordControler extends LotteryControlerAbstract {

    /** Role zařízení (co tester na telefonu hraje). */
    public const DEVICES = ['Návštěvník', 'Zástupce firmy', 'Obsluha vchodu', 'Obsluha infostánku', 'Moderátor losování',
        'Výdej výher', 'Organizátor (administrace)', 'Promítání losování', 'Jiné'];
    /** Události, které smí poslat tlačítko (request a flash zapisuje jen middleware). */
    private const BUTTON_TYPES = ['step_start', 'step_done', 'hint1', 'hint2', 'stuck', 'note', 'js_error'];

    protected function section(): string {
        return 'Záznam testu';
    }

    private function storage(): TestRecordStorage {
        return TestRecordContext::storage();
    }

    private function secure(ServerRequestInterface $request): bool {
        return $request->getUri()->getScheme() === 'https';
    }

    /** GET events/v1/zaznam-testu – zahájení (tester, scénář, role zařízení) nebo stav a ukončení. */
    public function start(ServerRequestInterface $request): ResponseInterface {
        $runId = TestRecordContext::runIdFromRequest($request);
        $run = $runId > 0 ? $this->storage()->openRun($runId) : null;
        return $this->page($request, 'Záznam testu', 'zaznam-start.php', [
            'run' => $run,
            'scenarios' => TestRecordContext::scenarios(),
            'devices' => self::DEVICES,
            'tester' => (string) ($request->getCookieParams()['vp_test_tester'] ?? ''),
            'isAdmin' => $this->isAdmin(),
        ]);
    }

    /** POST events/v1/zaznam-testu/start */
    public function begin(ServerRequestInterface $request): ResponseInterface {
        $tester = trim((string) $this->param($request, 'tester', ''));
        $scenario = trim((string) $this->param($request, 'scenario', ''));
        $device = trim((string) $this->param($request, 'device', ''));
        if ($tester === '' || $scenario === '' || $device === '' || mb_strlen($tester) > 30) {
            $this->addFlashMessage('Vyplňte svůj kód testera (nejvýš 30 znaků), scénář a roli telefonu.', FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, 'events/v1/zaznam-testu');
        }
        $old = TestRecordContext::runIdFromRequest($request);
        if ($old > 0) {
            $this->storage()->endRun($old);
        }
        $ua = $request->getHeaderLine('User-Agent');
        $id = $this->storage()->startRun($tester, $scenario, $device, $ua, (string) $this->param($request, 'screen', ''));
        $this->addFlashMessage("Záznam testu běží ({$tester}, {$scenario}, {$device}). Tlačítko vlevo dole označuje kroky.", FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, '')
            ->withAddedHeader('Set-Cookie', TestRecordContext::cookieHeader($id, $this->secure($request)))
            ->withAddedHeader('Set-Cookie', 'vp_test_tester=' . rawurlencode($tester) . '; Path=/; Max-Age=' . (60 * 24 * 3600) . '; SameSite=Lax'
                . ($this->secure($request) ? '; Secure' : ''));
    }

    /** POST events/v1/zaznam-testu/stop */
    public function stop(ServerRequestInterface $request): ResponseInterface {
        $runId = TestRecordContext::runIdFromRequest($request);
        if ($runId > 0) {
            $this->storage()->endRun($runId);
        }
        $this->addFlashMessage('Záznam testu je ukončený. Děkujeme.', FlashSeverityEnum::SUCCESS);
        return $this->createResponseRedirectSeeOther($request, 'events/v1/zaznam-testu')
            ->withAddedHeader('Set-Cookie', TestRecordContext::cookieHeader(0, $this->secure($request)));
    }

    /** POST events/v1/zaznam-testu/udalost – tlačítko (fetch), odpověď 204. */
    public function event(ServerRequestInterface $request): ResponseInterface {
        $runId = TestRecordContext::runIdFromRequest($request);
        $type = (string) $this->param($request, 'type', '');
        if ($runId > 0 && in_array($type, self::BUTTON_TYPES, true) && $this->storage()->openRun($runId) !== null) {
            $step = trim((string) $this->param($request, 'step', ''));
            $text = trim((string) $this->param($request, 'text', ''));
            $this->storage()->addEvent($runId, $type, $step !== '' ? $step : null, null,
                TestRecordPath::mask((string) $this->param($request, 'path', '')), null, null, $text !== '' ? $text : null);
        }
        return $this->createPutNoContentResponse();
    }

    /** GET events/v1/zaznam-testu/prehled[?tester=] – průchody (events_administrator). */
    public function overview(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Přehled záznamů testu je jen pro administrátora veletrhu.');
        }
        $tester = trim((string) $this->param($request, 'tester', ''));
        $runs = $this->storage()->runs();
        $testers = array_values(array_unique(array_map(fn($r) => (string) $r['tester'], $runs)));
        sort($testers);
        if ($tester !== '') {
            $runs = array_values(array_filter($runs, fn($r) => $r['tester'] === $tester));
        }
        $summary = [];
        foreach ($runs as $r) {
            $steps = $this->stepsOf($r);
            $grades = array_count_values(array_filter(array_column($steps, 'grade')));
            $summary[(int) $r['id']] = $grades;
        }
        return $this->page($request, 'Záznamy testu', 'zaznam-prehled.php', [
            'runs' => $runs, 'summary' => $summary, 'testers' => $testers, 'tester' => $tester]);
    }

    /** GET events/v1/zaznam-testu/prehled/:id – kroky a časová osa průchodu. */
    public function detail(ServerRequestInterface $request, $id): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Přehled záznamů testu je jen pro administrátora veletrhu.');
        }
        $run = $this->storage()->run((int) $id);
        if ($run === null) {
            return $this->page($request, 'Záznam testu', 'text.php', ['text' => 'Záznam neexistuje.'], 404);
        }
        return $this->page($request, "Záznam {$run['tester']} – {$run['scenario']}", 'zaznam-detail.php', [
            'run' => $run, 'steps' => $this->stepsOf($run), 'events' => $this->storage()->events((int) $id),
            'scenarioTitle' => (string) (TestRecordContext::scenarios()[$run['scenario']]['title'] ?? '')]);
    }

    /** GET events/v1/zaznam-testu/prehled/:id/protokol – protokol průchodu .md. */
    public function markdown(ServerRequestInterface $request, $id): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Jen pro administrátora veletrhu.');
        }
        $run = $this->storage()->run((int) $id);
        if ($run === null) {
            return $this->page($request, 'Záznam testu', 'text.php', ['text' => 'Záznam neexistuje.'], 404);
        }
        $md = TestRecordReport::markdown($run, $this->stepsOf($run), $this->storage()->events((int) $id),
            (string) (TestRecordContext::scenarios()[$run['scenario']]['title'] ?? ''));
        $name = substr((string) $run['started'], 0, 10) . '-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $run['scenario'] . '-' . $run['tester'] . '-' . $run['id']);
        return $this->createStringOKResponse($md)
            ->withHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $name . '.md"')
            ->withHeader('Cache-Control', 'no-store');
    }

    /** GET events/v1/zaznam-testu/kroky – všechny kroky všech průchodů (celkový pohled) .xlsx. */
    public function xlsx(ServerRequestInterface $request): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Jen pro administrátora veletrhu.');
        }
        $all = [];
        foreach (array_reverse($this->storage()->runs()) as $r) {
            $all[] = ['run' => $r, 'steps' => $this->stepsOf($r)];
        }
        $bytes = SimpleXlsx::build(TestRecordReport::overviewRows($all), 'Kroky');
        return $this->createStringOKResponse($bytes)
            ->withHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->withHeader('Content-Disposition', 'attachment; filename="' . date('Y-m-d') . '-zaznamy-testu-kroky.xlsx"')
            ->withHeader('Cache-Control', 'no-store');
    }

    private function stepsOf(array $run): array {
        return TestRecordReport::steps($this->storage()->events((int) $run['id']),
            (array) (TestRecordContext::scenarios()[$run['scenario']]['steps'] ?? []));
    }
}
