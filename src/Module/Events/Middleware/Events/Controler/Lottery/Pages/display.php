<?php
/** B1 (#234, krok 4): promítání losování – celá obrazovka, bez přihlášení, jen výherce a cena. Obnova každé 2,5 s. */
/** @var string $base */
/** @var string $stateUrl */
/** @var array $state */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?><!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <base href="<?= $h($base) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Losování – <?= $h($state['lottery']) ?></title>
    <style>
        html, body { margin: 0; height: 100%; background: #0b2a4a; color: #fff; font-family: system-ui, sans-serif; }
        main { min-height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 2vh 4vw; box-sizing: border-box; }
        #lottery { font-size: 3.5vw; opacity: .85; margin: 0 0 4vh; }
        #label { font-size: 3vw; opacity: .7; margin: 0; }
        #name { font-size: 9vw; font-weight: 700; margin: 1vh 0; line-height: 1.1; word-break: break-word; }
        #prize { font-size: 5vw; margin: 1vh 0 3vh; color: #ffd43b; }
        #call { font-size: 3vw; margin: 0; }
        #offline { position: fixed; bottom: 1vh; right: 1vw; font-size: 1.6vw; background: #b00020; padding: .5vh 1vw; border-radius: 4px; display: none; }
        .flash { animation: flash 1.2s ease-out; }
        @keyframes flash { from { transform: scale(1.15); color: #ffd43b; } to { transform: scale(1); } }
    </style>
</head>
<body>
<main>
    <p id="lottery"><?= $h($state['lottery']) ?></p>
    <p id="label"></p>
    <div id="name"></div>
    <div id="prize"></div>
    <p id="call"></p>
</main>
<div id="offline">Bez spojení – zobrazen poslední stav</div>
<script>
(function () {
    'use strict';
    var URL_STATE = <?= json_encode($stateUrl) ?>, v = null;
    var el = function (id) { return document.getElementById(id); };
    function render(s) {
        el('lottery').textContent = s.lottery || '';
        if (s.winner) {
            el('label').textContent = (s.winner.kind ? s.winner.kind + ' – v' : 'V') + 'yhrává';   // D2
            el('name').textContent = s.winner.name;
            el('prize').textContent = s.winner.prize;
            el('call').textContent = 'Dostavte se prosím na pódium.';
        } else {
            el('label').textContent = '';
            el('name').textContent = 'Losování brzy začne';
            el('prize').textContent = '';
            el('call').textContent = '';
        }
        if (v !== null) { var n = el('name'); n.classList.remove('flash'); void n.offsetWidth; n.classList.add('flash'); }
        v = s.v;
    }
    function poll() {
        fetch(URL_STATE, {cache: 'no-store', credentials: 'omit'})
            .then(function (r) { return r.json(); })
            .then(function (s) {
                if (s.invalid) { el('offline').textContent = 'Odkaz na promítání byl zrušen.'; el('offline').style.display = 'block'; return; }
                el('offline').style.display = 'none';
                if (s.v !== v) { render(s); }
            })
            .catch(function () { el('offline').style.display = 'block'; })
            .then(function () { setTimeout(poll, 2500); });
    }
    render(<?= json_encode($state, JSON_UNESCAPED_UNICODE) ?>);
    setTimeout(poll, 2500);
})();
</script>
</body>
</html>
