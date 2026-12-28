<script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/AI/blog/ai-auto-fill.js') }}"></script>
<script>
    "use strict";
    $(document).ready(function () {
        $('.save-draft').on('click', function () {
            $('#status').val(0);
            $('#is_draft').val(1);
            $('#clear_draft').val(0);
            $('#blog-ajax-form').submit();
        });

        $('.publish-blog').on('click', function () {
            $('#status').val(1);
            $('#is_draft').val(0);
            $('#clear_draft').val(0);
            $('#blog-ajax-form').submit();
        });

        $('.clear-draft').on('click', function () {
            $('#clear_draft').val(1);
            $('#blog-ajax-form').submit();
        })

        $('.reset-form').on('click', function(){
            window.location.reload();
        })

        $(document).on('submit', '#blog-ajax-form', async function (event) {
            event.preventDefault();
            // What is thrown away need not be complete.
            if ($('#clear_draft').val() !== '1' && !await validateFormHelper(this)) return false;

            const $form = $(this);
            const formData = new FormData(this);
            const $publishBtn = $('.publish');
            const $draftBtn = $('.save-draft');

            const toggleButtons = (state) => {
                $publishBtn.prop('disabled', state);
                $draftBtn.prop('disabled', state);
            };

            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: formData,
                contentType: false,
                processData: false,
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                },
                beforeSend: function () {
                    toggleButtons(true);
                },
                success: function (response) {
                    if (response.errors) {
                        toggleButtons(false);
                        response.errors.forEach((err, i) => {
                            setTimeout(() => {
                                toastMagic.error(err.message);
                            }, i * 700);
                        });
                        return;
                    }

                    if (response?.status?.toString() === '1') {
                        toggleButtons(true);
                        toastMagic.success(response.message);

                        if (response.redirect) {
                            setTimeout(() => {
                                window.location.href = response.redirect;
                            }, 1500);
                        }
                    } else {
                        toggleButtons(false);
                    }
                },
                error: function (xhr) {
                    toggleButtons(false);
                    if (xhr.status === 413 || (xhr.responseJSON && xhr.responseJSON.message && xhr.responseJSON.message.includes('file'))) {
                        toastMagic.error(inTheirWords('File size is too large. Please select a smaller file.'),);
                    } else if (xhr.responseJSON && xhr.responseJSON.errors) {
                        let index = 0;
                        Object.values(xhr.responseJSON.errors).forEach((errorArray) => {
                            errorArray.forEach((error) => {
                                setTimeout(() => {
                                    toastMagic.error(error);
                                }, index * 700);
                                index++;
                            });
                        });
                    } else {
                        toastMagic.error(inTheirWords('An error occurred. Please try again.'),);
                    }
                },
                complete: function () {
                    formSubmitCleanup(this);
                }
            });
        });

        // A cover that is laid on the sheet is also what is shared, as long as no other picture was chosen for that.
        $(".action-upload-color-image").on("change", function () {
            const shared = document.querySelector('.k-sharecard .k-drop');
            if (!this.files[0] || !shared || document.getElementById('meta_image_input').value) return;
            const picture = shared.querySelector('.upload-file-img');
            picture.src = window.URL.createObjectURL(this.files[0]);
            picture.style.display = 'block';
            shared.querySelector('.upload-file-textbox').style.display = 'none';
        });
    });

    $(document).ready(function () {
        const allowedTypes = ['image/webp', 'image/jpeg', 'image/jpg', 'image/png', 'image/gif'];

        $('.single_file_input').on('change', function () {
            const file = this.files[0];
            const $errorMsg = $(this).closest('.d-flex.blog-image-div').find('.error-msg');

            if (file && !allowedTypes.includes(file.type)) {
                $errorMsg.removeClass('d-none').text(inTheirWords('Only pictures of these kinds are taken:') + ' .webp, .jpg, .jpeg, .png, .gif');
                $(this).val('');
            } else {
                $errorMsg.addClass('d-none');
            }
        });
    });

</script>
