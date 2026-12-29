<?php

namespace Events\Middleware\Events\Controler\Lottery;

use Access\Enum\RoleEnum;
use Access\Staff\StaffContext;
use Access\Staff\StaffStationKind;
use Application\Feature\FeatureFlags;
use Auth\Service\Qr\QrImageGenerator;
use Events\Service\Lottery\LotteryDisplayService;
use Events\Service\Lottery\LotteryDrawService;
use Events\Service\Lottery\LotteryService;
use Pes\View\Renderer\PhpTemplateRenderer;
use Pes\View\ViewFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Status\Model\Enum\FlashSeverityEnum;
use Status\Model\Repository\StatusFlashRepo;
use Status\Model\Repository\StatusPresentationRepo;
use Status\Model\Repository\StatusSecurityRepo;

/**
 * B1 (#234, krok 4): moderátor losování, promítání s klíčem a historie vylosovaných (docs/vp/zadani/B1.md, Rozsah 4).
 *
 * Moderátor = administrátor eventů nebo obsluha přihlášená na stanoviště druhu „moderator“ (přepínač vp.obsluha).
 * Historii vidí i obsluha výdeje výher a infostánku. Promítání (odkaz s tajným klíčem) je bez přihlášení, jen zobrazení.
 *
 * GET  events/v1/lottery/moderator                     – losování další ceny (?round=)
 * POST events/v1/lottery/moderator/draw/:roundId       – vylosovat další cenu kola
 * POST events/v1/lottery/moderator/substitute/:winnerId – nedostavil se → náhradník (kolo s náhradníkem)
 * GET  events/v1/lottery/:id/history                   – historie vylosovaných
 * POST events/v1/lottery/:id/displaykey                – nový odkaz na promítání (jen administrátor), ?revoke=1 zruší
 * GET  events/v1/lottery/display/:key                  – promítání
 * GET  events/v1/lottery/display/:key/state            – stav pro automatickou obnovu (JSON)
 */
class LotteryModeratorControler extends LotteryControlerAbstract {

    /** Druhy stanovišť obsluhy, které vidí historii vylosovaných. */
    private const HISTORY_KINDS = [StaffStationKind::MODERATOR, StaffStationKind::PRIZE_DESK, StaffStationKind::INFO_DESK];

    public function __construct(
            StatusSecurityRepo $statusSecurityRepo,
            StatusFlashRepo $statusFlashRepo,
            StatusPresentationRepo $statusPresentationRepo,
            LotteryService $lotteries,
            private LotteryDrawService $draws,
            private LotteryDisplayService $display,
            private QrImageGenerator $qr) {
        parent::__construct($statusSecurityRepo, $statusFlashRepo, $statusPresentationRepo, $lotteries);
    }

    private function stationKind(): ?string {
        if ($this->role() !== RoleEnum::STAFF || !FeatureFlags::fromConfiguration()->isEnabled('vp.obsluha')) {
            return null;
        }
        return StaffContext::station($this->statusSecurityRepo->get())['kind'] ?? null;
    }

    private function canModerate(): bool {
        return $this->isAdmin() || $this->stationKind() === StaffStationKind::MODERATOR;
    }

    private function canSeeHistory(): bool {
        return $this->isAdmin() || in_array($this->stationKind(), self::HISTORY_KINDS, true);
    }

    /** Kdo losoval (do lottery_winner.drawn_by): stanoviště a jméno obsluhy. */
    private function by(): string {
        $person = $this->role() === RoleEnum::STAFF ? StaffContext::person($this->statusSecurityRepo->get()) : null;
        return mb_substr($this->loginName() . ($person ? " ($person)" : ''), 0, 100);
    }

    ### moderátor ###

