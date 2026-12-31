<?php

namespace Application\TestRecord;

/**
 * T3: z událostí průchodu sestaví kroky (doba, stránky, nápovědy, problémy, poznámky), navrhne hodnocení A–E
 * a vytvoří protokol `.md` a tabulku všech kroků `.xlsx` (celkový pohled).
 *
 * Hodnocení (návrh, tester / Petr ho může v protokolu změnit): E = „nejde to“, D = nápověda 2, C = nápověda 1,
 * B = doba nad limit kroku, stránka mimo očekávanou cestu, chybová odpověď (4xx/5xx) nebo chyba JS, A = jinak.
 */
final class TestRecordReport {

    public const DEFAULT_LIMIT = 300;   // s na krok, nemá-li scénář vlastní limit
    private const NO_STEP = '–';

    /**
     * @param list<array<string, mixed>> $events v pořadí vzniku (TestRecordStorage::events)
     * @param array<string, array<string, mixed>> $stepDefs kroky scénáře (číslo => title, area, paths, limit)
     * @return list<array<string, mixed>> kroky v pořadí prvního výskytu
     */
    public static function steps(array $events, array $stepDefs = []): array {
        $steps = [];
        $current = null;
        $open = function (string $step, string $time) use (&$steps, $stepDefs): void {
            if (!isset($steps[$step])) {
                $def = $stepDefs[$step] ?? [];
                $steps[$step] = ['step' => $step, 'title' => (string) ($def['title'] ?? ''), 'area' => (string) ($def['area'] ?? ''),
                    'start' => $time, 'end' => null, 'done' => false, 'pages' => [], 'requests' => 0, 'errors' => 0, 'offPath' => 0,
                    'hint1' => false, 'hint2' => false, 'stuck' => false, 'notes' => [], 'flashes' => [], 'jsErrors' => 0,
                    'limit' => (int) ($def['limit'] ?? self::DEFAULT_LIMIT), 'paths' => (array) ($def['paths'] ?? [])];
            }
        };
        foreach ($events as $e) {
            $type = (string) $e['type'];
            $time = (string) $e['created'];
            $step = isset($e['step']) && $e['step'] !== '' ? (string) $e['step'] : null;
            if ($type === 'step_start' && $step !== null) {
                if ($current !== null && $current !== $step && $steps[$current]['end'] === null) {
                    $steps[$current]['end'] = $time;
                }
                $open($step, $time);
                $current = $step;
                continue;
            }
            $target = $step ?? $current ?? self::NO_STEP;
            $open($target, $time);
            $s = &$steps[$target];
            switch ($type) {
                case 'step_done':
                    $s['end'] = $time;
                    $s['done'] = true;
                    if ($current === $target) {
                        $current = null;
                    }
                    break;
                case 'request':
                    $s['requests']++;
                    $path = (string) $e['path'];
                    if ($e['method'] === 'GET' && (int) $e['status'] < 300) {
                        $s['pages'][] = $path;
                        if ($s['paths'] && !self::onPath($path, $s['paths'])) {
                            $s['offPath']++;
                        }
                    }
                    if ((int) $e['status'] >= 400) {
                        $s['errors']++;
                    }
                    break;
                case 'flash':
                    $s['flashes'][] = (string) $e['text'];
                    break;
                case 'hint1':
                case 'hint2':
                case 'stuck':
                    $s[$type] = true;
                    if (trim((string) $e['text']) !== '') {
                        $s['notes'][] = (string) $e['text'];
                    }
                    break;
                case 'note':
                    $s['notes'][] = (string) $e['text'];
                    break;
                case 'js_error':   // stejná chyba se v poznámkách sloučí (×N) – viz níže
                    $s['jsErrors']++;
                    $text = (string) $e['text'];
                    $s['jsErrorTexts'][$text] = ($s['jsErrorTexts'][$text] ?? 0) + 1;
                    break;
            }
            if ($s['end'] === null || !$s['done']) {
                $s['last'] = $time;
            }
            unset($s);
        }
        foreach ($steps as &$s) {
            foreach ($s['jsErrorTexts'] ?? [] as $text => $count) {
                $s['notes'][] = 'Chyba JS' . ($count > 1 ? " (×{$count})" : '') . ': ' . $text;
            }
            unset($s['jsErrorTexts']);
            $end = $s['end'] ?? ($s['last'] ?? $s['start']);
            $s['seconds'] = max(0, strtotime($end) - strtotime($s['start']));
            $s['grade'] = self::grade($s);
            unset($s['last']);
        }
        unset($s);
        return array_values($steps);
    }

    private static function onPath(string $path, array $expected): bool {
        foreach ($expected as $fragment) {
            if ($fragment !== '' && str_contains($path, (string) $fragment)) {
                return true;
            }
        }
        return false;
    }

