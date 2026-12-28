/* The doors of the shop: the gate opens as far as the page is written, a code finds its places, and what is wrong is said beside the field it is about. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const { wrong } = window.lk;
    const seen = (field) => field.offsetParent !== null || field.type === "hidden";

    document.querySelectorAll("[data-lk-door]").forEach((door) => {
        const gate = door.querySelector(".lk-gate"), trouble = door.querySelector("[data-lk-trouble]");
        const open = window.lk ? window.lk.follow(0, (value) => gate && gate.style.setProperty("--open", value), { stiffness: 70 }) : () => {};
        const say = (text) => { trouble.hidden = !text; trouble.querySelector("p").textContent = text || ""; };

        /* ---- how much is written ------------------------------------------------------------------------------------------------------------------------------ */
        const asked = () => [...door.querySelectorAll("input[required], input[type='tel'], .otp-field")].filter((field) => field.type !== "hidden" && field.type !== "checkbox" && seen(field));
        const isWritten = (field) => field.value.trim() !== "" && (field.type !== "tel" || field.value.replace(/\D/g, "").length > 6);
        const measure = () => {
            if ("lkOpen" in door.dataset) return open(1);
            const fields = asked();
            if (fields.length) open(fields.filter(isWritten).length / fields.length);
        };
        door.addEventListener("input", measure);
        door.addEventListener("click", ({ target }) => { if (target.closest(".otp-login-btn, .manual-login-btn")) { say(""); setTimeout(measure); } });
        setTimeout(measure, 350);

        /* A code asked for anew changes where its form goes; what is confirmed goes to the place for confirming. */
        door.querySelectorAll("form[data-verify]").forEach((form) => form.addEventListener("submit", ({ submitter }) => { if (submitter) form.action = form.dataset.verify; }));

        /* ---- what the shop answers ----------------------------------------------------------------------------------------------------------------------- */
        door.addEventListener("lk:answer", (event) => {
            const answer = event.detail, mistakes = Array.isArray(answer.errors) ? answer.errors : [];
            say("");
            if (answer.redirect_url || answer.redirectRoute) open(1);
            if (answer.redirect_url || answer.redirectRoute || answer.reload || answer.status === "success" || answer.status === 1) return;
            const rest = mistakes.filter(({ code, error_code: name = code, message }) => {
                const field = [...event.target.elements].find((element) => element.name === String(name).split(".")[0]);
                return !(field && wrong(field, message));
            }).map(({ message }) => message);
            const text = { 419: trouble.dataset.old, 429: trouble.dataset.many }[answer.http] || [...rest, answer.error, mistakes.length ? null : answer.message].filter(Boolean).join(" ");
            if (!mistakes.length && !text) return;
            event.preventDefault();
            say(text);
            open(.08);
            const first = door.querySelector("[aria-invalid='true']");
            if (first) first.focus(); else trouble.scrollIntoView({ block: "nearest" });
        });

        /* ---- a code in its places --------------------------------------------------------------------------------------------------------------------------------- */
        const places = [...door.querySelectorAll(".otp-form .otp-field")], whole = door.querySelector(".otp-form .otp-value");
        if (!places.length) return;
        const digits = (text) => text.replace(/[\u0660-\u0669]/g, (sign) => sign.charCodeAt(0) - 0x660).replace(/\D/g, "");
        const gather = () => {
            places.forEach((place) => place.classList.toggle("is-written", place.value !== ""));
            whole.value = places.map((place) => place.value).join("");
            measure();
        };
        const spread = (from, text) => {
            [...digits(text)].slice(0, places.length - from).forEach((digit, at) => { places[from + at].value = digit; });
            const next = places.find((place) => place.value === "") || places[places.length - 1];
            next.focus();
            gather();
        };
        places.forEach((place, at) => {
            place.addEventListener("input", () => {
                const written = digits(place.value);
                place.value = "";
                if (written.length > 1 && at === 0) return spread(0, written);
                place.value = written.slice(-1);
                if (place.value && places[at + 1]) places[at + 1].focus();
                gather();
            });
            place.addEventListener("focus", () => place.select());
            place.addEventListener("keydown", (event) => {
                const steps = { Backspace: place.value === "" ? -1 : 0, ArrowLeft: -1, ArrowRight: 1 }[event.key];
                if (!steps || !places[at + steps]) return;
                event.preventDefault();
                if (event.key === "Backspace") { places[at + steps].value = ""; gather(); }
                places[at + steps].focus();
            });
            place.addEventListener("paste", (event) => { event.preventDefault(); spread(0, event.clipboardData.getData("text")); });
        });
        if (matchMedia("(hover: hover)").matches) places[0].focus();
    });
});
