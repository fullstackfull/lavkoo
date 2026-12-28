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
    $(document).on('click', '.earn-statistics', function () {
        const part = $('#earn-statistics-div');
        $.ajax({
            url: $('#earn-statistics').data('action'),
            type: 'GET',
            data: {
                type: $(this).attr('data-date-type')
            },
            beforeSend: function () {
                part.addClass('k-waits');
            },
            success: function (data) {
                part.html(data.view);
                lavkooPanels.start(part[0]);
            },
            complete: function () {
                part.removeClass('k-waits');
            }
        });
    });
});
