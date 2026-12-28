// A talk with a shop, a courier or the help.
(function () {
    "use strict";
    var all = function (sel, at) { return Array.prototype.slice.call((at || document).querySelectorAll(sel)); };

    // Files one adds to a letter: they gather in the field itself, one after the other, and each can be taken out again.
    all("[data-lk-picks]").forEach(function (picks) {
        var form = picks.closest("form"), fields = all('input[type="file"]', form);
        var kept = new Map(fields.map(function (field) { return [field, []]; }));
        var draw = function () {
            all("img", picks).forEach(function (picture) { URL.revokeObjectURL(picture.src); });
            picks.replaceChildren();
            kept.forEach(function (files, field) {
                var carried = new DataTransfer();
                files.forEach(function (file) {
                    carried.items.add(file);
                    var pick = document.createElement("li"), name = document.createElement("span"), away = document.createElement("button");
                    if (file.type.indexOf("image/") === 0) {
                        pick.append(Object.assign(document.createElement("img"), { src: URL.createObjectURL(file), alt: "" }));
                    }
                    name.textContent = file.name;
                    away.type = "button";
                    away.setAttribute("aria-label", picks.dataset.wordRemove + " " + file.name);
                    away.addEventListener("click", function () { kept.set(field, kept.get(field).filter(function (one) { return one !== file; })); draw(); });
                    pick.append(name, away);
                    picks.append(pick);
                });
                field.files = carried.files;
            });
        };
        fields.forEach(function (field) {
            field.addEventListener("change", function () {
                var largest = Number(field.dataset.largest) * 1048576;
                var fits = Array.prototype.filter.call(field.files, function (file) {
                    if (file.size > largest) { toastr.error(file.name + ": " + picks.dataset.tooLarge); }
                    return file.size <= largest;
                });
                kept.set(field, kept.get(field).concat(fits));
                draw();
                if (fits.length && field.closest("dialog") && !field.closest("dialog").contains(picks)) { window.lk.shut(field.closest("dialog").id); }
            });
        });
        form.addEventListener("reset", function () { fields.forEach(function (field) { kept.set(field, []); }); draw(); });
    });

    // A talk stands at its last word, also when another one is put in its place.
    all("[data-lk-talk]").forEach(function (talk) {
        var down = function () { talk.scrollTop = talk.scrollHeight; };
        new MutationObserver(down).observe(talk, { childList: true });
        new ResizeObserver(down).observe(talk);
        talk.addEventListener("load", down, true);
        down();
    });

    // All pictures and films of one letter as one archive. The library is asked for only then.
    document.addEventListener("click", function (event) {
        var button = event.target.closest(".zip-download");
        if (!button) { return; }
        var addresses = all(".zip-images img, .zip-images source, .zip-images video[src]", button.closest(".zip-wrapper")).map(function (piece) { return piece.src; });
        var failed = function () { window.lk.say(window.inTheirWords("An unexpected error occurred. Please try again."), { kind: "wrong" }); };
        window.lk.waits(button);
        (window.JSZip ? Promise.resolve() : new Promise(function (done, failed) {
            var script = document.createElement("script");
            script.onload = done; script.onerror = failed; script.src = button.dataset.archive;
            document.head.append(script);
        })).then(function () {
            var archive = new window.JSZip(), missing = 0;
            return Promise.all(addresses.map(function (address) {
                return fetch(address).then(function (answer) { return answer.ok ? answer.blob() : null; }).then(function (file) {
                    if (file) { archive.file(decodeURIComponent(address.split("/").pop().split("?")[0]), file); } else { missing += 1; }
                });
            })).then(function () {
                // What arrived is handed over, and that something is missing from it is said.
                if (missing) { failed(); }
                if (missing && missing === addresses.length) { return null; }
                return archive.generateAsync({ type: "blob" });
            });
        }).then(function (file) {
            if (!file) { return; }
            var way = document.createElement("a");
            way.href = URL.createObjectURL(file); way.download = "LAVKOO.zip"; way.click();
            setTimeout(function () { URL.revokeObjectURL(way.href); }, 4000);
        }).catch(failed).finally(function () { window.lk.waits(button, false); });
    });

    // The pictures of a letter, large: the one that was pressed first, the others beside it.
    document.addEventListener("click", function (event) {
        var pressed = event.target.closest("[data-lk-at]"), way = event.target.closest("[data-lk-reel]");
        var reel = pressed ? document.querySelector("#" + pressed.dataset.lkOpen + " .lk-reel") : way && way.closest("dialog").querySelector(".lk-reel");
        if (!reel) { return; }
        var now = Math.round(Math.abs(reel.scrollLeft) / reel.clientWidth) || 0;
        var to = pressed ? Number(pressed.dataset.lkAt) : now + Number(way.dataset.lkReel);
        requestAnimationFrame(function () {
            var one = reel.children[Math.max(0, Math.min(reel.children.length - 1, to))];
            one.scrollIntoView({ behavior: pressed || window.lk.still() ? "instant" : "smooth", block: "nearest", inline: "center" });
        });
    });
    document.addEventListener("close", function (event) { all("video", event.target).forEach(function (film) { film.pause(); }); }, true);

    // The one window that asks before a ticket goes: it learns which one from the button that opened it.
    all('[data-lk-open="delete-ticket"]').forEach(function (button) {
        button.addEventListener("click", function () { document.getElementById("delete-ticket-link").href = button.dataset.link; });
    });

    // The smiles open over their own button, inside the page.
    var smile = document.getElementById("trigger");
    if (smile) {
        smile.addEventListener("click", function () {
            var at = smile.getBoundingClientRect(), wide = Math.min(377, innerWidth - 14), look = document.documentElement.style;
            look.setProperty("--lk-smiles-up", innerHeight - at.top + 12 + "px");
            setTimeout(function () { all(".picmo__closeButton").forEach(function (shut) { shut.setAttribute("aria-label", smile.dataset.wordClose); }); }, 400);
            look.setProperty("--lk-smiles-at", Math.max(7, Math.min(at.left + at.width / 2 - wide / 2, innerWidth - wide - 7)) + "px");
        }, true);
    }
})();