    public function moderator(ServerRequestInterface $request): ResponseInterface {
        if (!$this->canModerate()) {
            return $this->deniedPage($request, 'Losování je jen pro moderátora. Přihlaste se kartičkou stanoviště „Moderátor losování“.');
        }
        $rounds = [];
        foreach ($this->lotteries->openLotteries() as $lottery) {
            foreach ($this->lotteries->usableRounds((int) $lottery['id']) as $r) {   // D2: kola hry jen se zapnutou hrou
                $r['lottery'] = $lottery;
                $r['available'] = count($this->draws->availablePrizes($r));
                $rounds[(int) $r['id']] = $r;
            }
        }
        uasort($rounds, fn($a, $b) => strcmp($a['draw_at'], $b['draw_at']));
        // Petr 27. 12. 2026: výchozí jen dnešní kola (adresa bez ?kola=vse, tedy i po přihlášení); volba se nese v odkazech
        // a v návratu po losování
        $all = $this->param($request, 'kola', '') === self::ALL_ROUNDS;
        $today = $this->lotteries->now()->format('Y-m-d');
        $shown = $all ? $rounds : array_filter($rounds, fn($r) => substr((string) $r['draw_at'], 0, 10) === $today);
        $roundId = (int) $this->param($request, 'round', 0);
        $round = $rounds[$roundId] ?? $this->currentRound($shown);
        $data = ['rounds' => $shown, 'round' => $round, 'last' => null, 'roundWinners' => [], 'lotteryWinners' => [],
            'participants' => 0, 'isAdmin' => $this->isAdmin(), 'allRounds' => $all, 'anyRounds' => (bool) $rounds,
            'gameEnabled' => $this->lotteries->gameEnabled()];
        if ($round !== null) {
            $data['roundWinners'] = $this->draws->winnersOfRound((int) $round['id']);
            $data['lotteryWinners'] = $this->history((int) $round['lottery']['id']);
            $data['last'] = $this->lastValid($data['roundWinners']);
            $data['participants'] = count($this->draws->participants($round));
        }
        return $this->page($request, 'Losování', 'moderator.php', $data);
    }

    /** Hodnota parametru kola=… pro všechna kola (bez něj jen dnešní). */
    const ALL_ROUNDS = 'vse';

    /** Návrat na stránku moderátora: kolo a volba „všechna kola“ z požadavku (bez ní jen dnešní). */
    private function moderatorUrl(ServerRequestInterface $request, ?int $roundId): string {
        $q = [];
        if ($roundId !== null) {
            $q['round'] = $roundId;
        }
        if ($this->param($request, 'kola', '') === self::ALL_ROUNDS) {
            $q['kola'] = self::ALL_ROUNDS;
        }
        return 'events/v1/lottery/moderator' . ($q ? '?' . http_build_query($q) : '');
    }

    /** Výchozí kolo: poslední už začaté kolo se zbývajícími cenami, jinak nejbližší další, jinak poslední. */
    private function currentRound(array $rounds): ?array {
        if (!$rounds) {
            return null;
        }
        $now = $this->lotteries->now()->format('Y-m-d H:i:s');
        $started = array_filter($rounds, fn($r) => $r['draw_at'] <= $now && $r['available'] > 0);
        if ($started) {
            return end($started);
        }
        foreach ($rounds as $r) {
            if ($r['draw_at'] > $now) {
                return $r;
            }
        }
        return end($rounds);
    }

    private function lastValid(array $winnersNewestFirst): ?array {
        foreach ($winnersNewestFirst as $w) {
            if ($w['status'] !== 'forfeited') {
                return $w;
            }
        }
        return null;
    }

    /** Historie losování, nejnovější nahoře. */
    private function history(int $lotteryId): array {
        $rows = $this->draws->winnersOfLottery($lotteryId);
        usort($rows, fn($a, $b) => (int) $b['id'] <=> (int) $a['id']);
        return $rows;
    }

    public function draw(ServerRequestInterface $request, $roundId): ResponseInterface {
        $back = $this->moderatorUrl($request, (int) $roundId);
        if (!$this->canModerate()) {
            $this->addFlashMessage('Losovat smí jen moderátor.', FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, $back);
        }
        $w = $this->draws->drawOne((int) $roundId, null, $this->by());
        if ($w === null) {
            $this->addFlashMessage('Není co nebo z koho losovat (žádná cena nebo žádný účastník s platným losem).', FlashSeverityEnum::WARNING);
        }
        return $this->createResponseRedirectSeeOther($request, $back);
    }

