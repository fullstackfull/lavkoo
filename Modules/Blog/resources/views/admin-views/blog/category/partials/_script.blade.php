<script>
    const blogCSRFToken = $('meta[name="csrf-token"]').attr("content");

    // The two cards are read in the first language of the shop when they come to the front.
    const inTheFirstLanguage = (card, sheets) => {
        const $tabs = $(card).find('.form-dynamic-language-tab');
        $tabs.removeClass('active').first().addClass('active');
        $(card).find(sheets).addClass('d-none').first().removeClass('d-none');
    };

    $(document).ready(function () {
        $(document).on('submit', '.category-form-submit', function (event) {
            event.preventDefault();
        })

        $(document).on('click', '#category-form-cancel-btn', function () {
            $('.category-edit-form').addClass('d--none');
            $('.category-create-form').removeClass('d--none');
            inTheFirstLanguage('.category-create-form', '.category-lang-tab');
        })

        $(document).on('click', '.category-form-submit-btn', function () {
            $.ajaxSetup({
                headers: {
                    "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
                },
            });
            let formElement = $($(this).data('form'));
            let formType = $(this).data('type') ?? 'add';
            $('#datatableSearch').val('');

            $.ajax({
                url: $(this).data('route'),
                method: 'POST',
                data: formElement.serialize(),
                success: function (response) {
                    if (response.errors) {
                        for (let index = 0; index < response.errors.length; index++) {
                            setTimeout(() => {
                                toastMagic.error(response.errors[index].message);
                            }, index * 500);
                        }
                    } else if (response.error) {
                        toastMagic.error(response.error);
                    } else if (response.status === 0) {
                        toastMagic.error(response.message);
                    } else {
                        toastMagic.success(response.message);
                        $('#categories-table').html(response.html);
                        blogCategoryStatusFormFunctionality();
                    }
                    if (response.errors || response.error || response.status === 0) return;
                    formElement.find('.category_name').val('').trigger('input');
                    if (formType === 'update') {
                        $('.category-edit-form').addClass('d--none');
                        $('.category-create-form').removeClass('d--none');
                    }
                    updateBlogCategorySelectList();
                },
                error: function (response) {
                    if (response.status === 422) {
                        let errors = response.responseJSON.errors;
                        Object.keys(errors).forEach(function (key) {
                            toastMagic.error(errors[key][0]);
                        });
                    } else {
                        toastMagic.error(response.responseJSON.message || inTheirWords('Something went wrong!'));
                    }
                }
            });
        });

        $(document).on('click', '.edit-category-btn', function () {
            let categoryId = $(this).data('id');
            $.ajaxSetup({headers: {"X-XSRF-TOKEN": blogCSRFToken}});

            $.ajax({
                url: $(this).data('route'),
                method: 'post',
                data: {
                    _token: blogCSRFToken,
                    id: categoryId,
                },
                success: function (response) {
                    $('.category-edit-form .category_name').val('');
                    response.lang_data.forEach((item) => {
                        let inputField = $(`#edit-${item.locale}_category_name`);
                        inputField.val(item.value).trigger('input');
                    });

                    $('#edit-category-id').val(response.data.id);
                    $('.category-edit-form').removeClass('d--none');
                    $('.category-create-form').addClass('d--none');

                    inTheFirstLanguage('.category-edit-form', '.edit-category-lang');
                    $('.category-edit-form').find('.category_name').first().trigger('focus');
                },
                error: function (response) {
                    if (response.status === 422) {
                        let errors = response.responseJSON.errors;
                        Object.keys(errors).forEach(function (key) {
                            toastMagic.error(errors[key][0]);
                        });
                    } else {
                        toastMagic.error(response.responseJSON.message || inTheirWords('Something went wrong!'));
                    }
                }
            });
        });

        $(document).on("click", ".delete-category", function () {
            let getText = $("#get-confirm-and-cancel-button-text-for-blog-category-delete");
            let categoryId = $(this).data('id');
            let route = $(this).data('route');
            Swal.fire({
                title: getText.data("sure"),
                text: getText.data("text"),
                showCancelButton: true,
                cancelButtonText: getText.data("cancel"),
                confirmButtonText: getText.data("confirm"),
                reverseButtons: true,
            }).then((result) => {
                if (result.value) {

                    $('.category-edit-form').addClass('d--none');
                    $('.category-create-form').removeClass('d--none');

                    $.ajax({
                        url: route,
                        method: 'DELETE',
                        data: {
                            _token: blogCSRFToken,
                            category_id: categoryId
                        },
                        success: function (response) {

                            if (response.status === 0) {
                                toastMagic.error(response.message);
                                return;
                            }

                            toastMagic.success(response.message);
                            $('#categories-table').html(response.html);
                            blogCategoryStatusFormFunctionality();
                            updateBlogCategorySelectList();
                        },
                        error: function (xhr) {
                            toastMagic.error(inTheirWords('Failed to delete the category.'));
                        }
                    });
                }
            });
        });

        let searchTimeout = null;
        let searching = null;

        // Search form submit handler
        $('#datatableSearch').on('input', function () {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => fetchCategories(1), 350);
        });

        $('#search-form').on('submit', function (e) {
            e.preventDefault();
            clearTimeout(searchTimeout);
            fetchCategories(1); // Reset to first page when searching
        });

        // Handle pagination clicks
        $(document).on('click', '.page-link', function (e) {
            e.preventDefault();
            let page = $(this).attr('href')?.split('page=')[1] || $(this).data('page');
            if (page) {
                fetchCategories(parseInt(page));
            }
        });

        function fetchCategories(page) {
            let searchValue = $('#datatableSearch').val();

            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': blogCSRFToken
                }
            });

            searching?.abort();
            searching = $.ajax({
                url: '{{ route("admin.blog.category.search") }}',
                method: 'POST',
                data: {
                    searchValue: searchValue,
                    page: page
                },
                beforeSend: function() {
                    $('#loading').show();
                },
                success: function(response) {
                    $('#categories-table').html(response.html);
                    blogCategoryStatusFormFunctionality();

                    // Update URL with search params without refreshing
                    let newUrl = window.location.pathname;
                    let params = new URLSearchParams(window.location.search);
                    if (searchValue) {
                        params.set('search', searchValue);
                    } else {
                        params.delete('search');
                    }
                    params.set('page', page);
                    newUrl += '?' + params.toString();
                    window.history.replaceState({}, '', newUrl);
                },
                error: function (response, reason) {
                    if (reason !== 'abort') toastMagic.error('{{ translate("Failed_to_fetch_categories") }}');
                },
                complete: function() {
                    $('#loading').hide();
                }
            });
        }
    });

    function updateBlogCategorySelectList() {
        let blogCategorySelect = $('#blog-category-select');
        // What was chosen for the article stays chosen, unless it is the category that was deleted.
        const chosen = blogCategorySelect.val();

        $.get({
            url: blogCategorySelect.data('route'),
            dataType: "json",
            success: function (response) {
                blogCategorySelect.empty().append(response?.select_tag);
                if (chosen && blogCategorySelect.find(`option[value="${chosen}"]`).length) blogCategorySelect.val(chosen);
                blogCategorySelect.trigger('change');
            },
        });
    }

    function blogCategoryStatusFormFunctionality() {
        $('.blog-category-status-form').on('submit', function (event) {
            event.preventDefault();
            $.ajax({
                url: $(this).attr('action'),
                method: 'POST',
                data: $(this).serialize(),
                success: function (response) {
                    if (response.status === 0) {
                        toastMagic.error(response.message);
                        return;
                    }
                    toastMagic.success(response.message);
                },
                error: function (response) {
                    if (response.status === 422) {
                        let errors = response.responseJSON.errors;
                        Object.keys(errors).forEach(function (key) {
                            toastMagic.error(errors[key][0]);
                        });
                    } else {
                        toastMagic.error(response.responseJSON.message || inTheirWords('Something went wrong!'));
                    }
                },
            });
        });
    }

    blogCategoryStatusFormFunctionality();
</script>
