"use strict";

setTimeout(function () {
    $(".stripe-button-el").hide();
    $(".razorpay-payment-button").hide();
}, 10);

/* The page one pays on: every way is a plate with a radio of its own form, and the button of the page sends the form of the way that is chosen. */
const waysToPay = document.querySelector("[data-lk-ways-to-pay]");

function chosenWayToPay() {
    return waysToPay?.querySelector("[data-lk-way]:checked");
}

/** The button says what it will do. The amount in it is the one the receipt shows, as the server wrote it. */
function sayWhatIsPaid() {
    const way = chosenWayToPay();
    waysToPay.querySelectorAll(".lk-way").forEach((plate) => plate.classList.toggle("is-chosen", !!way && plate.contains(way)));
    if (!way) return;
    const together = way.closest("details");
    if (together) together.open = true;
    emailFor(way);
    plansOf(way);
    const [before, after] = way.dataset.lkDo.split(":amount"), sum = document.querySelector("[data-lk-sums] [data-lk-sum=total]");
    document.querySelectorAll("[data-lk-say-what]").forEach((button) => {
        const words = document.createElement("span");
        words.append(before);
        if (after !== undefined && sum) words.append(Object.assign(document.createElement("bdi"), { textContent: (sum.querySelector(".lk-price__now") || sum).textContent.trim().replace(/\s+/g, " ") }), after);
        button.replaceChildren(words);
    });
}

/** The field of the e-mail address where the chosen way needs one; null where none is asked for. Beside a way that does not need it, it is put away. */
function emailFor(way) {
    const asked = document.querySelector("[data-lk-email]"), field = asked?.querySelector("input");
    if (!field) return null;
    const isNeeded = asked.dataset.lkEmail === "*" || asked.dataset.lkEmail.split(" ").includes(way.id);
    asked.hidden = !isNeeded;
    return isNeeded ? field : null;
}

/** Asks once for the plans of a way that is paid in parts and unfolds them under it. Where there are none, or nobody answers, the customer finds them on the page of the provider. */
function plansOf(way) {
    const place = way.form?.querySelector("[data-lk-plans]");
    if (!place || place.lkAsked) return place?.lkAsked || null;
    place.hidden = false;
    place.lkIsAsking = true;
    place.lkAsked = fetch(place.dataset.lkPlans, { method: "POST", body: new FormData(way.form), signal: AbortSignal.timeout?.(10000), credentials: "same-origin", headers: { "X-Requested-With": "XMLHttpRequest" } })
        .then((answer) => { if (!answer.ok) throw new Error(answer.status); return answer.status === 204 ? "" : answer.text(); })
        .then((plans) => { place.innerHTML = plans; place.hidden = !plans; if (plans) sayWhichPlanWasLookedAt(way, place); })
        .catch(() => { place.hidden = true; })
        .finally(() => { place.lkIsAsking = false; });
    return place.lkAsked;
}

/* The plan that was looked at beside the price is named, never chosen. Where none asks the same money any more, that is said. */
function sayWhichPlanWasLookedAt(way, place) {
    try {
        const promise = sessionStorage.getItem("lk.payLater") === way.id && sessionStorage.getItem("lk.payLater.plan");
        if (!promise) return;
        const same = [...place.querySelectorAll("[data-lk-promise]")].find((plan) => plan.dataset.lkPromise === promise);
        same ? same.querySelector(".lk-choice__said")?.append(seenBefore(place.querySelector("[data-lk-seen-before]"))) : place.querySelector("[data-lk-plan-is-another]").hidden = false;
    } catch { /* A browser that keeps nothing says nothing. */ }
}

const seenBefore = (saidBy) => Object.assign(document.createElement("small"), { className: "lk-way__seen", textContent: saidBy.dataset.lkSeenBefore });

/** An order says which legal texts were accepted only once the box beside them is ticked, whichever way it is paid. */
function areTheTermsAccepted() {
    const accepted = [...document.querySelectorAll(".payment-input-checkbox")].every((box) => box.checked);
    document.querySelectorAll(".accepted-document-field").forEach((field) => { field.disabled = !accepted; });
    return accepted;
}

function chooseAWayByHand(kind) {
    document.getElementById("pay_offline_method").value = kind.id;
    kind.parentElement.querySelectorAll(".offline_payment_button").forEach((other) => other.setAttribute("aria-pressed", String(other === kind)));
    pay_offline_method_field(kind.id, null, false);
}

