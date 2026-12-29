
'use strict';

$(document).ready(function () {
    let shippingTypeValue = $('input[name="shippingType"]:checked').val();
    shippingType(shippingTypeValue);
});

$("#shipping-type-form").on('submit', function (event) {
    event.preventDefault();
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="_token"]').attr('content')
        }
    });
    $.ajax({
        url: $(this).attr('action'),
        method: 'POST',
        data: $(this).serialize(),
        success: function (response) {
            if (response?.status === 1) {
                toastMagic.success(response?.message);

                let shippingTypeValue = $('input[name="shippingType"]:checked').val();
                shippingType(shippingTypeValue);
            } else {
                toastMagic.error(response?.message || inTheirWords('An unexpected error occurred. Please try again.'));
            }
        }
    });
});

function shippingType(shippingTypeValue){
    if (shippingTypeValue === 'category_wise') {
        $('#product_wise_note').hide();
        $('#order_wise_shipping').hide();
        $('#update_category_shipping_cost').show();

    } else if (shippingTypeValue === 'order_wise') {
        $('#product_wise_note').hide();
        $('#update_category_shipping_cost').hide();
        $('#order_wise_shipping').show();
    } else {
        $('#update_category_shipping_cost').hide();
        $('#order_wise_shipping').hide();
        $('#product_wise_note').show();
    }
}

function deleteDataWithoutForm() {
    $(".delete-data").on("click", function () {
        const words = $("#order-wise-shipping-method-delete-content");
        const button = $(this);
        Swal.fire({
            titleText: button.data("sure"),
            text: words.data("text"),
            icon: "warning",
            showCancelButton: true,
            cancelButtonText: words.data("cancel"),
            confirmButtonText: words.data("confirm"),
            reverseButtons: true,
        }).then((result) => {
            if (!result.value) return;
            $.ajax({
                url: button.data("action"),
                method: "POST",
                headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") },
                data: { id: button.data("id") },
                success: () => {
                    toastMagic.success(words.data("done"));
                    setTimeout(() => location.reload(), 900);
                },
                error: () => toastMagic.error(words.data("failed")),
            });
        });
    });
}

deleteDataWithoutForm();
