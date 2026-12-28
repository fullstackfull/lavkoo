"use strict";

let elementImagePathOfProductUploadIconByID = $("#image-path-of-product-upload-icon").data("path");

function colorWiseImageFunctionality(t) {
    let colors = t.val();
    let product_id = $('#product_id').val();
    let clickToUpload = $('#message-click-to-upload').data('text') ?? 'Click to upload';
    let dragAndDrop = $('#message-drag-and-drop').data('text') ?? 'Or drag and drop';
    let remove_url = $('#remove_url').val();
    let mergedColors = {};
    let colorObject = {};
    let colorImageObject = {};

    colors.forEach(function(item) {
        let clean = item.replace("#", "");
        colorObject[clean] = {'color' : clean, 'image_name' : {}};
    });

    let isCloneProductFromGallery = false;
    if ($("#clone-product-gallery").length) {
        isCloneProductFromGallery = true;
    }

    let colorImageJson = $("#color_image_json");
    if (colorImageJson.length) {
        let colorImageJsonValue = $('#color_image_json').val();
        colorImageJsonValue = colorImageJsonValue ? $.parseJSON(colorImageJsonValue) : [];
        $.each(colorImageJsonValue, function (index, item) {
            if (item.color) {
                colorImageObject[item.color] = item;
            }
        });
    }

    for (let color in colorObject) {
        mergedColors[color] = {
            ...colorObject[color],
            ...(colorImageObject[color] || {})
        };
    }

    $("#color-wise-image-section").empty().html("");
    $.each(mergedColors, function (key, colorItem) {

        let color = "color_image_" + key;
        let colorCode = "#" + key;

        let productGalleryPage = $('#product-gallery-page')?.data('page')?.toString() === 'product-gallery';

        let imagePath = "";
        if (colorItem?.image_name && colorItem?.image_name?.path) {
            imagePath = colorItem?.image_name?.path;
        }
        let maxFileSizeLimit = Number($('#imageUploadMaxSize').data('max-size') || 20);
        let colorName = $(`#colors-selector-input option[value="${colorCode}"]`).text().trim().replace(/[<>"&]/g, '');
        let keptKey = colorItem?.image_name?.key;
        // One print for each colour: its photograph, and under it the dot and the name it is bound to.
        let generateHtml =
            `<div class="upload-file k-print k-print--of-colour" style="--k-colour: ${colorCode}">
                <input type="file" name="${color}" class="single_file_input upload-file__input action-upload-color-image" aria-label="${colorName}" data-k-name="${($('#message-photo-of-a-colour').data('text') ?? ':colour').replace(':colour', colorName)}"
                    id="color-img-upload-${key}" data-index="1" data-imgpreview="additional_Image_${key}"
                    data-validation-error-msg="${inTheirWords('Only these kinds of files are allowed:')} .jpg, .jpeg, .png, .webp"
                    accept=".jpg, .webp, .png, .jpeg" data-max-size="${maxFileSizeLimit}" ${imagePath ? '' : 'required'}>
                <label for="color-img-upload-${key}" class="upload-file__wrapper">
                    <img id="additional_Image_${key}" alt="" class="upload-file-img ${imagePath ? 'd-block' : ''}" src="${imagePath}" data-default-src="${imagePath}">
                    <span class="upload-file-textbox ${imagePath ? 'd-none' : ''}"><b>${clickToUpload}</b><span>${dragAndDrop}</span></span>
                </label>
                <span class="k-print__name"><i aria-hidden="true"></i><bdi>${colorName}</bdi></span>
                ${isCloneProductFromGallery && keptKey ? `<input type="hidden" name="color_image_${key}[]" value="${keptKey}">` : ''}
                ${keptKey && productGalleryPage === false ? `<a data-by-post href="${remove_url}?id=${product_id}&name=${keptKey}&color=${key}" class="k-round k-round--small k-print__away" aria-label="${inTheirWords('Remove the picture')}">&times;</a>` : ''}
            </div>`;
        $("#color-wise-image-section").append(generateHtml);
        uploadColorImage();
    })

    $(".action-upload-color-image").on("change", function () {
        uploadColorImage(this);
    });

    $(".onerror-add-class-d-none").on("error", function () {
        $(this).addClass("d-none");
    });
}

$(".action-upload-color-image").on("change", function () {
    uploadColorImage(this);
});

function uploadColorImage(thisData = null) {
    if (thisData) {
        const acceptAttr = thisData.getAttribute("accept");
        const file = thisData.files[0];
        if (!file) return;
        if (acceptAttr) {
            const allowedExtensions = acceptAttr.split(',').map(ext => ext.trim().toLowerCase());
            const fileExtension = '.' + file.name.split('.').pop().toLowerCase();
            if (!allowedExtensions.includes(fileExtension)) {
                const errorMsg = thisData.dataset.validationErrorMsg || `${inTheirWords('Only these kinds of files are allowed:')} ${allowedExtensions.join(', ')}`;
                toastMagic.error(errorMsg);
                thisData.value = '';
                return;
            }
        }
        let maxFileSizeLimit = Number(thisData?.dataset?.maxSize || ($('#imageUploadMaxSize').data('max-size') || 20));
        let maxFileSizeLimitIAsByte = maxFileSizeLimit * 1024 * 1024;

        if (maxFileSizeLimitIAsByte && maxFileSizeLimitIAsByte < thisData.files[0]?.size) {
            toastMagic.error(`${thisData.files[0]?.name}: ${inTheirWords('The file is larger than')} ${maxFileSizeLimit} MB`);
        } else {
            setTimeout(() => {
                const previewImg = document.getElementById(thisData.dataset.imgpreview);
                if (previewImg) {
                    previewImg.setAttribute("src", window.URL.createObjectURL(thisData.files[0]));
                    previewImg.classList.remove("d-none");

                     $(thisData)
                        .closest(".upload-file")
                        .find(".product-image-edit-icon")
                        .removeClass("d-none");
                }

                try {
                    if (thisData.dataset.imgpreview?.toString() === "pre_img_viewer" && !$("#meta_image_input").val()) {
                        $("#pre_meta_image_viewer").removeClass("d-none");
                        $(".pre-meta-image-viewer")
                            .attr("src", window.URL.createObjectURL(thisData.files[0]))
                            .addClass('d-block')
                            .closest('label').find('.upload-file-textbox').addClass('d-none');
                    }
                } catch (e) {

                }
            }, 100)
        }

        if (maxFileSizeLimitIAsByte && maxFileSizeLimitIAsByte < thisData.files[0]?.size) {
            try {
                const previewImg = document.getElementById(thisData.dataset.imgpreview);
                if (previewImg) {
                    previewImg.setAttribute("src", '');
                    previewImg.classList.add("d-none");
                }
                const uploadWrapper = thisData.closest(".upload-file");
                setTimeout(() => {
                    if (uploadWrapper) {
                        resetFileUploadAllImage(uploadWrapper);
                    }
                }, 200)
            } catch (e) {}
        }
    }
}
