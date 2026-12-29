"use strict";

$(document).ready(function () {

    showWhatIsTakenOff();
    if ($('#code').val() == '') {
        generateCode();
    }

    // A new coupon begins today at the earliest. One that runs already keeps the days it holds, or the browser would refuse to send its form.
    let today = (new Date()).toISOString().split('T')[0];
    $('#start_date, #expire_date').filter(function () {
        return this.defaultValue === '';
    }).attr('min', today);

    field_show_hide();

});

$("#start_date").on("change", function () {
    $('#expire_date').attr('min', $(this).val());
});

$("#expire_date").on("change", function () {
    $('#start_date').attr('max', $(this).val());
});

$('.get-quick-view').on('click', function () {
    let id = $(this).data('id');
    let url = $('#get-detail-url').data('url');
    $.ajax({
        type: 'GET',
        url: url,
        data: {
            id: id
        },
        beforeSend: function () {
            $('#loading').fadeIn();
        },
        success: function (data) {
            $('#loading').fadeOut();
            $('#quick-view').modal('show');
            $('#quick-view-modal').empty().html(data.view);
        }
    });
});

$("#discount_type").on("change", showWhatIsTakenOff);

$("#generateCode").on("click", function () {
    generateCode();
});

function generateCode() {
    let code = Math.random().toString(36).substring(2, 12)?.toUpperCase();
    $('#code').val(code)[0]?.dispatchEvent(new Event('input', {bubbles: true}));
}

function showWhatIsTakenOff() {
    let isPercentage = $('#discount_type').val() === 'percentage';
    $('#discount').attr({
        'placeholder': $('#discount').data(isPercentage ? 'example-percentage' : 'example-amount'),
        'max': isPercentage ? '100' : '1000000',
    });
    $('#discount_percent').toggle(isPercentage);
    $('#max-discount').toggle(isPercentage);
}

$('#coupon_type').on('change', function () {
    field_show_hide();
});

function field_show_hide() {
    if ($('#coupon_type').val() === 'free_delivery') {
        $('.free_delivery').hide();
        // What was typed there before is not read, and a figure nobody sees must not hold the form back.
        $('#discount').attr('max', '1000000');
    } else {
        $('.free_delivery').show();
        showWhatIsTakenOff();
    }
}

$('.coupon_status_form').on('submit', function (event) {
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
        success: function (data) {
            toastMagic.success(data.message);
        }
    });
});

$('[type="reset"]').on('click', function () {
    setTimeout(function () {
        field_show_hide();
    }, 1000);
});
