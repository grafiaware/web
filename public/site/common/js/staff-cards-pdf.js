/*
 * B1 (#234): kartičky stanovišť k tisku – PDF v prohlížeči (jsPDF), vizitky 85 × 55 mm bez mezer na A4 s řezovými
 * značkami (stejné řešení jako anketní lístky, společný kód pdf-sheet.js). Stránka: Auth …/Pages/Staff/cards.php,
 * formulář #staff-cards-pdf (data-cards = JSON [{name, kind, url}], data-font-regular, data-font-bold).
 * Počet kartiček na stránce: každá kartička (stanoviště) má vlastní stránku s požadovaným počtem kopií.
 * Tisk se skutečnou velikostí (100 %), ne „Přizpůsobit“ – okraj listu kolem mřížky je dost široký pro každou tiskárnu.
 */
(function () {
    'use strict';

    var S = window.PdfSheet;
    var CARD = {w: 85, h: 55, pad: 4, qr: 40, gap: 3};
    var LH = 1.2;
    var NOTE = 'Naskenujte fotoaparátem telefonu a klepněte na „Přihlásit“. Při ztrátě ihned hlaste organizátorovi.';

    var sheet = S.grid(CARD.w, CARD.h);   // 2 × 5 = 10 na A4

    function textBlock(doc, parts, w) {
        return parts.map(function (p) {
            doc.setFont('LS', p.bold ? 'bold' : 'normal');
            doc.setFontSize(p.size);
            var lines = doc.splitTextToSize(p.text, w);
            return {p: p, lines: lines, h: lines.length * S.mm(p.size) * LH};
        });
    }

    function card(doc, c, x, y) {
        var qy = y + (CARD.h - CARD.qr) / 2;
        S.qr(doc, c.url, x + CARD.pad, qy, CARD.qr);
        var tx = x + CARD.pad + CARD.qr + CARD.gap, tw = x + CARD.w - CARD.pad - tx;
        var blocks = textBlock(doc, [
            {text: c.name, size: 13, bold: true, after: 2},
            {text: c.kind, size: 9, color: 85, after: 3},
            {text: NOTE, size: 7.5, color: 85, after: 0}
        ], tw);
        var total = blocks.reduce(function (s, b) { return s + b.h + b.p.after; }, 0);
        var ty = y + Math.max(CARD.pad, (CARD.h - total) / 2);
        blocks.forEach(function (b) {
            doc.setFont('LS', b.p.bold ? 'bold' : 'normal');
            doc.setFontSize(b.p.size);
            doc.setTextColor(b.p.color || 0);
            doc.text(b.lines, tx, ty, {baseline: 'top', lineHeightFactor: LH});
            ty += b.h + b.p.after;
        });
        doc.setTextColor(0);
    }

    /** Dokument: každá kartička na vlastní stránce perPage krát. */
    function build(cards, perPage, fonts) {
        var doc = new jspdf.jsPDF({unit: 'mm', format: 'a4', orientation: 'portrait', compress: true});
        doc.setProperties({title: 'Kartičky stanovišť', creator: 'Obsluha veletrhu (B1)'});
        S.addFonts(doc, fonts);
        cards.forEach(function (c, i) {
            if (i > 0) {
                doc.addPage('a4', 'portrait');
            }
            S.cutMarks(doc, sheet, perPage);
            for (var k = 0; k < perPage; k++) {
                var pos = S.cell(sheet, k);
                card(doc, c, pos.x, pos.y);
            }
        });
        return doc;
    }

    function init(form) {
        var cards = JSON.parse(form.dataset.cards || '[]');
        var input = form.querySelector('[name=per]');
        var status = form.querySelector('[data-pdf-status]');
        input.max = String(sheet.max);
        form.querySelector('[data-pdf-max]').textContent = String(sheet.max);
        var fontsReady = Promise.all([S.loadFont(form.dataset.fontRegular), S.loadFont(form.dataset.fontBold)])
            .then(function (f) { return {regular: f[0], bold: f[1]}; });
        var fonts = null;
        fontsReady.then(function (f) { fonts = f; }, function (e) { say(e.message || String(e), true); });

        function say(text, bad) {
            status.textContent = text;
            status.className = bad ? 'bad' : 'muted';
        }

        function perPage() {
            var n = parseInt(input.value, 10);
            if (!(n >= 1 && n <= sheet.max)) {
                n = Math.min(Math.max(n || 1, 1), sheet.max);
                input.value = String(n);
            }
            return n;
        }

        function run(print) {
            if (!window.jspdf || !window.qrcode) {
                say('Knihovny pro PDF se nenačetly. Obnovte stránku.', true);
                return;
            }
            if (!fonts) {
                say('Načítám písmo, zkuste to za okamžik znovu.');
                return;
            }
            var n = perPage();
            var doc = build(cards, n, fonts);
            var done = S.plural(cards.length, 'stránka', 'stránky', 'stránek') + ' A4, na každé ' + S.plural(n, 'kartička', 'kartičky', 'kartiček') + '.';
            if (print) {
                doc.autoPrint();
                // okno se otevře hned v obsluze kliknutí (blokovač oken); nepovede-li se, PDF se uloží
                var w = window.open(doc.output('bloburl'), '_blank');
                if (w) {
                    say('PDF otevřeno k tisku: ' + done + ' Tiskněte ve skutečné velikosti (100 %) a řežte podle značek.');
                    return;
                }
            }
            doc.save('karticky-stanovist.pdf');
            say('PDF uloženo: ' + done + ' Tiskněte ve skutečné velikosti (100 %) a řežte podle značek.');
        }

        form.querySelector('[data-pdf-print]').addEventListener('click', function () { run(true); });
        form.querySelector('[data-pdf-save]').addEventListener('click', function () { run(false); });
    }

    window.StaffCardsPdf = {build: build, sheet: sheet};

    var form = document.getElementById('staff-cards-pdf');
    if (form) {
        init(form);
    }
})();