if (waysToPay) {
    waysToPay.addEventListener("change", (event) => {
        if (!event.target.matches("[data-lk-way]")) return;
        waysToPay.querySelectorAll("[data-lk-way]").forEach((way) => { way.checked = way === event.target; });
        sayWhatIsPaid();
        const kinds = event.target.id === "pay_offline" ? waysToPay.querySelectorAll(".offline_payment_button") : [];
        if (kinds.length === 1 && !document.getElementById("pay_offline_method").value) chooseAWayByHand(kinds[0]);
    });
    waysToPay.querySelectorAll(".offline_payment_button").forEach((kind) => kind.addEventListener("click", () => chooseAWayByHand(kind)));
    // The box stands beside the receipt and once more under the thumb of a phone: one answer in two places.
    document.querySelectorAll(".payment-input-checkbox").forEach((box) => box.addEventListener("change", () => {
        document.querySelectorAll(".payment-input-checkbox").forEach((other) => { other.checked = box.checked; other.closest(".lk-choice")?.classList.remove("is-missing"); });
        areTheTermsAccepted();
    }));
    $("#pay_offline_form").on("submit", (event) => { if (!event.originalEvent?.submitter) return; event.preventDefault(); checkoutFromPayment(); });
    window.addEventListener("pageshow", (event) => { if (event.persisted) location.reload(); });
    areTheTermsAccepted();
    keepTheChoice();
    sayWhatIsPaid();
    sayWhatWasLookedAt();
}

/* A way whose mark the customer pressed under a price is named as the one they looked at. It is not chosen for them and is never sent. */
function sayWhatWasLookedAt() {
    try {
        const key = sessionStorage.getItem("lk.payLater"), way = key && document.getElementById(key);
        if (!way || !way.matches("[data-lk-way]") || way.disabled || !waysToPay.dataset?.lkSeenBefore) return;
        way.closest(".lk-way").querySelector(".lk-way__said")?.append(seenBefore(waysToPay));
    } catch { /* A browser that keeps nothing says nothing. */ }
}

/* What the customer chose stands when the page is drawn anew, as long as it is still offered in this shop and this money. A page that names neither keeps nothing. */
function keepTheChoice() {
    const here = waysToPay.dataset?.lkPaysIn;
    if (!here) return;
    const place = "lk-way-to-pay:" + here;
    try {
        const before = sessionStorage.getItem(place), way = before && document.getElementById(before);
        if (way && way.matches("[data-lk-way]") && !way.disabled) waysToPay.querySelectorAll("[data-lk-way]").forEach((one) => { one.checked = one === way; });
        waysToPay.addEventListener("change", (event) => { if (event.target.matches("[data-lk-way]")) sessionStorage.setItem(place, event.target.id); });
    } catch { /* A browser that keeps nothing shows what the shop chose. */ }
}

/* A payment that is still undecided: the shop is asked again, ever more seldom, and the page moves on only when the answer is known. */
const paymentThatWaits = document.querySelector("[data-lk-pay-waits]");

if (paymentThatWaits) {
    const pauses = [4, 6, 10, 15, 20, 30, 30, 60, 60, 60, 60, 60];
    const askAgain = () => {
        const pause = pauses.shift();
        if (pause) setTimeout(() => fetch(paymentThatWaits.dataset.lkPayWaits, { headers: { Accept: "application/json" }, cache: "no-store" })
            .then((answer) => (answer.ok ? answer.json() : { state: "waiting" }))
            .then(({ state }) => (state === "paid" || state === "not_paid" ? location.replace(paymentThatWaits.dataset.lkPayThen) : askAgain()))
            .catch(askAgain), pause * 1000);
    };
    askAgain();
}

