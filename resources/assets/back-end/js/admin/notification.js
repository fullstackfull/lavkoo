'use strict';
$('.resend-notification').on('click',function (){
    let id = $(this).data('id');
    let resendNotification=$('#get-resend-notification-route-and-text');
    Swal.fire({
        title: `${resendNotification.data('text')}: ${$(this).data('title')}`,
        text: `${resendNotification.data('to')}: ${$(this).data('to')}. ${resendNotification.data('last')}`,
        imageUrl: resendNotification.data('picture'),
        imageHeight: 84,
        type: 'warning',
        showCancelButton: true,
        cancelButtonColor: '#dd3333',
        confirmButtonColor: '#161853',
        cancelButtonText: resendNotification.data('no'),
        confirmButtonText: resendNotification.data('yes'),
        reverseButtons: true
    }).then((result) => {
        if (result.value) {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="_token"]').attr('content')
                }
            });
            $.ajax({
                url: resendNotification.data('action'),
                type: 'POST',
                data: {
                    id: id
                },
                beforeSend: function () {
                    $('#loading').fadeIn();
                },
                success: function (response) {
                    if (!response.success) {
                        toastMagic.error(response.message);
                        return;
                    }
                    toastMagic.success(response.message);
                    let countId = $('#count-' + id) ;
                    countId.text(parseInt(countId.text()) + 1);
                },
                complete: function () {
                    $('#loading').fadeOut();
                }
            });
        }
    })
})

$(".lang-link").click(function (e) {
    e.preventDefault();
    $(".lang-link").removeClass('active');
    $(".lang-form").addClass('d-none');
    $(this).addClass('active');

    let formId = this.id;
    let lang = formId.split("-")[0];
    $("." + lang + "-form").removeClass('d-none');
})
