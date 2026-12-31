/*
 * T3 (docs/vp/zadani/T3.md): tlačítko „Záznam testu“ – začátek a konec kroku, nápovědy, „nejde to“, poznámka
 * a chyby JS stránky se posílají do záznamu průchodu (POST events/v1/zaznam-testu/udalost). Vybraný krok
 * si pamatuje sessionStorage telefonu (podle id průchodu).
 */
(function () {
    'use strict';
    var root = document.getElementById('vp-test-record');
    if (!root) {
        return;
    }
    var endpoint = root.getAttribute('data-endpoint');
    var key = 'vpTestRecordStep' + root.getAttribute('data-run');
    var toggle = root.querySelector('.vp-test-record__toggle');
    var panel = root.querySelector('.vp-test-record__panel');
    var select = root.querySelector('select[name=step]');
    var text = root.querySelector('textarea[name=text]');
    var status = root.querySelector('.vp-test-record__status');
    var label = root.querySelector('.vp-test-record__label');
    var labels = {step_start: 'Začátek kroku', step_done: 'Hotovo', hint1: 'Nápověda 1', hint2: 'Nápověda 2',
        stuck: 'Nejde to', note: 'Poznámka'};

    function store(name, value) {
        try { sessionStorage.setItem(name, value); } catch (e) { /* soukromý režim */ }
    }
    function load(name) {
        try { return sessionStorage.getItem(name); } catch (e) { return null; }
    }
    function showStep() {
        label.textContent = select.value || label.textContent;
    }

    var saved = load(key);
    if (saved !== null && select.querySelector('option[value="' + saved.replace(/"/g, '') + '"]')) {
        select.value = saved;
    }
    showStep();

    function send(type, stepValue, message) {
        var body = new URLSearchParams();
        body.set('type', type);
        body.set('step', stepValue || '');
        body.set('text', message || '');
        body.set('path', location.pathname);
        return fetch(endpoint, {method: 'POST', body: body, credentials: 'same-origin', keepalive: true})
            .then(function (r) {
                if (!r.ok) {
                    throw new Error(String(r.status));
                }
            });
    }

    toggle.addEventListener('click', function () {
        var open = panel.hidden;
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    select.addEventListener('change', function () {
        store(key, select.value);
        showStep();
    });
    Array.prototype.forEach.call(root.querySelectorAll('button[data-type]'), function (button) {
        button.addEventListener('click', function () {
            var type = button.getAttribute('data-type');
            var stepValue = select.value;
            send(type, stepValue, text.value.trim()).then(function () {
                status.textContent = 'Zaznamenáno: ' + labels[type] + (stepValue ? ' (' + stepValue + ')' : '');
                text.value = '';
                if (type === 'step_done' && select.selectedIndex < select.options.length - 1) {
                    select.selectedIndex += 1;   // další krok
                    store(key, select.value);
                    showStep();
                }
                if (type === 'step_start' || type === 'step_done') {
                    panel.hidden = true;
                    toggle.setAttribute('aria-expanded', 'false');
                }
            }, function () {
                status.textContent = 'Nepodařilo se uložit – zkuste to znovu.';
            });
        });
    });
    // stejnou chybu jen jednou za načtení stránky (opakuje-li se při každé klávese, záznam by zaplavila)
    var sentErrors = {};
    window.addEventListener('error', function (e) {
        var text = (e.message || 'chyba') + (e.filename ? ' @ ' + e.filename.split('/').pop() + ':' + e.lineno : '');
        if (sentErrors[text]) {
            return;
        }
        sentErrors[text] = true;
        send('js_error', select.value, text).catch(function () {});
    });
})();
