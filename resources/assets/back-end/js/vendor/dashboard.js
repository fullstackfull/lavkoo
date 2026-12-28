"use strict";

$(document).ready(function () {
    $("#statistics_type").on("change", function () {
        const table = $('#order_stats');
        table.addClass('k-waits');
        $.get({
            url: $('#order-status-url').data('url').replace(':type', $(this).val()),
            success: function (data) {
                table.html(data.view);
            },
            complete: function () {
                table.removeClass('k-waits');
            },
        });
    });

    // The answer brings its own choice of a period with it, so the page listens for all of them.
    // It listens for the choice and not for the press, so that the arrow keys work like the finger.
    $(document).on('change', '.earn-statistics-option input', function () {
        const part = $('#earn-statistics-div');
        const isByKey = this.matches(':focus-visible');
        $.ajax({
            url: $('#earn-statistics').data('action'),
            type: 'GET',
            data: {
                type: $(this).siblings('.earn-statistics').attr('data-date-type')
            },
            beforeSend: function () {
                part.addClass('k-waits');
            },
            success: function (data) {
                part.html(data.view);
                lavkooPanels.start(part[0]);
                if (isByKey) part.find('.earn-statistics-option input:checked').trigger('focus');
            },
            complete: function () {
                part.removeClass('k-waits');
            }
        });
    });
});