function checkoutFromPayment(button) {
    const way = chosenWayToPay(), form = way && document.getElementById(way.id + "_form");
    if (!way || (way.id === "pay_offline" && !document.getElementById("pay_offline_method").value)) {
        (way ? way.closest(".lk-way") : waysToPay)?.scrollIntoView({ block: "center", behavior: window.lk?.still() ? "auto" : "smooth" });
        return toastr.error(inTheirWords("Choose how you want to pay first."));
    }
    if (!areTheTermsAccepted() && way.dataset.lkTerms !== undefined) {
        const box = [...document.querySelectorAll(".payment-input-checkbox")].find((one) => one.offsetParent !== null);
        box?.closest(".lk-choice").classList.add("is-missing");
        box?.focus();
        return toastr.error(inTheirWords("Agree to the terms first."));
    }
    // Whoever is quicker than the lender waits for its plans, and sends nothing in between.
    if (form.querySelector("[data-lk-plans]")?.lkIsAsking) {
        window.lk?.waits(button, true);
        return plansOf(way).then(() => { window.lk?.waits(button, false); if (chosenWayToPay() === way) checkoutFromPayment(button); });
    }
    if (!form.reportValidity()) return;
    const email = emailFor(way);
    if (email) {
        if (!email.reportValidity()) return;
        form.querySelector(`input[name="${email.name}"]`)?.remove();
        form.append(Object.assign(document.createElement("input"), { type: "hidden", name: email.name, value: email.value.trim() }));
    }
    window.lk?.waits(button, true);
    $(".action-checkout-function").attr("disabled", true);
    HTMLFormElement.prototype.submit.call(form);
}

function pay_offline_method_field(method_id, edit_due_amount = null, isModalShow = true, orderId = null) {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
        },
    });

    let url = $("#route-pay-offline-method-list").data("url") + "?method_id=" + method_id;
    if (edit_due_amount !== null) {
        url += "&edit_due_amount=" + encodeURIComponent(edit_due_amount);
    }
    const targetSelector = orderId ? `#payment_method_field_${orderId}` : '#payment_method_field';


    $.ajax({
        url: url,
        type: "get",
        processData: false,
        contentType: false,
        beforeSend: function () {
            // On the page one pays on it unfolds inside its plate and waits there; everywhere else the page says that it waits.
            isModalShow || orderId ? showGlobalLoader() : $(targetSelector).empty().addClass("is-waiting");
        },
        success: function (response) {
            $(targetSelector).html(response.methodHtml);
            if (isModalShow) {
                $("#selectPaymentMethod").modal().show();
            }
        },
        error: function () {
            toastr.error(inTheirWords("An error occurred. Please try again."));
        },
        complete: function () {
            isModalShow || orderId ? hideGlobalLoader() : $(targetSelector).removeClass("is-waiting");
        }
    });
}

// Every order on the page has a window of its own with this in it, so each speaks to its own button.
$(document).on("shown.bs.collapse hidden.bs.collapse", ".bring_change_amount_section .collapse", function (event) {
    $(this).closest(".bring_change_amount_section").find("[data-toggle=collapse]").text($(this).data(event.type === "shown" ? "less" : "more"));
});

$(document).ready(function () {
    $("#bring_change_amount_input").on("keyup keypress change", function () {
        $("#bring_change_amount_value").val($(this).val());
    });
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.order-choose-payment-method-modal')
        .forEach(modal => {
            initOrderChoosePaymentMethodModal(modal);
        });

    const offlineMethodSelects = document.querySelectorAll('.pay_offline_method');
    offlineMethodSelects.forEach(select => {
        select.addEventListener('change', function () {
            const methodId = this.value;
            const orderId = this.dataset.orderId;
            const orderEditDue = this.dataset.editDue;
            if (methodId) {
                pay_offline_method_field(methodId, orderEditDue, false, orderId);
            }
        });
    });

    const orderDetailsSection = document.getElementById('order-details-section');
    const paymentMethodSection = document.getElementById('payment-method-section');
    const offlinePaymentSection = document.getElementById('offline-payment-section');
    const orderModal = document.getElementById('order-details');
    const backToPaymentMethod = document.querySelector('.back-to-payment-method');

    function showPaymentMethodSection() {
        if (orderDetailsSection) orderDetailsSection.classList.add('d-none');
        if (paymentMethodSection) paymentMethodSection.classList.remove('d-none');
        if (offlinePaymentSection) offlinePaymentSection.classList.add('d-none');
    }

    function showOrderDetailsSection() {
        if (orderDetailsSection) orderDetailsSection.classList.remove('d-none');
        if (paymentMethodSection) paymentMethodSection.classList.add('d-none');
        if (offlinePaymentSection) offlinePaymentSection.classList.add('d-none');
    }

    function hideModalHeaderSection() {
        const modalHeaderSection = document.querySelectorAll('.modal-header-section');
        modalHeaderSection.forEach(el => {
            el.classList.remove('d-flex');
            el.classList.add('d-none');
        });
    }

    function showModalHeaderSection() {
        const modalHeaderSection = document.querySelectorAll('.modal-header-section');
        modalHeaderSection.forEach(el => {
            el.classList.add('d-flex');
            el.classList.remove('d-none');
        });
    }


    document.addEventListener('click', function (e) {
        if (e.target.closest('.pay-now-btn')) {
            e.preventDefault();
            hideModalHeaderSection();
            showPaymentMethodSection();
        }

        if (e.target.closest('.back-to-order')) {
            e.preventDefault();
            showModalHeaderSection();
            showOrderDetailsSection();
        }
    });

    document.addEventListener('hidden.bs.modal', function (event) {
        if (event.target.id.startsWith('choosePaymentMethodModal-')) {
            try {
                document.querySelectorAll('.cash-on-delivery-section').forEach(section => {
                    section.classList.remove('d-none');
                });
                document.querySelectorAll('.offline-payment-section').forEach(section => {
                    section.classList.add('d-none');
                });
                try {
                    document.querySelectorAll('.pay_offline').forEach(payOffline => {
                        payOffline.checked = false;
                    });
                    document.querySelectorAll('.pay_offline_card').forEach(card => card.classList.add('d-none'));
                } catch (e) {
                }
            } catch (e) {

            }
        }
    });

    backToPaymentMethod?.addEventListener('click', function () {
        if (orderDetailsSection) orderDetailsSection.classList.add('d-none');
        if (paymentMethodSection) paymentMethodSection.classList.remove('d-none');
        if (offlinePaymentSection) offlinePaymentSection.classList.add('d-none');
    });

    if (orderModal) {
        orderModal.addEventListener('hidden.bs.modal', function () {
            showOrderDetailsSection();
        });
    }
});

