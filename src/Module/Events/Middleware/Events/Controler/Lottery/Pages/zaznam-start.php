<?php
/** T3 (docs/vp/zadani/T3.md): zahájení / ukončení záznamu průchodu testu na telefonu testera. */
/** @var array|null $run otevřený průchod z cookie */
/** @var array<string, array> $scenarios */
/** @var list<string> $devices */
/** @var string $tester naposledy použitý kód testera */
/** @var bool $isAdmin */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
?>
<?php if ($run !== null): ?>
<div class="card">
    <h1>Záznam běží</h1>
    <p>Tester <b><?= $h($run['tester']) ?></b> · scénář <b><?= $h($run['scenario']) ?></b> · telefon: <b><?= $h($run['device']) ?></b>
        · od <?= $h(substr((string) $run['started'], 11, 5)) ?></p>
    <p class="muted">Kroky označujte tlačítkem vlevo dole na každé stránce webu: vyberte krok, „Začínám krok“, a když je hotovo, „Hotovo“.
        Když nevíte jak dál, podívejte se do nápovědy ve scénáři a klepněte na „Nápověda 1“ (nebo 2). Web sám zaznamená, kudy procházíte.</p>
    <p><a class="btn" href="">Pokračovat na web</a></p>
    <form method="POST" action="events/v1/zaznam-testu/stop">
        <button type="submit" class="secondary">Ukončit záznam</button>
    </form>
</div>
<?php else: ?>
<div class="card">
    <h1>Zahájit záznam testu</h1>
    <p class="muted">Na každém telefonu zahajte záznam zvlášť (každý telefon hraje jednu roli). Záznam neukládá hesla ani obsah formulářů,
        jen které stránky otevíráte a kdy, a co označíte tlačítkem.</p>
    <form method="POST" action="events/v1/zaznam-testu/start" onsubmit="this.elements.screen.value = window.screen.width + '×' + window.screen.height;
            document.cookie = 'vp_test_tester=' + encodeURIComponent(this.elements.tester.value.trim()) + '; Path=/; Max-Age=5184000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');">
        <label for="zt-tester">Váš kód testera</label>
        <input type="text" id="zt-tester" name="tester" maxlength="30" required value="<?= $h($tester) ?>" placeholder="např. T1">
        <label for="zt-scenario">Scénář</label>
        <select id="zt-scenario" name="scenario" required>
            <option value="">– vyberte –</option>
            <?php foreach ($scenarios as $code => $s): ?>
                <option value="<?= $h($code) ?>"><?= $h($code . ' – ' . ($s['title'] ?? '')) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="zt-device">Co na tomto telefonu hrajete</label>
        <select id="zt-device" name="device" required>
            <option value="">– vyberte –</option>
            <?php foreach ($devices as $d): ?>
                <option value="<?= $h($d) ?>"><?= $h($d) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="hidden" name="screen" value="">
        <p><button type="submit">Zahájit záznam</button></p>
    </form>
</div>
<?php endif; ?>
<?php if ($isAdmin): ?>
<div class="card"><a href="events/v1/zaznam-testu/prehled">Přehled záznamů testu</a></div>
<?php endif; ?>
