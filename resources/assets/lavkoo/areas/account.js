// The rooms of an account.
(function () {
    "use strict";
    var lk = window.lk;
    var all = function (sel, at) { return Array.prototype.slice.call((at || document).querySelectorAll(sel)); };

    // A window the page came back for: what was typed in it was not taken.
    all("dialog[data-lk-now]").forEach(function (window) { lk.open(window.id); });

    // Two days as one range, the way the ledger of the wallet and of the points asks for it (d/m/Y - d/m/Y).
    all("[data-lk-days]").forEach(function (part) {
        var days = all('input[type="date"]', part), range = part.querySelector('[name="transaction_range"]'), chips = all("[data-days]", part);
        var written = function (day) { return day.split("-").reverse().join("/"); };
        var keep = function () {
            var from = days[0].value || days[1].value, until = days[1].value || from;
            range.value = from ? written(from) + " - " + written(until) : "";
            chips.forEach(function (chip) { chip.setAttribute("aria-pressed", String(!!from && chip.dataset.days === from + "/" + until)); });
        };
        part.addEventListener("change", keep);
        chips.forEach(function (chip) {
            chip.addEventListener("click", function () {
                var pair = chip.getAttribute("aria-pressed") === "true" ? ["", ""] : chip.dataset.days.split("/");
                days.forEach(function (day, at) { day.value = pair[at]; });
                keep();
            });
        });
        keep();
    });

    // What the points one is typing are worth, asked where the shop reckons it.
    all("[data-lk-worth]").forEach(function (form) {
        var many = form.elements.point, says = form.querySelector("[data-lk-worth-now]"), wait, last;
        var ask = function () {
            var typed = last = many.value;
            $.get(form.dataset.lkWorth, { amount: typed }).done(function (worth) { if (typed === last) { says.textContent = worth; } });
        };
        many.addEventListener("input", function () { clearTimeout(wait); wait = setTimeout(ask, 250); });
        all("[data-points]", form).forEach(function (chip) {
            chip.addEventListener("click", function () { many.value = chip.dataset.points; many.dispatchEvent(new Event("input", { bubbles: true })); });
        });
        ask();
    });
})();
