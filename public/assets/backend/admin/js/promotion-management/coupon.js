// Each refusal of the server stands under the field it is about; one that no field on the page holds is told as a notice.
function sayWhatWasRefused(form, errors) {
    let isFirst = true;
    $.each(errors, function(name, messages) {
        const field = form.querySelector(`[name="${name}"], [name="${name}[]"]`);
        if (!field || !window.lavkooPanels?.tell?.(field, messages[0])) {
            toastMagic.error(messages[0]);
            return;
        }
        if (isFirst) {
            isFirst = false;
            field.closest('.k-field, .form-group')?.scrollIntoView({block: 'center'});
            field.focus({preventScroll: true});
        }
    });
}

$(document).ready(function() {
    $("#coupon-add-ajax-submit").on("submit", function(e) {
        e.preventDefault();

        let $form = $(this);
        let formData = new FormData(this);
        let $button = $form.find('[type="submit"]');
        if ($button.prop("disabled")) {
            return;
        }
        $button.prop("disabled", true);

        $.ajaxSetup({
            headers: {"X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")},
        });
        $.ajax({
            url: $form.attr("action"),
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.status === 1) {
                    toastMagic.success(response.message);
                    if (response?.redirect_url) {
                        setTimeout(function() {
                            window.location.href = response.redirect_url;
                        }, 2000);
                    }
                    $form.trigger("reset");
                } else {
                    toastMagic.warning(response.message);
                }
            },
            error: function(xhr) {
                if (xhr.status === 422) {
                    sayWhatWasRefused($form[0], xhr.responseJSON?.errors || {});
                }
                else {
                    toastMagic.error(xhr.responseJSON?.message || $("#text-validate-translate").data("something-went-wrong"));
                }
            },
            complete: function() {
                $button.prop("disabled", false);
            }
        });
    });
});
