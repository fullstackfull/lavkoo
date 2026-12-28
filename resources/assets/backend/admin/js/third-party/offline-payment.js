"use strict";

// The box "must be filled in" is sent with the place of its line, so the lines are counted anew whenever one comes or goes.
function numberTheAskedLines() {
    $("#customer-input-fields-section > li").each(function(place) {
        $(this).find('input[name^="is_required"]').attr("name", `is_required[${place}]`);
    });
}

function linesHaveChanged(lines) {
    numberTheAskedLines();
    lines[0].dispatchEvent(new Event("change", { bubbles: true }));
}

$(document).on("click", ".remove-input-fields-group", function() {
    let line = $("#" + $(this).data("id"));
    let lines = line.parent();
    line.remove();
    linesHaveChanged(lines);
    lines.find("input").last().trigger("focus");
});

function addALine(button, lines, template) {
    $(button).on("click", function() {
        let id = "new-line-" + Math.floor((Math.random() + 1) * 99999);
        let line = $(document.querySelector(template).content.firstElementChild.cloneNode(true));
        line.attr("id", id).addClass("is-new").find("[data-id]").attr("data-id", id);
        $(lines).append(line);
        linesHaveChanged($(lines));
        line.find("input").first().trigger("focus");
    });
}
addALine("#add-input-fields-group", "#input-fields-section", "#get-add-input-field-text");
addALine("#add-customer-input-fields-group", "#customer-input-fields-section", "#get-add-customer-input-field-text");

$(".method-status-form").on("submit", function(event) {
    event.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content")
        }
    });
    $.ajax({
        url: $(this).attr("action"),
        method: $(this).attr("method"),
        data: $(this).serialize(),
        success: function(data) {
            if (parseInt(data.success_status) === 1) {
                toastMagic.success(data.message);
            } else if (parseInt(data.success_status) === 0) {
                toastMagic.error(data.message);
            }
            setTimeout(function() {
                location.reload();
            }, 1000);
        }
    });
});

$("#payment-method-offline").on("submit",  function(event) {
    event.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content")
        }
    });
    $.ajax({
        url: $(this).attr("action"),
        method: $(this).attr("method"),
        data: $(this).serialize(),
        success: function(data) {
            if (parseInt(data.status) === 1) {
                toastMagic.success(data.message);
               setTimeout(function(){
                   location.href = data.redirect_url;
               },1000);
            } else {
                toastMagic.error(data.message);
            }
        },
        error: function (xhr, status, error) {
            if (xhr.status === 422 && xhr.responseJSON.errors) {
                let errors = xhr.responseJSON.errors;
                let delay = 0;
                $.each(errors, function (key, messages) {
                    $.each(messages, function (i, msg) {
                        setTimeout(function () {
                            toastMagic.error(msg);
                        }, delay);
                        delay += 700;
                    });
                });

            } else if(xhr.responseJSON && xhr.responseJSON.message) {

                toastMagic.error(xhr.responseJSON.message);
            }
        },
    });
});
