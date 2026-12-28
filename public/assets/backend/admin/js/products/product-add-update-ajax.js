
function renderProductAjaxSetup() {
    $.ajaxSetup({
        headers: {"X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")},
    });
}

function getUpdateDigitalVariationFunctionality() {
    renderProductAjaxSetup();

    $.ajax({
        type: "POST",
        url: $("#route-admin-products-digital-variation-combination").data("url"),
        data: $("#product_form").serialize(),
        success: function (response) {

            if (response?.combination_count > 0) {
                $("#digital-product-variation-section").html(response.view);
                $("#digital-product-single-file-upload-section").empty().html();
            } else {
                $("#digital-product-variation-section").empty().html();
                $("#digital-product-single-file-upload-section").html(response.view);
            }

            ProductVariationFileUploadFunctionality();
            deleteDigitalVariationFileFunctionality();
            reinitializeTooltips();

            try {
                setTimeout(() => {
                    initializeDocumentUpload();
                }, 100);
            } catch (error) {
            }
        },
    });
}

function deleteDigitalVariationFileFunctionality() {
    $(".digital-variation-file-delete-button").on("click", function () {
        let variantKey = $(this).data("variant");
        let productId = $(this).data("product");

        renderProductAjaxSetup();

        $.ajax({
            type: "POST",
            url: $("#route-admin-products-digital-variation-file-delete").data(
                "url"
            ),
            data: {
                product_id: productId,
                variant_key: variantKey,
            },
            success: function (response) {
                getUpdateDigitalVariationFunctionality();
                if (response.status === 1) {
                    toastMagic.success(response.message)
                } else {
                    toastMagic.error(response.message)
                }
            },
        });
    });
}

let askedForKinds = null;
let waitingForKinds = 0;

/** The table of the kinds comes anew from the server after every change that names them. What was typed into it while the answer was on its way is kept. */
function getUpdateSKUFunctionality() {
    clearTimeout(waitingForKinds);
    waitingForKinds = setTimeout(askForKinds, 180);
}

function askForKinds() {
    renderProductAjaxSetup();
    askedForKinds?.abort();
    const cells = () => [...document.querySelectorAll("#sku_combination input:not([type=hidden])")];
    const keyOf = (cell) => cell.name || `all:${cell.dataset.kAll}`;
    const asked = new Map(cells().map((cell) => [keyOf(cell), cell.value]));
    askedForKinds = $.ajax({
        type: "POST",
        url: $("#route-admin-products-sku-combination").data("url"),
        data: $("#product_form").serialize(),
        success: function (data) {
            const typed = new Map(cells().filter((cell) => asked.get(keyOf(cell)) !== cell.value).map((cell) => [keyOf(cell), cell.value]));
            const at = document.activeElement?.closest("#sku_combination") ? keyOf(document.activeElement) : null;
            $("#sku_combination").html(data.view);
            cells().forEach((cell) => {
                if (typed.has(keyOf(cell))) cell.value = typed.get(keyOf(cell));
                if (at !== null && keyOf(cell) === at) cell.focus();
            });
            updateProductQuantity();
            updateProductQuantityByKeyUp();
            let productType = $("#product_type").val();
            if (productType && productType.toString() === "physical") {
                if (data.length > 1) {
                    $("#quantity").hide();
                } else {
                    $("#quantity").show();
                }
            }
            generateSKUPlaceHolder();
            removeSymbol();
        },
    });
}

let productAddUpdateMessages = $('#product-add-update-messages');

document.addEventListener("click", async function(e) {
    if (e.target.closest(".product-add-requirements-check")) {
        Swal.fire({
            title: productAddUpdateMessages?.data('are-you-sure'),
            text: productAddUpdateMessages?.data('want-to-add'),
            icon: "warning",
            showCancelButton: true,
            cancelButtonColor: "#d33",
            confirmButtonColor: "#377dff",
            confirmButtonText: productAddUpdateMessages?.data('yes-word'),
            cancelButtonText: productAddUpdateMessages?.data('no-word'),
            reverseButtons: true,
        }).then(async (result) => {
            if (result.value) {
                let discountValue = parseFloat($("#discount").val());
                let submitStatus = 1;

                if (submitStatus === 1) {
                    let formData = new FormData(
                        document.getElementById("product_form")
                    );
                    if (!await validateFormHelper($("#product_form"))) return false;

                    renderProductAjaxSetup();
                    $.ajax({
                        type: "POST",
                        method: "POST",
                        url: $("#product_form").attr("action"),
                        data: formData,
                        contentType: false,
                        processData: false,
                        beforeSend: function () {
                            $("#loading").fadeIn();
                        },
                        success: function (data) {

                            if (data.errors) {
                                document.dispatchEvent(new CustomEvent("k-form:refused", { detail: data.errors })); // said beside the fields by areas/making.js
                                for (let i = 0; i < data.errors.length; i++) {
                                    setTimeout(() => {
                                        toastMagic.error(data.errors[i].message);
                                    }, i * 500);
                                }
                            } else {
                                $("#product_form").submit();
                            }
                        },
                        error: function (jqXHR, textStatus, errorThrown) {
                            $("#loading").fadeOut();
                        },
                        complete: function () {
                            $("#loading").fadeOut();
                            formSubmitCleanup($('#product_form'));
                        }
                    });
                }
            }
        });
    }
});

$(".delete_preview_file_input").on("click", function () {
    let parentDiv = $(this).parent().parent();
    parentDiv.find('input[type="file"]').val("");
    parentDiv.find(".image-uploader__title").html($(".image-uploader__title").data("default"));
    $(this).removeClass("delete_preview_file_input");

    let formData = new FormData(document.getElementById("product_form"));
    renderProductAjaxSetup();

    $.post({
        url: $(this).data("route"),
        data: formData,
        contentType: false,
        processData: false,
        success: function (response) {
            if (response.errors) {
                for (let i = 0; i < response.errors.length; i++) {
                    setTimeout(() => {
                        toastMagic.error(response.errors[i].message);
                    }, i * 500);
                }
            } else {
                toastMagic.success(response.message);
                parentDiv
                    .find(".image-uploader__title")
                    .html($(".image-uploader__title").data("default"));
            }
        },
    });
});
