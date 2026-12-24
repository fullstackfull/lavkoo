"use strict";

$(".js-example-responsive").select2({
    width: 'resolve'
});

function readURL(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();

        reader.onload = function (e) {
            $('#viewer').attr('src', e.target.result);
        }

        reader.readAsDataURL(input.files[0]);
    }
}

$("#customFileEg1").change(function () {
    readURL(this);
});

/*
 * The admin page's switch is a `.no-reload-form`, submitted by the shared handler in
 * public/assets/backend/admin/js/custom.js, which reads the `fail` key this screen answers. The
 * `.contact_status_form` handler that used to live here was bound to a class no admin view carries;
 * the vendor page still carries it, so its own file keeps that handler.
 */
$('.emergency-contact-update-view').on('click',function (){
    $.ajax({
        url: $(this).data('action'),
        type: 'GET',
        beforeSend: function () {
            $('#loading').fadeIn();
        },
        success: function(response) {
            $('.emergency-contact-update-modal').html(response.view);
            $('.js-select2-custom').select2();
            $('.emergency-contact-update-modal').modal('show');
        },
        complete: function () {
            $('#loading').fadeOut();
        }
    })
})
