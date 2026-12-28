"use strict";
$(".remove_icon_box_with_titles").on("click", function() {
    const getText = $("#get-confirm-and-cancel-button-text");
    Swal.fire({
        title: getText.data("sure"),
        type: "warning",
        showCancelButton: true,
        confirmButtonColor: "#1455AC",
        cancelButtonColor: "#d33",
        cancelButtonText: getText.data("cancel"),
        confirmButtonText: getText.data("confirm"),
        reverseButtons: true
    }).then(result => {
        if (result.value) {
            $.ajax({
                url: $("#get-feature-section-icon-remove-route").data("action"),
                method: "POST",
                data: {
                    _token: $('meta[name="_token"]').attr("content"),
                    title: $(this).data("title"),
                    subtitle: $(this).data("subtitle")
                },
                success: function(data) {
                    if (data.status === "success") {
                        location.reload();
                    }
                }
            });
        }
    });
});
