"use strict";

// How many pieces go back decides what comes back for them: every number carries its own sum, written by the shop.
document.addEventListener("change", (event) => {
    const many = event.target.closest("[data-lk-pieces]");
    const receipt = many?.form.querySelector(".lk-getback");
    if (!receipt) return;
    receipt.querySelector(".lk-getback__sum").textContent = many.selectedOptions[0].dataset.worth;
    receipt.classList.toggle("is-a-part", many.value !== many.dataset.of);
});