    public function substitute(ServerRequestInterface $request, $winnerId): ResponseInterface {
        $winner = $this->draws->winner((int) $winnerId);
        $back = $this->moderatorUrl($request, $winner && $winner['round_id_fk'] !== null ? (int) $winner['round_id_fk'] : null);
        if (!$this->canModerate()) {
            $this->addFlashMessage('Jen pro moderátora.', FlashSeverityEnum::WARNING);
            return $this->createResponseRedirectSeeOther($request, $back);
        }
        $res = $this->draws->substitute((int) $winnerId, $this->by());
        if (!$res['forfeited']) {
            $this->addFlashMessage('Náhradníka lze losovat jen v kole s náhradníkem a jen u nepřevzaté výhry.', FlashSeverityEnum::WARNING);
        } elseif ($res['winner'] === null) {
            $this->addFlashMessage('Výhra propadla, ale není z koho losovat náhradníka.', FlashSeverityEnum::WARNING);
        }
        return $this->createResponseRedirectSeeOther($request, $back);
    }

    public function historyPage(ServerRequestInterface $request, $id): ResponseInterface {
        if (!$this->canSeeHistory()) {
            return $this->deniedPage($request, 'Historie vylosovaných je jen pro obsluhu losování a výdeje výher.');
        }
        $lottery = $this->lotteries->lottery((int) $id);
        if ($lottery === null) {
            return $this->page($request, 'Historie', 'text.php', ['text' => 'Losování neexistuje.'], 404);
        }
        return $this->page($request, 'Vylosovaní – ' . $lottery['name'], 'history.php', [
            'lottery' => $lottery, 'winners' => $this->history((int) $id)]);
    }

    ### promítání ###

    public function displayKey(ServerRequestInterface $request, $id): ResponseInterface {
        if (!$this->isAdmin()) {
            return $this->deniedPage($request, 'Odkaz na promítání vytváří jen administrátor veletrhu.');
        }
        $lottery = $this->lotteries->lottery((int) $id);
        if ($lottery === null) {
            return $this->page($request, 'Promítání', 'text.php', ['text' => 'Losování neexistuje.'], 404);
        }
        if ((string) $this->param($request, 'revoke', '0') === '1') {
            $this->display->revokeKey((int) $id);
            return $this->page($request, 'Promítání', 'text.php', ['text' => 'Odkaz na promítání byl zrušen.']);
        }
        $key = $this->display->issueKey((int) $id);
        $url = $this->absoluteUrl($request, 'events/v1/lottery/display/' . $key);
        return $this->page($request, 'Odkaz na promítání', 'display-key.php', [
            'lottery' => $lottery,
            'url' => $url,
            'qr' => 'data:image/png;base64,' . base64_encode($this->qr->generate($url, 'Promítání losování')->getString()),
        ]);
    }

    public function display(ServerRequestInterface $request, $key): ResponseInterface {
        $lottery = $this->display->lotteryByKey((string) $key);
        if ($lottery === null) {
            return $this->createStringOKResponse('<!DOCTYPE html><meta charset="utf-8"><title>Promítání</title>'
                . '<p style="font:20px sans-serif">Odkaz na promítání neplatí. Požádejte administrátora o nový.</p>', 404)
                ->withHeader('Cache-Control', 'no-store');
        }
        $html = (string) (new ViewFactory())->phpTemplateView(__DIR__ . '/Pages/display.php', [
            'base' => $this->getBasePath($request),
            'stateUrl' => 'events/v1/lottery/display/' . rawurlencode((string) $key) . '/state',
            'state' => $this->display->state($lottery),
        ])->setRenderer(new PhpTemplateRenderer());
        return $this->createStringOKResponse($html)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Referrer-Policy', 'no-referrer')
            ->withHeader('X-Robots-Tag', 'noindex');
    }

    public function displayState(ServerRequestInterface $request, $key): ResponseInterface {
        $lottery = $this->display->lotteryByKey((string) $key);
        if ($lottery === null) {
            return $this->createJsonOKResponse(['v' => '', 'invalid' => true])->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return $this->createJsonOKResponse($this->display->state($lottery))->withHeader('Cache-Control', 'no-store');
    }
}