function initOrderChoosePaymentMethodModal(modal) {
    const codCards = modal.querySelectorAll('.cod-for-cart');
    const walletCards = modal.querySelectorAll('.pay-via-wallet');
    const walletInfos = modal.querySelectorAll('.wallet-info-section');
    const digitalPaymentCards = modal?.querySelectorAll('.pay-via-digital');
    const digitalInfos = modal?.querySelectorAll('.digital-info-section');
    const gatewayButtons = modal?.querySelectorAll('.digital-payment-card');
    const payOfflines = modal.querySelectorAll('.pay_offline');
    const paymentRadios = modal.querySelectorAll('input[name="payment_method"]');
    const paymentMethodInput = modal.querySelector('input[type="hidden"][name="payment_method"]');
    const offlineButtons = modal.querySelectorAll('.offline_payment_method_button');
    const codSections = modal.querySelectorAll('.cash-on-delivery-section');
    const offlineSections = modal.querySelectorAll('.offline-payment-section');
    const bringChangeSections = modal.querySelectorAll('.bring_change_amount_section');
    const payOfflineCards = modal.querySelectorAll('.pay_offline_card');
    const backToCODs = modal.querySelectorAll('.back-to-cod');
    const paymentProceedBtns = modal.querySelectorAll('.payment-proceed-btn');

    const orderDetailsSection = modal.querySelector('#order-details-section');
    const paymentMethodSection = modal.querySelector('#payment-method-section');
    const offlinePaymentSection = modal.querySelector('#offline-payment-section');
    const codDigitalSection = modal.querySelector('.cod-digital-payment-section');

    function disableProceedButtons() {
        paymentProceedBtns.forEach(btn => {
            btn.disabled = true;
            btn.classList.add('disabled');
            btn.setAttribute('aria-disabled', 'true');
        });
    }

    function enableProceedButtons() {
        paymentProceedBtns.forEach(btn => {
            btn.disabled = false;
            btn.classList.remove('disabled');
            btn.removeAttribute('aria-disabled');
        });
    }

    function clearActive() {
        modal.querySelectorAll('.payment-method-active').forEach(el => el.classList.remove('payment-method-active'));
        modal.querySelectorAll('input[name="way_of_paying"]').forEach(way => way.checked = false);
        payOfflineCards.forEach(card => card.classList.add('d-none'));
    }

    function tick(card) {
        const way = card.querySelector('input[name="way_of_paying"]');
        if (way) way.checked = true;
    }

    function hideWalletInfo() {
        walletInfos.forEach(walletInfo => {
            walletInfo.classList.add('d-none');
            walletInfo.classList.remove('is-active');
        });
    }

    function showWalletInfo() {
        walletInfos.forEach(walletInfo => {
            walletInfo.classList.remove('d-none');
            walletInfo.classList.add('is-active');
        });
    }

    function hideDigitalInfo() {
        digitalInfos.forEach(el => el.classList.remove('is-active'));
    }

    function showDigitalInfo() {
        digitalInfos.forEach(el => el.classList.add('is-active'));
    }


    function setPaymentMethod(value, form) {
        const radios = form.querySelectorAll('input[name="payment_method"][type="radio"]');
        radios.forEach(r => r.checked = false);
        let hidden = form.querySelector('input[name="payment_method"][type="hidden"]');
        const radio = form.querySelector(`input[name="payment_method"][value="${value}"][type="radio"]`);
        if (radio) {
            radio.checked = true;
            hidden?.remove();
        } else {
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'payment_method';
                form.appendChild(hidden);
            }
            hidden.value = value;
        }
    }
    paymentProceedBtns.forEach(btn => {
        btn.addEventListener('click', function (e) {
            let isChecked = false;
            paymentRadios.forEach(radio => {
                if (radio.checked) {
                    isChecked = true;
                }
            });
            if (paymentMethodInput && paymentMethodInput.checked) {
                isChecked = true;
            }
            if (!isChecked) {
                e.preventDefault();
                toastr.error(inTheirWords("Please Select Payment method"));
                return false;
            }
        });
    });
    codCards.forEach(codCard => {
        codCard.addEventListener('click', function () {
            clearActive();
            tick(this);
            this.classList.add('payment-method-active');
            hideWalletInfo();
            enableProceedButtons();
            hideDigitalInfo();
            bringChangeSections.forEach(section => {
                section.style.display = 'block';
            });
            payOfflines.forEach(payOffline => {
                payOffline.checked = false;
            });
            const form = this.closest('form');
            if (form) setPaymentMethod('cash_on_delivery', form);
        });
    });

    walletCards.forEach(card => {
        card.addEventListener('click', function (e) {
            if (this.classList.contains('wallet-disabled')) {
                e.preventDefault();
                e.stopPropagation();
                return;
            }
            clearActive();
            enableProceedButtons();
            hideDigitalInfo();
            tick(this);
            this.classList.add('payment-method-active');
            bringChangeSections.forEach(section => {
                section.style.display = 'none';
            });
            payOfflines.forEach(payOffline => {
                payOffline.checked = false;
            });
            showWalletInfo();
            const form = this.closest('form');
            if (form) setPaymentMethod('wallet', form);
        });
    });

    paymentRadios.forEach(radio => {
        radio.addEventListener('change', function () {
            if (!this.checked) return;
            clearActive();
            hideWalletInfo();
            enableProceedButtons();
            bringChangeSections.forEach(section => {
                section.style.display = 'none';
            });
            payOfflines.forEach(payOffline => {
                payOffline.checked = false;
            });

            const form = this.closest('form');
            if (form) setPaymentMethod(this.value, form);
        });
    });

    payOfflines.forEach(payOffline => {
        payOffline.addEventListener('click', function () {
            if (!this.checked) return;

            const editDueAmount = this.dataset.editDueAmount;
            const orderId = this.dataset.orderId;
            const methodId = this.dataset.methodId;

            clearActive();
            paymentRadios.forEach(radio => {
                if (radio.type === 'radio') radio.checked = false;
            });
            hideWalletInfo();
            disableProceedButtons();
            hideDigitalInfo();
            bringChangeSections.forEach(section => section.style.display = 'none');

            if (this.dataset.theme === "aster") {
                showGlobalLoader();
                pay_offline_method_field(methodId, editDueAmount, true, orderId);
                const form = this.closest('form');
                const hidden = form?.querySelector('input[name="payment_method"][type="hidden"]');
                hidden?.remove();
                const card = this.closest('.bg-white').querySelector('.pay_offline_card');
                if (orderDetailsSection) orderDetailsSection.classList.add('d-none');
                if (paymentMethodSection) paymentMethodSection.classList.add('d-none');
                if (offlinePaymentSection) offlinePaymentSection.classList.remove('d-none');
                if (codDigitalSection) codDigitalSection.classList.add('d-none');

                codSections.forEach(section => {
                    section.classList.add('d-none');
                });
                offlineSections.forEach(section => {
                    section.classList.remove('d-none');
                });
            } else {
                payOfflineCards.forEach(card => card.classList.remove('d-none'));
            }
        });
    });


    offlineButtons.forEach(btn => {
        btn.addEventListener('click', function () {
            const methodId = this.id;
            const editDueAmount = this.dataset.editDueAmount;
            const orderId = this.dataset.orderId;
            showGlobalLoader();
            const selectInModal = modal.querySelector('.pay_offline_method');
            if (selectInModal) {
                selectInModal.value = methodId;
            }

            pay_offline_method_field(methodId, editDueAmount, false, orderId);

            if (orderDetailsSection) orderDetailsSection.classList.add('d-none');
            if (paymentMethodSection) paymentMethodSection.classList.add('d-none');
            if (offlinePaymentSection) offlinePaymentSection.classList.remove('d-none');
            if (codDigitalSection) codDigitalSection.classList.add('d-none');

            codSections.forEach(section => {
                section.classList.add('d-none');
            });
            offlineSections.forEach(section => {
                section.classList.remove('d-none');
            });
        });
    });

    backToCODs.forEach(backBtn => {
        backBtn.addEventListener('click', function () {
            codSections.forEach(section => {
                section.classList.remove('d-none');
            });
            offlineSections.forEach(section => {
                section.classList.add('d-none');
            });
            if (this.dataset.theme == "aster") {
                payOfflines.forEach(payOffline => {
                    payOffline.checked = false;
                });
                payOfflineCards.forEach(card => card.classList.add('d-none'));
            }
        });
    });

    digitalPaymentCards.forEach(card => {
        card.addEventListener('click', function (e) {
            clearActive();
            disableProceedButtons();
            hideWalletInfo();
            this.classList.add('payment-method-active');
            bringChangeSections.forEach(section => {
                section.style.display = 'none';
            });
            payOfflines.forEach(payOffline => {
                payOffline.checked = false;
            });
            showDigitalInfo();
            const form = this.closest('form');
            if (form) setPaymentMethod('digital_payment', form);
        });
    });

    document.querySelectorAll('.digital-info-section .payment-radio').forEach(radio => {
        radio.addEventListener('change', function () {
            if (!this.checked) return;

            enableProceedButtons();

            document.querySelectorAll('.payment-method:not(.pay-via-digital)')
                .forEach(el => el.classList.remove('border-selected'));

            const paymentMethod = this.closest('label')?.querySelector('.payment-method');
            if (paymentMethod) {
                paymentMethod.classList.add('border-selected');
            }

            const form = this.closest('form');
            if (form) {
                setPaymentMethod(this.value, form);
            }
        });
    });


    const defaultCodCard = modal.querySelector('.cod-for-cart.payment-method-active');
    if (defaultCodCard) {
        hideWalletInfo();
        bringChangeSections.forEach(section => {
            section.style.display = 'block';
        });
        enableProceedButtons();
    }
}

