<?php

namespace Application\TestRecord;

/**
 * T3: plovoucí tlačítko „Záznam testu“ – vkládají ho layouty (web NajdiSi, obsluha, losování, promo, rezervace)
 * před </body>. Vykreslí se jen se zapnutým `vp.zaznam-testu` a otevřeným průchodem v cookie; adresy jsou relativní
 * (všechny layouty mají <base>). Ovládání: public/site/common/js/test-record.js, vzhled local/site/common/less/test-record.less.
 */
final class TestRecordButton {

    public static function html(): string {
        try {
            $runId = TestRecordContext::runIdFromCookies($_COOKIE);
            if ($runId === 0 || !TestRecordContext::enabled()) {
                return '';
            }
            $run = TestRecordContext::storage()->openRun($runId);
            if ($run === null) {
                return '';
            }
        } catch (\Throwable $e) {
            return '';
        }
        $h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        $steps = [];
        foreach ((TestRecordContext::scenarios()[$run['scenario']]['steps'] ?? []) as $number => $def) {
            $steps[] = ['n' => (string) $number, 't' => (string) ($def['title'] ?? '')];
        }
        $options = '';
        foreach ($steps as $s) {
            $options .= '<option value="' . $h($s['n']) . '">' . $h($s['n'] . ' ' . $s['t']) . '</option>';
        }
        if ($options === '') {
            $options = '<option value="">(scénář bez seznamu kroků)</option>';
        }
        return '<link rel="stylesheet" href="public/site/common/css/test-record.css">'
            . '<div id="vp-test-record" class="vp-test-record" data-endpoint="events/v1/zaznam-testu/udalost" data-run="' . (int) $run['id'] . '">'
            . '<button type="button" class="vp-test-record__toggle" aria-expanded="false" aria-controls="vp-test-record-panel">'
            . '<span class="vp-test-record__dot" aria-hidden="true"></span><span class="vp-test-record__label">' . $h($run['scenario']) . '</span></button>'
            . '<div id="vp-test-record-panel" class="vp-test-record__panel" hidden>'
            . '<p class="vp-test-record__title">Záznam testu · ' . $h($run['tester']) . ' · ' . $h($run['scenario']) . ' · ' . $h($run['device']) . '</p>'
            . '<label class="vp-test-record__field">Krok <select name="step">' . $options . '</select></label>'
            . '<div class="vp-test-record__buttons">'
            . '<button type="button" data-type="step_start">Začínám krok</button>'
            . '<button type="button" data-type="step_done" class="vp-test-record__primary">Hotovo</button>'
            . '<button type="button" data-type="hint1">Nápověda 1</button>'
            . '<button type="button" data-type="hint2">Nápověda 2</button>'
            . '<button type="button" data-type="stuck" class="vp-test-record__warn">Nejde to</button>'
            . '</div>'
            . '<label class="vp-test-record__field">Poznámka <textarea name="text" rows="2" placeholder="Napište nebo nadiktujte, co se stalo nebo co bylo nejasné"></textarea></label>'
            . '<div class="vp-test-record__buttons"><button type="button" data-type="note">Uložit poznámku</button>'
            . '<a href="events/v1/zaznam-testu">Ukončit záznam</a></div>'
            . '<p class="vp-test-record__status" aria-live="polite"></p>'
            . '</div></div>'
            . '<script src="public/site/common/js/test-record.js" defer></script>';
    }
}
