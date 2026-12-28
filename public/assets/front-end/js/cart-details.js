"use strict";

/* How many pieces of each line are wanted, until the server has been told. */
const wantedOfTheList = new Map();

function updateCartQuantityList(minimum_order_qty, key, incr, e) {
    const field = $("#cart_quantity_web" + key), shown = parseInt(field.val()), least = Number(minimum_order_qty) || 1;
    if (!field.length || (Number(incr) < 0 && (shown <= least || shown > field.data("current-stock")))) {
        return wantedOfTheList.has(key) ? undefined : removeProductFromCartList(key);
    }
    let quantity = (shown || 0) + parseInt(incr);
    if (quantity < least) {
        toastr.error($("#message-minimum-order-quantity-cannot-less-than").data("text") + least);
        quantity = least;
    }
    field.val(quantity).closest(".lk-stepper").toggleClass("is-the-least", quantity <= least);
    clearTimeout(wantedOfTheList.get(key));
    wantedOfTheList.set(key, setTimeout(() => sendThePiecesOfTheList(key, quantity), 320));
}

function sendThePiecesOfTheList(key, quantity) {
    wantedOfTheList.delete(key);
    $("[data-lk-sums]").addClass("is-counting");
    $.post($("#route-cart-updateQuantity").data("url"), {
        _token: $('meta[name="_token"]').attr("content"),
        key,
        quantity
    }, function (response) {
        if (response.status == 0) {
            toastr.error(response.message);
            $(".cartQuantity" + key).val(response["qty"]);
            return quantityListener();
        }
        // Another line is being counted: the answer to that one draws them both.
        if (wantedOfTheList.size) return;
        putTheBasket(response);
        updateNavCart();
    }).always(() => $("[data-lk-sums]").removeClass("is-counting"));
}

function removeProductFromCartList(key) {
    const line = document.querySelector(`#cart-summary [data-lk-line="${key}"]`), quantity = $("#cart_quantity_web" + key).val() || 1;
    line?.classList.add("is-leaving");
    $.post($("#route-cart-remove").data("url"), {
        _token: $('meta[name="_token"]').attr("content"),
        key: key
    }, function (response) {
        updateNavCart();
        putTheBasket(response.data);
        sayItIsGone(line, quantity);
    });
}

/** At the least quantity the button that takes one away takes the line away, and says so with a bin. */
function quantityListener() {
    document.querySelectorAll(".qty_input").forEach((field) => {
        const quantity = Number(field.value);
        field.closest(".lk-stepper")?.classList.toggle("is-the-least", quantity <= (Number(field.dataset.minimumOrder) || 1) || quantity > Number(field.dataset.currentStock));
    });
}

cartQuantityInitialize();

function setShippingId(id, cartGroupId) {
    $("[data-lk-sums]").addClass("is-counting");
    $.get({
        url: $("#route-customer-set-shipping-method").data("url"),
        dataType: "json",
        data: {
            id: id,
            cart_group_id: cartGroupId
        },
        success: function (response) {
            if (response.status == 0 && response.message) toastr.error(response.message);
            drawTheBasketAgain();
        },
        error: () => $("[data-lk-sums]").removeClass("is-counting"),
    });
}

$(document).on("click", ".setShippingIdFunctionCartDetails", function () {
    $(this).attr("aria-pressed", "true").siblings().attr("aria-pressed", "false");
    setShippingId(this.dataset.id, this.dataset.cartGroup);
});