function showGlobalLoader() {
    const loaders = $(".global-loader");
    if (loaders.length) {
        loaders.each(function () {
            $(this).removeClass("d-none").fadeIn(150);
        });
    } else {
        console.warn("showGlobalLoader - .global-loader elements not found!");
    }
}

function hideGlobalLoader() {
    const loaders = $(".global-loader");
    if (loaders.length) {
        loaders.each(function () {
            $(this).fadeOut(150, function () {
                $(this).addClass("d-none");
            });
        });
    } else {
        console.warn("hideGlobalLoader - .global-loader elements not found!");
    }
}

$(".order-choose-payment-method-modal").each(function () {
    const $modal = $(this);

    $modal.find(".payment-method_parent").on("click", function (e) {
        e.preventDefault();

        $modal.find(".payment-method_parent").removeClass("border-selected");

        $(this).addClass("border-selected");

        const isDigitalActive = $modal.find("#digital-payment-btn .payment-method_parent")
            .hasClass("border-selected");

        if (isDigitalActive) {
            $modal.find(".digital-payment-card").removeClass("border-selected");

            $(this).addClass("border-selected");
        } else {
            $modal.find(".digital-payment-card").removeClass("border-selected");

            $modal.find(".digital-payment").hide("slow", function () {
                if (typeof updateDigitalPaymentBg === "function") {
                    updateDigitalPaymentBg();
                }
            });
        }
    });
});
