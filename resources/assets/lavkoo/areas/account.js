// The rooms of an account.
(function () {
    "use strict";
    var all = function (sel, at) { return Array.prototype.slice.call((at || document).querySelectorAll(sel)); };

    // A window the page came back for: what was typed in it was not taken.
    window.addEventListener("load", function () { all("dialog[data-lk-now]").forEach(function (one) { window.lk.open(one.id); }); });

    // Two days as one range, the way the ledger of the wallet and of the points asks for it (d/m/Y - d/m/Y).
    all("[data-lk-days]").forEach(function (part) {
        var days = all('input[type="date"]', part), range = part.querySelector('[name="transaction_range"]'), chips = all("[data-days]", part);
        var written = function (day) { return day.split("-").reverse().join("/"); };
        var keep = function () {
            var from = days[0].value || days[1].value, until = days[1].value || from;
            faces.forEach(function (tell) { tell(); });
            range.value = from ? written(from) + " - " + written(until) : "";
            chips.forEach(function (chip) { chip.setAttribute("aria-pressed", String(!!from && chip.dataset.days === from + "/" + until)); });
        };
        // A browser writes a day in its own language; the reader reads theirs, with the months as their country names them.
        var said = new Intl.DateTimeFormat((document.documentElement.dataset.dates || document.documentElement.lang) + "-u-nu-latn-ca-gregory", { day: "numeric", month: "short", year: "numeric" });
        var faces = days.map(function (day) {
            var holder = day.parentElement, face = holder.querySelector("span");
            holder.dataset.said = "";
            day.addEventListener("click", function () { if (day.showPicker) { day.showPicker(); } });
            day.addEventListener("keydown", function (event) { if (/^[0-9]$|^Arrow|^Backspace$|^Delete$/.test(event.key)) { holder.classList.add("is-typing"); } });
            day.addEventListener("blur", function () { holder.classList.remove("is-typing"); });
            return function () {
                holder.classList.toggle("is-empty", !day.value);
                face.textContent = day.value ? said.format(new Date(day.value + "T00:00")) : day.dataset.none;
            };
        });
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
            $.get(form.dataset.lkWorth, { amount: typed }).done(function (worth) { if (typed === last) { says.textContent = worth; } })
                .fail(function () { if (typed === last) { says.textContent = "—"; } });
        };
        many.addEventListener("input", function () { clearTimeout(wait); wait = setTimeout(ask, 250); });
        all("[data-points]", form).forEach(function (chip) {
            chip.addEventListener("click", function () { many.value = chip.dataset.points; many.dispatchEvent(new Event("input", { bubbles: true })); });
        });
        ask();
    });

    // The shelf of what one keeps: a heart that goes out, or a product taken away, leaves the shelf; the last one leaves the way to fill it again.
    var shelf = document.querySelector("[data-lk-shelf]");
    if (shelf) {
        var leaves = function (id) {
            var one = shelf.querySelector("#row_id" + id);
            if (!one) { return; }
            one.classList.add("is-leaving");
            setTimeout(function () {
                one.remove();
                all(".lk-page-head__text").forEach(function (said) { said.remove(); });
                if (shelf.querySelector(".lk-keepsakes > div")) { return; }
                if (shelf.querySelector(".lk-pager")) { location.href = shelf.dataset.all + "?page=" + Math.max(1, Number(shelf.dataset.page) - 1); return; }
                shelf.querySelector("[data-lk-shelf-empty]").classList.remove("d-none");
                all(".lk-page-head__end").forEach(function (said) { said.remove(); });
            }, 280);
        };
        $(document).ajaxSuccess(function (event, request, settings, answer) {
            var id = new URLSearchParams(settings.data || "");
            if (settings.url === $("#route-store-wishlist").data("url") && answer.value === 2) { leaves(id.get("product_id")); }
            if (settings.url === $("#route-delete-wishlist").data("url")) { leaves(id.get("id")); }
        });
    }
})();
