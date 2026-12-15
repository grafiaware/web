/**
 * title.js je samostatný skript: titulek položky menu posílá vlastním POST a z odpovědi čte JSON (pole message).
 * Inline editace titulku (contenteditable).
 * Závislost na DriverRendererEditable: <p> uvnitř <div> s atributy data-red-item-title-uri a data-original-title.
 */

function restoreItemState(targetElement) {
    targetElement.innerHTML = targetElement.getAttribute('data-original-title');
    targetElement.blur();
}

function acceptedElement(targetElement) {
    return targetElement.nodeName === 'P' && targetElement.parentNode.nodeName === 'DIV';
}

function sendOnEnter(event) {
    var escPressed = event.which === 27,
        nlPressed = event.which === 13,
        targetElement = event.target,
        url;

    if (acceptedElement(targetElement)) {
        if (escPressed) {
            restoreItemState(targetElement);
        } else if (nlPressed) {
            url = targetElement.getAttribute('data-red-item-title-uri');

            if (!targetElement.innerText || !targetElement.innerText.trim()) {
                restoreItemState(targetElement);
                alert(`Nelze odeslat titulek, titulek je prázdný nebo obsahuje jen mezery nebo neviditelné znaky.`);
            } else {
                const formData = new FormData();
                formData.append("title", targetElement.textContent);
                formData.append("original-title", targetElement.getAttribute('data-original-title'));

                fetch(url, {
                    method: "POST",
                    cache: "no-cache",
                    credentials: "same-origin",
                    body: formData
                })
                .then(response => response.text().then(text => ({ ok: response.ok, status: response.status, text })))
                .then(({ ok, status, text }) => {
                    if (!ok) {
                        throw new Error(`HTTP ${status}`);
                    }
                    let data;
                    try {
                        data = JSON.parse(text);
                    } catch (e) {
                        console.error(text);
                        throw new Error(e.message);
                    }
                    if (!data || typeof data.message !== 'string') {
                        console.error(text);
                        throw new Error('Odpověď neobsahuje pole message.');
                    }
                    console.log(`title: Set title by ${url}.`);
                    alert("Provedeno: " + data.message);
                })
                .catch(e => {
                    const report = `title: There has been a problem with fetch post to ${url}. Reason: ${e.message}`;
                    console.error(report);
                    alert(report);
                });

                targetElement.blur();
                event.preventDefault();
                event.stopPropagation();
            }
        }
    }
}

export function initTitleEditing() {
    document.addEventListener("keydown", sendOnEnter, true);
}

initTitleEditing();
