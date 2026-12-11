<?php
/** B1 (#234): skener vstupenek na stanovišti – kamera, fronta skenů offline, výdej výher, vyhledání (obsluha losování). */
/** @var \Events\Service\Scan\ScanActor $actor */
/** @var string $kindLabel */
/** @var array<string, string> $kinds pro administrátora – volba druhu stanoviště */
/** @var string $code sken z fotoaparátu telefonu (scanLanding) */
/** @var string $jsQrUrl */
/** @var array $historyLotteries otevřená losování – odkaz na historii vylosovaných */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
$isStaff = $actor->role === \Access\Enum\RoleEnum::STAFF;
$detail = $actor->seesVisitorDetail();
$kindParam = $kinds ? $actor->stationKind : '';
?>
<div class="card">
    <h1><?= $h($actor->stationName) ?></h1>
    <p class="muted"><?= $h($kindLabel) ?></p>
    <?php if ($kinds): ?>
        <div class="row">
            <?php foreach ($kinds as $k => $label): ?>
                <a class="btn <?= $k === $actor->stationKind ? '' : 'secondary' ?>" href="events/v1/scanner?kind=<?= $h(urlencode($k)) ?>"><?= $h($label) ?></a>
            <?php endforeach; ?>
            <a class="btn secondary" href="events/v1/admin/scans">Přehled skenů</a>
        </div>
    <?php endif; ?>
    <?php if ($isStaff): ?>
        <?php if ($actor->person === null): ?>
            <p style="background:#ffd8a8; border:2px solid #e8590c; padding:8px; border-radius:4px">
                <b>Nezadali jste své jméno.</b> Můžete skenovat, ale <a href="auth/v1/staff">vyberte jméno</a>, ať víme, kdo skenoval.</p>
        <?php else: ?>
            <p class="ok">Obsluha: <b><?= $h($actor->person) ?></b> · <a href="auth/v1/staff">změnit</a></p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<div class="card" style="text-align:center">
    <video id="video" playsinline muted style="width:100%; max-height:50vh; background:#000; border-radius:4px"></video>
    <canvas id="canvas" hidden></canvas>
    <p><button id="start" type="button" class="big">Zapnout kameru</button></p>
    <div id="result" class="winner" style="font-size:20px"></div>
    <div id="prizes"></div>
    <p id="queue" class="muted"></p>
</div>
<div class="card">
    <h2>Kód ručně</h2>
    <form id="manual" class="row"><input type="text" id="manualCode" placeholder="kód ze vstupenky nebo číslo lístku z útržku" autocomplete="off"><button type="submit">Odeslat</button></form>
</div>
<?php if ($detail): ?>
<div class="card">
    <h2>Vyhledat návštěvníka (bez telefonu)</h2>
    <form id="search" class="row"><input type="search" id="q" placeholder="e-mail, jméno nebo přihlašovací jméno"><button type="submit" class="secondary">Hledat</button></form>
    <div id="found"></div>
</div>
<?php endif; ?>
<?php if ($historyLotteries): ?>
<div class="card">
    <h2>Historie vylosovaných</h2>
    <div class="row">
        <?php foreach ($historyLotteries as $l): ?>
            <a class="btn secondary" href="events/v1/lottery/<?= (int) $l['id'] ?>/history"><?= $h($l['name']) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<div class="card">
    <h2>Poslední skeny</h2>
    <table id="log"></table>
