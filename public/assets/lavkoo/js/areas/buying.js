// How the basket is brought, where the shop leaves that to the customer. It is asked for once the page is open and kept at every change.
(function () {
    "use strict";
    document.querySelectorAll("[data-lk-brought]").forEach(function (place) {
        var said = { "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": document.querySelector('meta[name="_token"]').content };
        var show = function () {
            return fetch(place.dataset.lkBrought, { method: "POST", headers: said }).then(function (answer) { return answer.ok ? answer.text() : ""; }).then(function (html) {
                place.innerHTML = html;
                place.hidden = html.trim() === "";
                place.querySelectorAll("form").forEach(timeOf);
            }).catch(function () { place.hidden = true; });
        };
        var timeOf = function (form) {
            var time = form.querySelector(".lk-brought__time");
            if (time) { time.hidden = form.elements.way.value === "0"; }
        };
        var kept = Promise.resolve();
        place.addEventListener("submit", function (event) { event.preventDefault(); });
        place.addEventListener("change", function (event) {
            var form = event.target.closest("form");
            timeOf(form);
            var body = new FormData(form);
            // One after the other, so the last one chosen is the one that stays.
            kept = kept.then(function () {
                return fetch(place.dataset.choose, { method: "POST", headers: said, body: body }).then(function (answer) {
                    if (!answer.ok) { throw new Error(String(answer.status)); }
                });
            }).catch(function () { toastr.error(place.dataset.gone); return show(); });
        });
        show();
    });
})();
