"use strict";

function updateCartQuantityList(minimum_order_qty, key, incr, e) {
    const field = $("#cart_quantity_web" + key), shown = parseInt(field.val());
    if (!field.length || (Number(incr) < 0 && (shown <= (Number(minimum_order_qty) || 1) || shown > field.data("current-stock")))) {
        return isStillPressed(key) ? undefined : removeProductFromCartList(key);
    }
    wantPieces(key, field, incr, {
        url: $("#route-cart-updateQuantity").data("url"),
        draw(response) {
            putTheBasket(response);
            updateNavCart();
        },
    });
}

function removeProductFromCartList(key) {
    takeOutOfTheBasket(key, document.querySelector(`#cart-summary [data-lk-line="${key}"]`), (response) => putTheBasket(response.data));
}

cartQuantityInitialize();

function setShippingId(id, cartGroupId, failed) {
    tellTheBasket({
        about: `way-${cartGroupId}`,
        type: "GET",
        url: $("#route-customer-set-shipping-method").data("url"),
        data: { id, cart_group_id: cartGroupId },
        heard(response) {
            if (response.status == 0 && response.message) {
                theBasket.wentWell = false;
                toastr.error(response.message);
            }
            drawWhenNothingWaits(() => drawTheBasketAgain());
        },
        failed,
    });
}

$(document).on("click", ".setShippingIdFunctionCartDetails", function () {
    const ways = $(this).siblings().addBack(), before = ways.filter("[aria-pressed=true]");
    ways.attr("aria-pressed", "false");
    $(this).attr("aria-pressed", "true");
    setShippingId(this.dataset.id, this.dataset.cartGroup, () => {
        ways.attr("aria-pressed", "false");
        before.attr("aria-pressed", "true");
    });
});