    public static function grade(array $s): string {
        if ($s['step'] === self::NO_STEP) {
            return '';
        }
        return match (true) {
            $s['stuck'] => 'E',
            $s['hint2'] => 'D',
            $s['hint1'] => 'C',
            $s['seconds'] > $s['limit'] || $s['offPath'] > 0 || $s['errors'] > 0 || $s['jsErrors'] > 0 => 'B',
            default => 'A',
        };
    }

    public static function duration(int $seconds): string {
        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /** Protokol průchodu v markdownu (do docs/vp/testy/protokoly/). */
    public static function markdown(array $run, array $steps, array $events, string $scenarioTitle = ''): string {
        $esc = fn($s) => str_replace(['|', "\n", "\r"], ['\\|', ' ', ''], (string) $s);
        $md = "# Záznam testu – {$run['scenario']}" . ($scenarioTitle !== '' ? " {$scenarioTitle}" : '') . " ({$run['tester']})\n\n";
        $md .= "| Údaj | Hodnota |\n|---|---|\n";
        $md .= "| Tester | {$esc($run['tester'])} |\n| Scénář | {$esc($run['scenario'])} |\n| Zařízení / role | {$esc($run['device'])} |\n";
        $md .= "| Začátek | {$run['started']} |\n| Konec | " . ($run['ended'] ?? '(neukončeno)') . " |\n";
        $md .= "| Prohlížeč | {$esc($run['user_agent'])} |\n| Obrazovka | {$esc($run['screen'])} |\n\n";
        $md .= "Hodnocení je návrh z událostí (A samo, B váhání, C nápověda 1, D nápověda 2, E nepovedlo se) – upravte podle skutečnosti.\n\n";
        $md .= "## Kroky\n\n| Krok | Název | Hodnocení | Doba | Stránek | Mimo cestu | Chyby | Poznámky a hlášky |\n|---|---|---|---|---|---|---|---|\n";
        foreach ($steps as $s) {
            $notes = array_merge($s['notes'], array_map(fn($f) => 'Hláška: ' . $f, $s['flashes']));
            $md .= "| {$esc($s['step'])} | {$esc($s['title'])} | {$s['grade']} | " . self::duration($s['seconds']) . ($s['done'] || $s['step'] === self::NO_STEP ? '' : ' (bez Hotovo)')
                . " | " . count($s['pages']) . " | {$s['offPath']} | " . ($s['errors'] + $s['jsErrors']) . " | {$esc(implode(' · ', $notes))} |\n";
        }
        $md .= "\n## Časová osa\n\n| Čas | Krok | Událost | Podrobnosti |\n|---|---|---|---|\n";
        $labels = ['request' => 'stránka', 'flash' => 'hláška', 'step_start' => 'začátek kroku', 'step_done' => 'hotovo',
            'hint1' => 'nápověda 1', 'hint2' => 'nápověda 2', 'stuck' => 'nejde to', 'note' => 'poznámka', 'js_error' => 'chyba JS'];
        foreach ($events as $e) {
            $detail = $e['type'] === 'request' ? trim("{$e['method']} {$e['path']} {$e['status']} " . ($e['text'] ?? '')) : (string) ($e['text'] ?? '');
            $md .= "| " . substr((string) $e['created'], 11) . " | {$esc($e['step'] ?? '')} | " . ($labels[$e['type']] ?? $e['type']) . " | {$esc($detail)} |\n";
        }
        return $md;
    }

    /**
     * Řádky celkového pohledu: jeden řádek = krok jednoho průchodu.
     *
     * @param list<array{run: array, steps: list<array>}> $runs
     * @return list<list<string|int>>
     */
    public static function overviewRows(array $runs): array {
        $rows = [['Tester', 'Scénář', 'Zařízení / role', 'Průchod', 'Krok', 'Název', 'Oblast', 'Hodnocení', 'Doba (s)', 'Stránek',
            'Mimo cestu', 'Chyby', 'Nápověda 1', 'Nápověda 2', 'Nejde to', 'Poznámky']];
        foreach ($runs as $r) {
            foreach ($r['steps'] as $s) {
                if ($s['step'] === self::NO_STEP) {
                    continue;
                }
                $rows[] = [(string) $r['run']['tester'], (string) $r['run']['scenario'], (string) $r['run']['device'], (int) $r['run']['id'],
                    (string) $s['step'], $s['title'], $s['area'], $s['grade'], (int) $s['seconds'], count($s['pages']), (int) $s['offPath'],
                    $s['errors'] + $s['jsErrors'], $s['hint1'] ? 1 : 0, $s['hint2'] ? 1 : 0, $s['stuck'] ? 1 : 0,
                    implode(' · ', array_merge($s['notes'], array_map(fn($f) => 'Hláška: ' . $f, $s['flashes'])))];
            }
        }
        return $rows;
    }
}
