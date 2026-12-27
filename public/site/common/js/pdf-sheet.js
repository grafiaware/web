/*
 * Společné části PDF skládaných v prohlížeči (jsPDF) na list A4: písmo TTF, vektorový QR, mřížka položek bez mezer
 * a řezové značky. Používají: lottery-paper-pdf.js (anketní lístky D1c), staff-cards-pdf.js (kartičky stanovišť B1).
 * Knihovny: public/assets/lib/jspdf-4.2.1.umd.min.js, qrcode-generator-2.0.4.js (načíst před tímto souborem).
 */
(function () {
    'use strict';

    var PT = 0.3528;            // 1 pt v mm
    var A4 = {w: 210, h: 297};  // na výšku
    var MARK = 6;               // délka řezové značky na okraji stránky (mm)
    var MARK_GAP = 2;           // mezera značky od položky, když mřížka nesahá k okraji stránky (mm)
    var CROSS = 3;              // rameno křížku mezi položkami (mm)

    function mm(pt) {
        return pt * PT;
    }

    function base64(buffer) {
        var bytes = new Uint8Array(buffer), s = '';
        for (var i = 0; i < bytes.length; i += 0x8000) {
            s += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
        }
        return btoa(s);
    }

    var fontCache = {};
    /** TTF jako base64 pro doc.addFileToVFS (jedno načtení na adresu). */
    function loadFont(url) {
        if (!fontCache[url]) {
            fontCache[url] = fetch(url, {credentials: 'same-origin'}).then(function (r) {
                if (!r.ok) {
                    throw new Error('Nepodařilo se načíst písmo (' + r.status + ').');
                }
                return r.arrayBuffer();
            }).then(base64);
        }
        return fontCache[url];
    }

    /** Písmo „LS“ (normal, bold) do dokumentu. fonts = {regular, bold} z loadFont. */
    function addFonts(doc, fonts) {
        doc.addFileToVFS('LS-Regular.ttf', fonts.regular);
        doc.addFont('LS-Regular.ttf', 'LS', 'normal');
        doc.addFileToVFS('LS-Bold.ttf', fonts.bold);
        doc.addFont('LS-Bold.ttf', 'LS', 'bold');
    }

    /** QR kód vektorově (obdélníky po řádcích). */
    function qr(doc, text, x, y, size) {
        var q = qrcode(0, 'M');
        q.addData(text);
        q.make();
        var n = q.getModuleCount(), m = size / n;
        doc.setFillColor(0);
        for (var r = 0; r < n; r++) {
            var c = 0;
            while (c < n) {
                if (q.isDark(r, c)) {
                    var start = c;
                    while (c < n && q.isDark(r, c)) {
                        c++;
                    }
                    doc.rect(x + start * m, y + r * m, (c - start) * m + 0.01, m + 0.01, 'F');   // přesah proti vlasovým mezerám
                } else {
                    c++;
                }
            }
        }
    }

    /**
     * Mřížka položek w × h mm bez mezer, na střed listu A4. cols, rows = nejvýš kolik se vejde (nebo zadané);
     * max = položek na stránku, ox, oy = levý horní roh mřížky.
     */
    function grid(w, h, cols, rows) {
        cols = cols || Math.floor(A4.w / w + 1e-9);
        rows = rows || Math.floor(A4.h / h + 1e-9);
        return {w: w, h: h, cols: cols, rows: rows, max: cols * rows,
            ox: (A4.w - cols * w) / 2, oy: (A4.h - rows * h) / 2};
    }

    /** Levý horní roh položky k (0 = vlevo nahoře, po řádcích). */
    function cell(g, k) {
        return {x: g.ox + (k % g.cols) * g.w, y: g.oy + Math.floor(k / g.cols) * g.h};
    }

    /**
     * Řezové značky stránky: čárky na okrajích listu v ose řezů a křížek v průsečíku vnitřních řezů.
     * Mřížka až k okraji listu (ox / oy = 0): jen vnitřní řezy, čárka MARK mm. Mřížka s okrajem: i vnější řezy,
     * čárka od okraje listu do MARK_GAP mm před položku. used = počet položek na stránce (značky a křížky jen u nich;
     * výchozí celá mřížka).
     */
    function cutMarks(doc, g, used) {
        used = used === undefined ? g.max : used;
        var usedRows = Math.ceil(used / g.cols);
        doc.setDrawColor(0);
        doc.setLineWidth(0.25);
        doc.setLineDashPattern([], 0);
        var markX = g.ox > 0 ? Math.max(g.ox - MARK_GAP, 1) : MARK;
        var markY = g.oy > 0 ? Math.max(g.oy - MARK_GAP, 1) : MARK;
        var usedCols = Math.min(used, g.cols);             // jen řezy obsazené části mřížky
        var c0 = g.ox > 0 ? 0 : 1, c1 = Math.min(g.ox > 0 ? g.cols : g.cols - 1, usedCols);
        var r0 = g.oy > 0 ? 0 : 1, r1 = Math.min(g.oy > 0 ? g.rows : g.rows - 1, usedRows);
        for (var c = c0; c <= c1; c++) {                    // svislé řezy: čárka nahoře a dole
            var x = g.ox + c * g.w;
            doc.line(x, 0, x, markY);
            doc.line(x, A4.h - markY, x, A4.h);
        }
        for (var r = r0; r <= r1; r++) {                    // vodorovné řezy: čárka vlevo a vpravo
            var y = g.oy + r * g.h;
            doc.line(0, y, markX, y);
            doc.line(A4.w - markX, y, A4.w, y);
            if (r === 0 || r >= usedRows) {
                continue;
            }
            for (var c2 = 1; c2 < g.cols; c2++) {           // křížek mezi položkami
                var cx = g.ox + c2 * g.w;
                doc.line(cx - CROSS, y, cx + CROSS, y);
                doc.line(cx, y - CROSS, cx, y + CROSS);
            }
        }
    }

    function plural(n, one, few, many) {
        return n + ' ' + (n === 1 ? one : (n >= 2 && n <= 4 ? few : many));
    }

    window.PdfSheet = {PT: PT, A4: A4, mm: mm, loadFont: loadFont, addFonts: addFonts, qr: qr,
        grid: grid, cell: cell, cutMarks: cutMarks, plural: plural};
})();
