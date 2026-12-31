/* Passing a page on: the sheet of the phone where the browser has one. Everywhere else its button is not drawn, and the link is copied. */
(function () {
    "use strict";
    if (!navigator.share) return;
    document.documentElement.classList.add("can-send");
    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-lk-send]");
        if (!button) return;
        navigator.share({ title: document.title, url: button.dataset.lkSend }).catch((why) => {
            if (why.name !== "AbortError") button.closest(".lk-window")?.querySelector(".lk-share__link button")?.click();
        });
    });
})();
