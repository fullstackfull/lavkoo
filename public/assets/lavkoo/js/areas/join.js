/* A seller opens a shop: two steps on one road, a shop front that fills as it is written, and the request that is sent at the end of it. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const form = document.getElementById("seller-registration"), page = form.closest(".lk-join"), front = page.querySelector("[data-lk-front]"), trouble = form.querySelector("[data-lk-trouble]");
    const steps = [...form.querySelectorAll("[data-lk-step]")], places = [...form.querySelectorAll(".lk-join__way li")], words = document.getElementById("text-validate-translate").dataset;
    const { wrong, follow } = window.lk;
    let at = 0;

    /* ---- the road ---------------------------------------------------------------------------------------------------------------------------------------------- */
    const say = (text) => { trouble.hidden = !text; trouble.querySelector("p").textContent = text || ""; };
    const walk = (to, quiet) => {
        at = to;
        steps.forEach((step, place) => { step.hidden = place !== to; });
        places.forEach((place, number) => { place.classList.toggle("is-done", number < to); if (number === to) place.setAttribute("aria-current", "step"); else place.removeAttribute("aria-current"); });
        page.classList.toggle("is-writing", to > 0);
        if (quiet || !steps[to]) return;
        steps[to].querySelector("h2").focus({ preventScroll: true });
        form.scrollIntoView({ behavior: matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth", block: "start" });
    };
    const isWhole = (place) => {
        const fields = [...steps[place].querySelectorAll("input, textarea")];
        const lacking = fields.filter((field) => field.type !== "hidden" && !field.checkValidity());
        const phone = steps[place].querySelector("input[type='tel']");
        if (phone && phone.value && phone.classList.contains("is-invalid") && !lacking.includes(phone)) lacking.push(wrong(phone, form.dataset.lkAsks));
        if (lacking.length) lacking[0].focus();
        return !lacking.length;
    };
    const next = () => { if (isWhole(0)) walk(1); };
    form.querySelector(".proceed-to-next-btn").addEventListener("click", next);
    form.querySelector(".back-to-main-page").addEventListener("click", () => walk(0));
    form.querySelectorAll("[data-step]").forEach((stone) => stone.addEventListener("click", () => { if (Number(stone.dataset.step) > at) next(); else walk(Number(stone.dataset.step)); }));

    const password = form.querySelector("#password"), rule = password.closest(".lk-field").querySelector(".lk-field__hint").textContent;
    password.addEventListener("input", () => password.setCustomValidity(/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*\W)(?!.*\s).{8,}$/.test(password.value) || !password.value ? "" : rule));

    /* ---- the front ---------------------------------------------------------------------------------------------------------------------------------------------- */
    const light = follow(0, (value) => front.style.setProperty("--lit", value), { stiffness: 60 });
    const needed = [...form.querySelectorAll("[required]")].filter((field) => field.type !== "checkbox");
    const measure = () => light(needed.filter((field) => field.value.trim()).length / needed.length);
    const spots = { image: front.querySelector(".lk-front__door"), logo: front.querySelector(".lk-front__logo"), banner: front.querySelector(".lk-front__window") };
    const shows = (field) => {
        const place = field.closest(".lk-picture__place"), [file] = field.files, was = place.querySelector("img");
        if (was) { URL.revokeObjectURL(was.src); was.remove(); spots[field.name].querySelector("img[data-shown]").remove(); }
        place.classList.toggle("is-full", Boolean(file));
        spots[field.name].classList.toggle("is-full", Boolean(file));
        if (!file) return;
        const address = URL.createObjectURL(file);
        const picture = () => Object.assign(new Image(), { src: address, alt: "" });
        const shown = picture();
        shown.dataset.shown = "";
        place.append(picture());
        spots[field.name].append(shown);
    };
    const name = front.querySelector("[data-of='shop_name']");
    form.addEventListener("input", ({ target }) => { if (target.name === "shop_name") name.textContent = target.value.trim() || name.dataset.empty; measure(); });
    form.querySelectorAll("input[type='file']").forEach((field) => field.addEventListener("change", () => {
        const [file] = field.files, most = Number(field.dataset.maxSize);
        const isTooLarge = file && most && file.size > most * 1048576;
        if (isTooLarge) field.value = "";
        if (field.closest(".lk-picture")) shows(field); else {
            const place = field.closest(".lk-paper__place"), label = place.querySelector("bdi");
            label.textContent = field.files.length ? field.files[0].name : label.dataset.empty;
            place.classList.toggle("is-full", field.files.length > 0);
            place.querySelector("button").hidden = !field.files.length;
        }
        if (isTooLarge) wrong(field, field.dataset.validationErrorMsg || words.fileSizeLarger || words.required);
        measure();
    }));
    form.querySelector(".lk-paper__place button").addEventListener("click", () => { const paper = form.querySelector(".document_input"); paper.value = ""; paper.dispatchEvent(new Event("change", { bubbles: true })); paper.focus(); });

    /* ---- the request -------------------------------------------------------------------------------------------------------------------------------------------- */
    const send = async () => {
        const button = form.querySelector("#vendor-apply-submit");
        say("");
        button.disabled = true;
        button.classList.add("is-waiting");
        let answer = {}, status = 0;
        try {
            const response = await fetch(form.action, { method: "POST", body: new FormData(form), headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" } });
            status = response.status;
            answer = await response.json();
        } catch { /* the words below say that it did not arrive */ }
        button.disabled = false;
        button.classList.remove("is-waiting");
        if (answer.status === 1 && status === 200) return done();
        const errors = Array.isArray(answer.errors) ? answer.errors : Object.entries(answer.errors || {}).map(([code, [message]]) => ({ code, message }));
        const beside = [], rest = [];
        errors.forEach(({ error_code: named, code = named, message }) => { const field = [...form.elements].find((element) => element.name === String(code).split(".")[0]), shown = field && wrong(field, message); if (shown) beside.push(shown); else rest.push(message); });
        if (beside.length && steps[0].contains(beside[0])) walk(0);
        if (!beside.length || rest.length) { say({ 419: trouble.dataset.old, 429: trouble.dataset.many }[status] || [...rest, answer.error].filter(Boolean).join(" ") || words.somethingWentWrong); if (!beside.length) trouble.scrollIntoView({ block: "center" }); }
        if (beside.length) beside[0].focus();
    };
    const done = () => {
        const end = page.querySelector(".lk-join__done");
        end.querySelector("[data-lk-mail]").textContent = form.querySelector("#email").value;
        page.classList.add("is-sent");
        form.hidden = true;
        end.hidden = false;
        end.classList.add("show");
        light(1);
        end.querySelector("h2").focus({ preventScroll: true });
        scrollTo({ top: 0 });
    };
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (at === 0) return next();
        if (!isWhole(1)) return;
        const asks = document.getElementById("get-confirm-and-cancel-button-text").dataset;
        Swal.fire({ title: asks.sure, text: asks.message, type: "question", showCancelButton: true, cancelButtonText: asks.cancel, confirmButtonText: asks.confirm, reverseButtons: true }).then(({ value }) => { if (value) send(); });
    });

    walk(0, true);
    measure();
});