</div>
<script src="<?= $h($jsQrUrl) ?>"></script>
<script>
(function () {
    'use strict';
    var KIND = <?= json_encode($kindParam) ?>, QKEY = 'vp-ticket-scan-queue-' + <?= json_encode($actor->stationLogin . '-' . $actor->stationKind) ?>;
    var video = document.getElementById('video'), canvas = document.getElementById('canvas'), ctx = canvas.getContext('2d', {willReadFrequently: true});
    var resultEl = document.getElementById('result'), prizesEl = document.getElementById('prizes'), queueEl = document.getElementById('queue'), logEl = document.getElementById('log');
    var last = {code: '', at: 0}, detector = null, sending = false, audio = null, memQueue = [];

    function loadQueue() { try { return JSON.parse(localStorage.getItem(QKEY) || '[]'); } catch (e) { return memQueue; } }
    function saveQueue(q) { memQueue = q; try { localStorage.setItem(QKEY, JSON.stringify(q)); } catch (e) {} }
    function showQueue() {
        var q = loadQueue();
        queueEl.textContent = q.length ? ('Neodeslané skeny: ' + q.length + ' – odešlou se, až bude spojení.') : (navigator.onLine ? 'Online.' : 'Offline – skeny se ukládají.');
    }
    function params(o) { if (KIND) { o.kind = KIND; } return new URLSearchParams(o); }
    function beep(ok) {
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            var o = audio.createOscillator(), g = audio.createGain();
            o.frequency.value = ok ? 880 : 220; o.connect(g); g.connect(audio.destination); g.gain.value = 0.2;
            o.start(); o.stop(audio.currentTime + (ok ? 0.15 : 0.5));
        } catch (e) {}
        if (navigator.vibrate) { navigator.vibrate(ok ? 80 : [200, 100, 200]); }
    }
    function line(text, size, bold) { var d = document.createElement('div'); d.textContent = text; d.style.fontSize = size; d.style.fontWeight = bold ? 'bold' : 'normal'; return d; }
    function show(res) {
        var ok = !!res.ok;
        resultEl.style.color = ok ? '#1b7a2b' : '#b00020';
        resultEl.innerHTML = '';
        if (res.name) { resultEl.appendChild(line(res.name, '26px', true)); }
        if (res.login || res.email) { resultEl.appendChild(line([res.login, res.email].filter(Boolean).join(' · '), '16px', false)); }
        resultEl.appendChild(line(res.message || '', '18px', false));
        if (res.contactId) {   // B3: karta kontaktu na stánku
            var a = document.createElement('a');
            a.href = 'events/v1/stand/contact/' + res.contactId; a.className = 'btn';
            a.textContent = 'Karta kontaktu' + (res.contactNumber ? ' č. ' + res.contactNumber : '');
            a.style.display = 'inline-block'; a.style.marginTop = '8px';
            resultEl.appendChild(a);
        }
        showPrizes(res.prizes || null);
        var tr = document.createElement('tr'), t = new Date();
        [t.toLocaleTimeString('cs-CZ', {hour: '2-digit', minute: '2-digit'}), res.name || '', res.message || ''].forEach(function (v) {
            var td = document.createElement('td'); td.textContent = v; tr.appendChild(td);
        });
        tr.className = ok ? 'ok' : 'bad';
        logEl.insertBefore(tr, logEl.firstChild);
        while (logEl.rows.length > 15) { logEl.deleteRow(-1); }
        beep(ok);
    }
    function showPrizes(prizes) {
        prizesEl.innerHTML = '';
        if (!prizes) { return; }
        prizes.forEach(function (p) {
            var row = document.createElement('div'); row.className = 'row'; row.style.justifyContent = 'center';
            var s = document.createElement('span'); s.textContent = p.prize + ' (' + p.lottery + ')';
            var b = document.createElement('button'); b.type = 'button'; b.textContent = 'Předat výhru';
            b.addEventListener('click', function () {
                b.disabled = true;
                fetch('events/v1/scan/claim/' + p.winnerId, {method: 'POST', body: params({}), credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                    .then(function (r) { return r.json(); })
                    .then(function (res) { s.textContent = p.prize + ' – ' + res.message; beep(!!res.ok); if (!res.ok) { b.disabled = false; } else { b.remove(); } })
                    .catch(function () { s.textContent = p.prize + ' – bez spojení, zkuste znovu'; b.disabled = false; });
            });
            row.appendChild(s); row.appendChild(b); prizesEl.appendChild(row);
        });
    }
    function enqueue(text) {
        var q = loadQueue();
        q.push({text: text, scannedAt: String(Date.now())});
        saveQueue(q); showQueue(); flush();
    }
    function flush() {
        if (sending) { return; }
        var q = loadQueue();
        if (!q.length) { showQueue(); return; }
        sending = true;
        var item = q[0];
        fetch('events/v1/scan', {method: 'POST', body: params({code: item.text, scannedAt: item.scannedAt}), credentials: 'same-origin', headers: {'Accept': 'application/json'}})
            .then(function (r) { if (r.status === 401 || r.status === 403) { throw {auth: true}; } return r.json(); })
            .then(function (res) {
                saveQueue(loadQueue().slice(1));
                if (res.result === 'denied') { show(res); sending = false; showQueue(); return; }
                show(res); sending = false;
                if (res.contactId && !loadQueue().length) { window.location.href = 'events/v1/stand/contact/' + res.contactId; return; }   // B3
                flush();
            })
            .catch(function (e) {
                sending = false;
                if (e && e.auth) { show({ok: false, message: 'Nejste přihlášeni – přihlaste se a obnovte stránku.'}); }
                else { show({ok: false, message: 'Bez spojení – sken je uložen a odešle se později.'}); }
                showQueue();
            });
    }
    function onCode(text) {
        var now = Date.now();
        if (text === last.code && now - last.at < 4000) { return; }
        last = {code: text, at: now};
        enqueue(text);
    }
    function tick() {
        if (video.readyState === video.HAVE_ENOUGH_DATA) {
            if (detector) {
                detector.detect(video).then(function (codes) { if (codes.length) { onCode(codes[0].rawValue); } }).catch(function () {});
            } else if (window.jsQR) {
                var w = video.videoWidth, hh = video.videoHeight, scale = Math.min(1, 640 / Math.max(w, hh));
                canvas.width = Math.round(w * scale); canvas.height = Math.round(hh * scale);
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                var c = jsQR(img.data, img.width, img.height, {inversionAttempts: 'dontInvert'});
                if (c && c.data) { onCode(c.data); }
            }
        }
        setTimeout(tick, 250);
    }
    document.getElementById('start').addEventListener('click', function () {
        var btn = this;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { show({ok: false, message: 'Kamera není dostupná (je potřeba HTTPS a povolení kamery). Použijte ruční zadání.'}); return; }
        navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}, audio: false}).then(function (stream) {
            video.srcObject = stream; video.play(); btn.hidden = true;
            if ('BarcodeDetector' in window) { try { detector = new BarcodeDetector({formats: ['qr_code']}); } catch (e) { detector = null; } }
            tick();
        }).catch(function () { show({ok: false, message: 'Kameru se nepodařilo zapnout – povolte ji v prohlížeči.'}); });
    });
    document.getElementById('manual').addEventListener('submit', function (e) {
        e.preventDefault(); var v = document.getElementById('manualCode'); if (v.value.trim()) { last = {code: '', at: 0}; onCode(v.value.replace(/\s+/g, '').replace(/^Lístek(č\.)?/i, '')); v.value = ''; }
    });
    var search = document.getElementById('search');
    if (search) {
        search.addEventListener('submit', function (e) {
            e.preventDefault();
            var q = document.getElementById('q').value.trim(), found = document.getElementById('found');
            found.textContent = 'Hledám…';
            fetch('events/v1/scanner/search?' + params({q: q}).toString(), {credentials: 'same-origin'})
                .then(function (r) { return r.json(); })
                .then(function (list) {
                    found.innerHTML = '';
                    if (!list.length) { found.textContent = 'Nikdo nenalezen.'; return; }
                    list.forEach(function (v) {
                        var row = document.createElement('div'); row.className = 'row';
                        var s = document.createElement('span'); s.textContent = v.name + ' · ' + v.login + (v.email ? ' · ' + v.email : '');
                        var b = document.createElement('button'); b.type = 'button'; b.className = 'small'; b.textContent = 'Zaznamenat';
                        b.addEventListener('click', function () {
                            fetch('events/v1/scanner/manual', {method: 'POST', body: params({login: v.login}), credentials: 'same-origin', headers: {'Accept': 'application/json'}})
                                .then(function (r) { return r.json(); }).then(show)
                                .catch(function () { show({ok: false, message: 'Ruční záznam vyžaduje spojení.'}); });
                        });
                        row.appendChild(s); row.appendChild(b); found.appendChild(row);
                    });
                }).catch(function () { found.textContent = 'Hledání vyžaduje spojení.'; });
        });
    }
    window.addEventListener('online', flush);
    setInterval(flush, 10000);
    showQueue(); flush();
    var initial = <?= json_encode($code) ?>;
    if (initial) { onCode(initial); history.replaceState(null, '', location.pathname + (KIND ? '?kind=' + encodeURIComponent(KIND) : '')); }
})();
</script>
