/* A form of the shop says what is wrong beside the field it is about, in the words of the shop: for every part of a page marked data-lk-asks. */
document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const words = document.getElementById("text-validate-translate").dataset;

    /* ---- what is wrong --------------------------------------------------------------------------------------------------------------------------------------- */
    const quiet = (frame) => {
        frame.querySelectorAll(":scope > .lk-field__wrong").forEach((said) => said.remove());
        frame.querySelectorAll("[aria-invalid]").forEach((field) => field.removeAttribute("aria-invalid"));
    };
    const wrong = (field, text) => {
        const frame = field.closest(".lk-field"), shown = field.type === "hidden" ? frame && frame.querySelector("input:not([type='hidden'])") : field;
        if (!frame) return false;
        quiet(frame);
        const said = Object.assign(document.createElement("span"), { className: "lk-field__wrong", id: `wrong-${field.name || field.id}`.replace(/\W+/g, "-"), textContent: text });
        said.setAttribute("role", "alert");
        frame.append(said);
        shown.setAttribute("aria-invalid", "true");
        shown.setAttribute("aria-describedby", said.id);
        return shown;
    };
    const lacks = (field) => {
        if (field.validity.valueMissing) return words.required;
        if (field.validity.customError) return field.validationMessage;
        return field.type === "email" && field.validity.typeMismatch ? words.validEmail : field.validationMessage;
    };
    window.lk = Object.assign(window.lk || {}, { wrong });

    document.querySelectorAll("[data-lk-asks]").forEach((page) => {
        page.addEventListener("input", ({ target }) => { const frame = target.closest(".lk-field"); if (frame) quiet(frame); });
        /* What is said on leaving a field waits a moment: it moves what lies beneath, and the button that is being pressed must still be there when the finger comes up. */
        const later = (does) => setTimeout(does, 260);
        page.addEventListener("focusout", ({ target }) => { if (target.type === "tel") later(() => { if (target.value && target.classList.contains("is-invalid")) wrong(target, page.dataset.lkAsks); }); });

        /* A password is shown and hidden, and its second writing is compared with the first. */
        page.querySelectorAll(".lk-door__eye").forEach((eye) => eye.addEventListener("click", () => {
            const field = eye.closest(".lk-field__box").querySelector("input"), shows = field.type === "password";
            field.type = shows ? "text" : "password";
            eye.setAttribute("aria-pressed", shows);
            eye.setAttribute("aria-label", shows ? eye.dataset.hide : eye.dataset.show);
        }));

        const chosen = page.querySelector("input[name='password']"), again = page.querySelector("input[name='con_password'], input[name='confirm_password']");
        if (again) {
            const compare = () => again.setCustomValidity(again.value && again.value !== chosen.value ? words.passwordsDoNotMatch : "");
            [chosen, again].forEach((field) => field.addEventListener("input", compare));
            again.addEventListener("change", () => later(() => { if (again.validity.customError) wrong(again, again.validationMessage); }));
        }

        let told = false;
        page.addEventListener("invalid", (event) => {
            const field = event.target;
            if (!field.closest(".lk-field")) return;
            event.preventDefault();
            const shown = wrong(field, lacks(field));
            if (!told) { told = true; shown.focus(); setTimeout(() => { told = false; }); }
        }, true);
    });
});
