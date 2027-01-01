"use strict";

(function ($) {
    $(".profile-aside-btn").on("click", function () {
        $("#shop-sidebar, .profile-aside-overlay").toggleClass("active");
    });
    $(".profile-aside-close-btn, .profile-aside-overlay").on(
        "click",
        function () {
            $("#shop-sidebar, .profile-aside-overlay").removeClass("active");
        }
    );

    $(".stopPropagation").on("click", function (e) {
        e.stopPropagation();
    });

    try {
        $('[data-toggle="tooltip"]').tooltip();
    } catch (e) {
    }
})(jQuery);

$(document).ready(function () {
    const stickyElement = $(".bottom-sticky_ele");
    const offsetElement = $(".bottom-sticky_offset");

    if (stickyElement.length !== 0) {
        $(window).on("scroll", function () {
            const elementOffset =
                offsetElement.offset().top - $(window).height() / 1.2;
            const scrollTop = $(window).scrollTop();

            if (scrollTop >= elementOffset) {
                stickyElement.addClass("stick");
            } else {
                stickyElement.removeClass("stick");
            }
        });
    }

    getReferralCodeFromURL();
    renderOfferBarFunction("#announcement");

    /*==================================
    19: Changing svg color
    ====================================*/
    $("img.svg").each(function () {
        var $img = jQuery(this);
        var imgID = $img.attr("id");
        var imgClass = $img.attr("class");
        var imgURL = $img.attr("src");

        jQuery.get(
            imgURL,
            function (data) {
                // Get the SVG tag, ignore the rest
                var $svg = jQuery(data).find("svg");

                // Add replaced image's ID to the new SVG
                if (typeof imgID !== "undefined") {
                    $svg = $svg.attr("id", imgID);
                }
                // Add replaced image's classes to the new SVG
                if (typeof imgClass !== "undefined") {
                    $svg = $svg.attr("class", imgClass + " replaced-svg");
                }

                // Remove any invalid XML tags as per http://validator.w3.org
                $svg = $svg.removeAttr("xmlns:a");

                // Check if the viewport is set, else we gonna set it if we can.
                if (
                    !$svg.attr("viewBox") &&
                    $svg.attr("height") &&
                    $svg.attr("width")
                ) {
                    $svg.attr(
                        "viewBox",
                        "0 0 " + $svg.attr("height") + " " + $svg.attr("width")
                    );
                }
                // Replace image with new SVG
                $img.replaceWith($svg);
            },
            "xml"
        );
    });
});

function renderOfferBarFunction(sectionSelector) {
    let hideUntil = localStorage.getItem("offerBarHideUntil");
    if (hideUntil) {
        let currentTime = Date.now();
        if (currentTime < hideUntil) {
            $(sectionSelector).slideUp("fast");
        } else {
            $(sectionSelector).slideDown("fast");
            localStorage.removeItem("offerBarHideUntil");
        }
    } else {
        $(sectionSelector).slideDown("fast");
    }
}

toastr.options = {
    closeButton: false,
    debug: false,
    newestOnTop: false,
    progressBar: false,
    positionClass: "toast-top-right",
    preventDuplicates: false,
    onclick: null,
    showDuration: "300",
    hideDuration: "1000",
    timeOut: "5000",
    extendedTimeOut: "1000",
    showEasing: "swing",
    hideEasing: "linear",
    showMethod: "fadeIn",
    hideMethod: "fadeOut",
};

$(".get-currency-change-function").on("click", function () {
    let code = $(this).data("code");
    currencyChangeFunction(code);
});

function currencyChangeFunction(currency_code) {
    $.ajaxSetup({
        headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") },
    });
    $.ajax({
        type: "POST",
        url: $("#route-currency-change").data("url"),
        data: { currency_code: currency_code },
        success: function (data) {
            toastr.success(data.message);
            location.reload();
        },
        error: sayItFailed,
    });
}

// The address of the page may name the language it was opened in, for whoever came by a search. The page opens again without that word, so the choice holds.
function openAgainInTheChosenLanguage() {
    const address = new URL(location.href);
    const named = ["language", "locale"].filter((word) => address.searchParams.has(word));
    if (named.length === 0) {
        location.reload();
        return;
    }
    named.forEach((word) => address.searchParams.delete(word));
    location.replace(address.href);
}

// Each language is a link to this page in it, for whoever opens it beside this one and for a reader without scripts.
$(".change-language").on("click", function (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey) {
        return;
    }
    event.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        type: "POST",
        url: $(this).data("action"),
        data: {
            language_code: $(this).data("language-code"),
        },
        success: function (data) {
            toastr.success(data.message);
            openAgainInTheChosenLanguage();
        },
        error: sayItFailed,
    });
});

function getReferralCodeFromURL() {
    let getAuthStatus = $("#is-customer-auth-active").data("value");
    if (getAuthStatus == 0) {
        const currentUrl = new URL(window.location.href);
        const referralCodeParameter = new URLSearchParams(
            currentUrl.search
        ).get("referral_code");
        if (referralCodeParameter) {
            let referralCodeInput = $("#referral_code");
            if ($("#is-request-customer-auth-sign-up").data("value")) {
                if (referralCodeInput.length) {
                    referralCodeInput.val(referralCodeParameter);
                }
            } else {
                let redirectLink = $("#route-customer-auth-sign-up").data(
                    "url"
                );
                window.location.href =
                    redirectLink +
                    "?referral_code=" +
                    referralCodeParameter;
            }
        }
    }
}

$(".web-announcement-slideUp").on("click", function () {
    $("#announcement").slideUp(300);
    let hideUntil = Date.now() + 300000;
    localStorage.setItem("offerBarHideUntil", hideUntil);
});

$(".category-menu-toggle-btn").on("click", function () {
    $(".megamenu-wrap").toggleClass("show");
});

$(".navbar-tool-icon-box").on("click", function () {
    $(".megamenu-wrap").removeClass("show");
});

$(window).on("scroll", function () {
    $(".megamenu-wrap").removeClass("show");
});

$(".close-search-form-mobile").on("click", function () {
    $(".search-form-mobile").removeClass("active");
    // Otherwise the suggestion card lingers over the page with stale results.
    $(".search-card").hide();
});
$(".open-search-form-mobile").on("click", function () {
    $(".search-form-mobile").addClass("active");
    // The overlay is visibility:hidden until its slide transition ends, and a
    // hidden input refuses focus - wait the transition out.
    setTimeout(function () {
        $(".search-form-mobile .search-bar-input").trigger("focus");
    }, 350);
});

$(".get-view-by-onclick").on("click", function () {
    location.href = $(this).data("link");
});

$("#inputChecked").change(function () {
    if ($(this).is(":checked")) {
        $("#sign-up").removeAttr("disabled");
    } else {
        $("#sign-up").attr("disabled", "disabled");
    }
});

$(".submitVerifyForm").on("click", function () {
    let formElement = $(this).closest("form");
    formElement.attr("action", formElement.data("verify"));
    $(this).closest("form").submit();
});

$(".resendVerifyForm").on("click", function () {
    let formElement = $(this).closest("form");
    formElement.attr("action", formElement.data("resend"));
    $(this).closest("form").submit();
});

// $(".resendVerifyForm").on('click', function () {
//     $("input.otp-field").val("");
//     $.ajaxSetup({
//         headers: {
//             "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
//         },
//     });
//     $.ajax({
//         url: $(this).data("url"),
//         method: "POST",
//         dataType: "json",
//         data: {
//             user_id: $(this).data("userid"),
//         },
//         beforeSend: function () {
//             $("#loading").show();
//         },
//         success: function (data) {
//             if (data.status == 1) {
//                 let new_counter = $(".verifyCounter");
//                 let new_seconds = data.new_time;

//                 function new_tick() {
//                     let minutes = Math.floor(new_seconds / 60);
//                     let seconds = new_seconds % 60;
//                     new_seconds--;
//                     new_counter.html(
//                         minutes +
//                             ":" +
//                             (seconds < 10 ? "0" : "") +
//                             String(seconds)
//                     );
//                     if (new_seconds > 0) {
//                         setTimeout(new_tick, 1000);
//                         $(".resend-otp-button").attr("disabled", true);
//                         $(".resend_otp_custom").slideDown();
//                     } else {
//                         $(".resend-otp-button").removeAttr("disabled");
//                         new_counter.html("0:00");
//                         $(".resend_otp_custom").slideUp();
//                     }
//                 }

//                 new_tick();

//                 toastr.success($("#message-otp-sent-again").data("text"));
//             } else {
//                 toastr.error($("#message-wait-for-new-code").data("text"));
//             }
//         },
//         complete: function () {
//             $("#loading").hide();
//         },
//     });
// });

$("#customerOtpVerify").click(function () {
    $("input.otp-field").val("");
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        url: $(this).data("url"),
        method: "POST",
        dataType: "json",
        data: {
            identity: $(this).data("identity"),
        },
        beforeSend: function () {
            $("#loading").addClass("d-grid");
        },
        success: function (data) {
            if (data.status == 1) {
                let newCounter = $(".verifyCounter");
                let newSeconds = data.new_time;

                function new_tick() {
                    let minutes = Math.floor(newSeconds / 60);
                    let seconds = newSeconds % 60;
                    newCounter.html(
                        minutes +
                        ":" +
                        (seconds < 10 ? "0" : "") +
                        String(seconds)
                    );
                    if (newSeconds > 0) {
                        newSeconds--;
                        setTimeout(new_tick, 1000);
                        $(".resend-otp-button").attr("disabled", true);
                        $(".resend_otp_custom").slideDown();
                    } else {
                        $(".resend-otp-button").removeAttr("disabled");
                        newCounter.html("0:00");
                        $(".resend_otp_custom").slideUp();
                    }
                }

                new_tick();
                toastr.success(data.message);
            } else {
                toastr.error(data.message);
            }
        },
        complete: function () {
            $("#loading").removeClass("d-grid");
        },
    });
});


$(".check-password-match").on("change", function () {
    checkPasswordMatch();
});

function checkPasswordMatch() {
    let password = $("#password").val();
    let confirmPassword = $("#confirm_password").val();
    let messageElement = $("#message");
    messageElement.removeAttr("style");
    messageElement.html("");
    if (confirmPassword === "") {
        messageElement.attr("style", "color:black");
        messageElement.html($("#message-please-retype-password").data("text"));
    } else if (password === "") {
        messageElement.removeAttr("style");
        messageElement.html("");
    } else if (password !== confirmPassword) {
        messageElement.html($("#message-password-not-match").data("text"));
        messageElement.attr("style", "color:red");
    } else if (confirmPassword.length <= 6) {
        messageElement.html($("#message-password-need-longest").data("text"));
        messageElement.attr("style", "color:red");
    } else {
        messageElement.html($("#message-password-match").data("text"));
        messageElement.attr("style", "color:green");
    }
}

$(document).ready(function () {
    $("#confirm_password").keyup(checkPasswordMatch);
});

function accountImageReadURL(input) {
    if (input.files && input.files[0]) {
        let maxFileSizeLimit = Number(input?.dataset?.maxSize || ($('#imageUploadMaxSize').data('max-size') || 20)) * 1024 * 1024;
        if (!(maxFileSizeLimit && maxFileSizeLimit < input.files[0]?.size)) {
            setTimeout(function () {
                var reader = new FileReader();
                reader.onload = function (e) {
                    $("#blah").attr("src", e.target.result);
                };
                reader.readAsDataURL(input.files[0]);
            }, 1000)
        }
    }
}

$("#files").change(function () {
    accountImageReadURL(this);
});

$(".update-account-info").on("click", function () {
    $("#profile_form").submit();
});

$(".call-route-alert").on("click", function () {
    let route = $(this).data("route");
    let message = $(this).data("message");
    route_alert(route, message);
});

$(".filter-ico-button").on("click", function () {
    $(".__shop-page-sidebar").toggleClass("active");
});

$(".shop-page-sidebar-close").on("click", function () {
    $(".__shop-page-sidebar").removeClass("active");
});

$(".action-sort-shop-products-by-data").on("change", function () {
    sortShopProductsByData($(this).val());
});

$("#shop-view-chat-form").on("submit", function (e) {
    e.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        type: "post",
        url: $("#route-messages-store").data("url"),
        data: $("#shop-view-chat-form").serialize(),
        success: function (response) {
            toastr.success($("#message-send-successfully").data("text"), {
                CloseButton: true,
                ProgressBar: true,
            });
            $("#shop-view-chat-form").trigger("reset");
        },
        error: sayItFailed,
    });
});

$(".menu--caret").on("click", function (e) {
    var element = $(this).closest(".menu--caret-accordion");
    if (element.hasClass("open")) {
        element.removeClass("open");
        element.find(".menu--caret-accordion").removeClass("open");
        element.find(".card-body").slideUp(300, "swing");
    } else {
        element.addClass("open");
        element.children(".card-body").slideDown(300, "swing");
        element
            .siblings(".menu--caret-accordion")
            .children(".card-body")
            .slideUp(300, "swing");
        element.siblings(".menu--caret-accordion").removeClass("open");
        element
            .siblings(".menu--caret-accordion")
            .find(".menu--caret-accordion")
            .removeClass("open");
        element
            .siblings(".menu--caret-accordion")
            .find(".card-body")
            .slideUp(300, "swing");
    }
});

$("#seller-chat-form").on("submit", function (e) {
    e.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        type: "post",
        url: $("#route-messages-store").data("url"),
        data: $(this).serialize(),
        success: function (response) {
            toastr.success($("#message-send-successfully").data("text"), {
                CloseButton: true,
                ProgressBar: true,
            });
            $("#seller-chat-form").trigger("reset");
        },
        error: sayItFailed,
    });
});

$("#deliveryman-chat-form").on("submit", function (e) {
    e.preventDefault();
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        type: "post",
        url: $("#route-messages-store").data("url"),
        data: $(this).serialize(),
        success: function (response) {
            toastr.success($("#message-send-successfully").data("text"), {
                CloseButton: true,
                ProgressBar: true,
            });
            $("#deliveryman-chat-form").trigger("reset");
        },
        error: sayItFailed,
    });
});

$(".rating-label-wrap input[type=range]").on("change", function () {
    let ratingVal = $(this).val();
    let ratingContent = $(".rating_content_delivery_man");
    let rattingTextAreaClass = $(".text-area-class");
    let rattingMessages = $("#message-ratingContent");
    let htmlDir = $("#system-session-direction").data("value");
    let position = "left";
    if (htmlDir === "rtl") {
        position = "right";
    }
    switch (ratingVal) {
        case "1":
            ratingContent
                .text(rattingMessages.data("poor"))
                .css(position, "5px");
            rattingTextAreaClass.attr("placeholder", "");
            break;
        case "2":
            ratingContent
                .text(rattingMessages.data("average"))
                .css(position, "36px");
            rattingTextAreaClass.attr("placeholder", "");
            break;
        case "3":
            ratingContent
                .text(rattingMessages.data("good"))
                .css(position, "85px");
            rattingTextAreaClass.attr(
                "placeholder",
                rattingMessages.data("good-message")
            );
            break;
        case "4":
            ratingContent
                .text(rattingMessages.data("good2"))
                .css(position, "112px");
            rattingTextAreaClass.attr(
                "placeholder",
                rattingMessages.data("good2-message")
            );
            break;
        case "5":
            ratingContent
                .text(rattingMessages.data("excellent"))
                .css(position, "155px");
            rattingTextAreaClass.attr(
                "placeholder",
                rattingMessages.data("excellent-message")
            );
            break;
        default:
            break;
    }
});

$("#add_fund_to_wallet_form_btn").on("click", function () {
    if (!$("input[name='payment_method']:checked").val()) {
        toastr.error($("#message-select-payment-method").data("text"));
    }
});

$("#add-fund-amount-input").on("keyup", function () {
    if (!isNaN($(this).val()) && $(this).val() < 0) {
        $(this).val(0);
        toastr.error($("#message-cannot-input-minus-value").data("text"));
    }
});

$(".click-to-copy-coupon").on("click", function () {
    let copiedText = $(this).data("value");
    navigator.clipboard
        .writeText(copiedText)
        .then(function () {
            toastr.success($("#message-successfully-copied").data("text"));
        })
        .catch(function (error) {
            toastr.error($("#message-copied-failed").data("text"));
        });
});
$(document).on("click", ".click-to-copy-data-value", function () {
    let copiedText = $(this).data("value");
    // Beside the button: over an open window nothing else of the page can be selected.
    let tempTextarea = $("<textarea>");
    $(this).after(tempTextarea);
    tempTextarea.val(copiedText).select();
    document.execCommand("copy");
    tempTextarea.remove();
    const told = $("#message-successfully-copied").data("text"), word = $(this).find("[data-lk-word]");
    if (!word.length) return void toastr.success(told);
    const before = word.data("before") || word.text();
    word.data("before", before).text(told);
    setTimeout(() => word.text(before), 1800);
});


// A form may say itself what the shop answered, beside the fields it is about (lavkoo/areas/doors.js): it takes the event "lk:answer" and nothing flies over the page.
function isSaidAtTheForm(form, answer) {
    return !form.dispatchEvent(new CustomEvent("lk:answer", { bubbles: true, cancelable: true, detail: answer || {} }));
}

function sayRefusal(form, xhr) {
    const said = xhr.responseJSON || {}, words = $("#text-validate-translate").data() || {};
    const errors = Array.isArray(said.errors) ? said.errors : Object.entries(said.errors || {}).map(([field, messages]) => ({ error_code: field, message: [].concat(messages)[0] }));
    const answer = errors.length ? { errors: errors } : { error: (xhr.status < 500 && xhr.status !== 429 && said.message) || (xhr.status ? words.serverError : words.networkError) };
    if (!isSaidAtTheForm(form, { ...answer, http: xhr.status })) {
        (answer.errors || [{ message: answer.error }]).forEach(({ message }) => toastr.error(message));
    }
}

$("#customer-register-form").on("submit", function (e) {
    e.preventDefault();
    const form = this;
    $.ajax({
        type: "POST",
        url: $(this).attr("action"),
        data: $(this).serialize(),
        beforeSend: function () {
            $("#loading").addClass("d-grid");
        },
        success: function (response) {
            if (isSaidAtTheForm(form, response)) {
                return;
            }
            if (response.errors) {
                for (let index = 0; index < response.errors.length; index++) {
                    toastr.error(response.errors[index].message);
                }
            } else if (response.error) {
                toastr.error(response.error);
            } else if (response.status === 1) {
                toastr.success(response.message);
            }

            if (response?.redirect_url) {
                window.location.href = response.redirect_url;
            }
        },
        error: function (xhr) {
            sayRefusal(form, xhr);
        },
        complete: function () {
            $("#loading").removeClass("d-grid");
        },
    });
});

$(".remove-img-row-by-key").on("click", function () {
    let reviewId = $(this).data("review-id");
    let getPhoto = $(this).data("photo");
    let key = $(this).data("key");

    $.ajaxSetup({
        headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") },
    });
    $.ajax({
        type: "POST",
        url: $(this).data("route"),
        data: {
            id: reviewId,
            name: getPhoto,
        },
        success: function (response) {
            if (response.message) {
                toastr.success(response.message);
            }
            $(".img_row" + key).remove();
        },
        error: sayItFailed,
    });
});

$(".customer-account-delete-by-route").on("click", function () {
    $("#shop-sidebar").removeClass("active");
    $(".profile-aside-overlay ").removeClass("active");
    let route = $(this).data("route");
    let message = $(this).data("message");
    route_alert(route, message);
});

$(".show-instant-image").on("click", function () {
    let link = $(this).data("link");
    showInstantImage(link);
});

function showInstantImage(link) {
    $("#attachment-view").attr("src", link);
    $("#show-modal-view").modal("toggle");
}

/* A coupon is taken or refused beside its own field. Taken, the sums are drawn anew; refused, nothing on the page moves. */
$(document).on("click", "#apply-coupon-code", function () {
    const button = this, said = $("#lk-coupon-said"), field = $("#coupon-code-ajax [name=code]");
    const refuse = (words) => { said.text(words).prop("hidden", false); field.attr("aria-invalid", "true").trigger("focus"); };
    said.prop("hidden", true);
    if (!field.val().trim()) return refuse(said.data("empty"));
    $.ajax({
        type: "POST",
        url: $("#route-coupon-apply").data("url"),
        headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") },
        data: $("#coupon-code-ajax").serializeArray(),
        beforeSend: () => window.lk?.waits(button, true),
        success: function (data) {
            window.lk?.waits(button, false);
            if (!data.status) return refuse([].concat(data.messages).join(" "));
            toastr.success(data.messages);
            drawTheBasketAgain();
        },
        error(answer) {
            window.lk?.waits(button, false);
            sayItFailed(answer);
        },
    });
});

$(document).on("keydown", "#coupon-code-ajax [name=code]", function (event) {
    if (event.key === "Enter") {
        event.preventDefault();
        $("#apply-coupon-code").trigger("click");
    }
});

$(document).on("click", "[data-lk-uncoupon]", function () {
    window.lk?.waits(this, true);
    $.get(this.dataset.link, function (data) {
        toastr.success(data.messages);
        drawTheBasketAgain();
    }).fail((answer) => {
        window.lk?.waits(this, false);
        sayItFailed(answer);
    });
});

$(".password-toggle-btn").on("click", function () {
    let checkbox = $(this).find("input[type=checkbox]");
    let eyeIcon = $(this).find("i");
    checkbox.change(function () {
        if (checkbox.is(":checked")) {
            eyeIcon.removeClass("tio-hidden").addClass("tio-invisible");
        } else {
            eyeIcon.removeClass("tio-invisible").addClass("tio-hidden");
        }
    });
});

$(".filter-show-btn").on("click", function () {
    $("#shop-sidebar").toggleClass("show active");
});

$(".cz-sidebar-header .close").on("click", function () {
    $("#shop-sidebar").removeClass("show active");
});

$(".remove-address-by-modal").on("click", function () {
    let link = $(this).data("link");
    $("#remove-address-link").attr("href", link);
    $("#remove-address").modal("show");
});

var backgroundImage = $("[data-bg-img]");
backgroundImage
    .css("background-image", function () {
        return 'url("' + $(this).data("bg-img") + '")';
    })
    .removeAttr("data-bg-img")
    .addClass("bg-img");

$(".get-order-again-function").on("click", function () {
    let orderId = $(this).data("id");
    order_again(orderId);
});

function order_again(orderId) {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        type: "POST",
        url: $("#route-cart-order-again").data("url"),
        data: { order_id: orderId },
        beforeSend: function () {
            $("#loading").show();
        },
        success: function (response) {
            if (response.status === 1) {
                updateNavCart();
                toastr.success(response.message, {
                    CloseButton: true,
                    ProgressBar: true,
                    timeOut: 3000,
                });
                location.href = response.redirect_url;
                return false;
            } else if (response.status === 0) {
                toastr.warning(response.message, {
                    CloseButton: true,
                    ProgressBar: true,
                    timeOut: 2000,
                });
                return false;
            }
        },
        error: sayItFailed,
        complete: function () {
            $("#loading").hide();
        },
    });
}

(function () {
    // Header search typeahead. The old handlers fired an uncancelled GET per
    // keystroke, flashed the full-page #loading overlay on every key, and let
    // an out-of-order response paint an older query's results over a newer
    // one. One debounced, abortable request at a time instead — and the
    // suggestions gained arrow-key navigation. (A second copy of the handler
    // targeted .search-bar-input-mobile, a selector this theme never renders.)
    let searchDebounce = null;
    let searchRequest = null;

    function searchCardOf(input) {
        return input.closest(".search_form").find(".search-card");
    }

    // What a screen reader is told: whether suggestions stand open, how many there are, and which one the arrows lit.
    function sayWhatIsOpen(input, card) {
        let rows = card.find(".search-result-product");
        let isOpen = rows.length > 0 && card.css("display") !== "none";
        let lit = rows.filter(".is-active").parent();

        rows.parent().attr("aria-selected", "false");
        lit.attr("aria-selected", "true");
        input.attr("aria-expanded", isOpen ? "true" : "false");
        if (isOpen && lit.length) {
            input.attr("aria-activedescendant", lit.attr("id"));
        } else {
            input.removeAttr("aria-activedescendant");
        }
    }

    function sayWhatWasFound(input, box) {
        let said = input.closest(".search_form").find("[data-lk-found-said]");
        let count = box.find(".search-result-product").length;
        said.text(count > 0 ? said.data("words") + ": " + count : box.find(".lk-found__none b").text());
    }

    function runProductSearch(input) {
        let name = input.val();
        input.data("given-value", name);
        let card = searchCardOf(input);
        let box = card.find(".search-result-box");

        if (searchRequest) {
            searchRequest.abort();
            searchRequest = null;
        }
        // The endpoint rejects a blank name with a 422, so whitespace-only
        // input clears the box instead of asking.
        if (!name.trim().length) {
            box.empty();
            sayWhatIsOpen(input, card);
            sayWhatWasFound(input, box);
            return;
        }

        card.css("display", "block");
        searchRequest = $.get({
            url: $("#route-searched-products").data("url"),
            dataType: "json",
            data: {
                name: name,
            },
            beforeSend: function () {
                card.addClass("search-card--busy");
            },
            success: function (data) {
                box.empty().html(data.result);
                sayWhatIsOpen(input, card);
                sayWhatWasFound(input, box);
            },
            complete: function () {
                card.removeClass("search-card--busy");
                searchRequest = null;
            },
        });
    }

    $(document).on("keyup", ".search-bar-input", function (event) {
        // Navigation keys are handled in the keydown handler below and must
        // not refire the search.
        if (["ArrowDown", "ArrowUp", "Enter", "Escape"].indexOf(event.key) !== -1) {
            return;
        }
        let input = $(this);
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(function () {
            runProductSearch(input);
        }, 250);
    });

    // Arrow keys walk the suggestions and write the highlighted name into the
    // input; Enter opens the product that is lit, and searches when none is.
    // Escape puts the typed text back and closes the card.
    $(document).on("keydown", ".search-bar-input", function (event) {
        let input = $(this);
        let card = searchCardOf(input);
        let rows = card.find(".search-result-product");

        if (event.key === "Escape") {
            // A search-type input clears itself on Escape by default, which
            // would wipe the text this handler just restored.
            event.preventDefault();
            input.val(input.data("given-value"));
            card.hide();
            rows.removeClass("is-active");
            sayWhatIsOpen(input, card);
            return;
        }
        if (event.key === "Enter" && rows.filter(".is-active").length && card.is(":visible")) {
            event.preventDefault();
            window.location.assign(rows.filter(".is-active").attr("href"));
            return;
        }
        if (!rows.length || (event.key !== "ArrowDown" && event.key !== "ArrowUp")) {
            return;
        }

        event.preventDefault();
        let current = rows.index(rows.filter(".is-active"));
        let next = event.key === "ArrowDown"
            ? (current + 1) % rows.length
            : (current <= 0 ? rows.length - 1 : current - 1);
        rows.removeClass("is-active");
        let row = rows.eq(next).addClass("is-active");
        input.val(row.data("product-name"));
        sayWhatIsOpen(input, card);
        row[0].scrollIntoView({ block: "nearest" });
    });
})();

$(".clickable").click(function () {
    window.location = $(this).find("a").attr("href");
    return false;
});

function addWishlist(product_id, modalId) {
    $.ajaxSetup({
        headers: { "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content") },
    });
    $.ajax({
        url: $("#route-store-wishlist").data("url"),
        method: "POST",
        data: { product_id: product_id },
        success: function (data) {
            if (data.value == 1) {
                $(".countWishlist").html(data.count);
                $(".countWishlist-" + product_id).text(data.product_count).parent("[data-lk-counted]").prop("hidden", data.product_count < 1);
                $(".tooltip").html("");
                $(`.wishlist_icon_${product_id}`)
                    .removeClass("fa fa-heart-o")
                    .addClass("fa fa-heart")
                    .closest(".product-action-add-wishlist")
                    .toggleClass("is-on", true)
                    .attr("aria-pressed", "true")
                    .closest(".ml-fav").toggleClass("is-on", true).attr("aria-pressed", "true");
                $(".wishlist-tooltip").find(".remove").hide();
                $(".wishlist-tooltip").find(".add").show();
                $(".wishlist-tooltip").show();
                const timer = setTimeout(() => {
                    $(".wishlist-tooltip").hide();
                }, 2000);
                $(`#${modalId}`).modal("show");
                return () => clearTimeout(timer);
            } else if (data.value == 2) {
                $(".wishlist-tooltip").find(".remove").show();
                $(".wishlist-tooltip").find(".add").hide();
                $(".wishlist-tooltip").show();
                const timer = setTimeout(() => {
                    $(".wishlist-tooltip").hide();
                }, 2000);
                $(".countWishlist").html(data.count);
                $(".countWishlist-" + product_id).text(data.product_count).parent("[data-lk-counted]").prop("hidden", data.product_count < 1);
                $(`.wishlist_icon_${product_id}`)
                    .removeClass("fa fa-heart")
                    .addClass("fa fa-heart-o")
                    .closest(".product-action-add-wishlist")
                    .toggleClass("is-on", false)
                    .attr("aria-pressed", "false")
                    .closest(".ml-fav").toggleClass("is-on", false).attr("aria-pressed", "false");
                return () => clearTimeout(timer);
            } else {
                $("#login-alert-modal").modal("show");
            }
        },
        error: sayItFailed,
    });
}

$(".function-remove-wishList").on("click", function () {
    let productId = $(this).data("id");
    let modalId = $(this).data("modal");
    removeWishlist(productId, modalId);
});

function removeWishlist(productId, modalId) {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        url: $("#route-delete-wishlist").data("url"),
        method: "POST",
        data: { id: productId },
        beforeSend: function () {
            $("#loading").show();
        },
        success: function (data) {
            $(`#${modalId}`).modal("show");
            let countWishlistElement = $(".countWishlist");
            countWishlistElement.html(
                parseInt(countWishlistElement.html()) - 1
            );
            $(".tooltip").html("");
        },
        error: sayItFailed,
        complete: function () {
            $("#loading").hide();
        },
    });
}

function renderQuickViewFunction() {
    $(".action-product-quick-view").on("click", function () {
        let productId = $(this).data("product-id");
        productQuickView(productId, this.dataset.shade, this);
    });
}

$(window).on("load", function () {
    renderQuickViewFunction();
});

function productQuickView(product_id, color, pressed) {
    const waiting = window.lk && pressed && pressed.matches(".lk-btn, .btn") ? pressed : null;
    $.get({
        url: $("#route-quick-view").data("url"),
        dataType: "json",
        data: {
            product_id: product_id,
            color: color,
        },
        beforeSend: function () {
            waiting ? window.lk.waits(waiting) : $("#loading").show();
        },
        success: function (data) {
            $("#quick-view-modal").empty().html(data.view);
            renderOwlCarouselSilder();
            commonFunctionalityForProductView();
            $("#quick-view").modal("show");
        },
        error: sayItFailed,
        complete: function () {
            waiting ? window.lk.waits(waiting, false) : $("#loading").hide();
        },
    });
}

$(".action-hide-billing-address").on("click", function () {
    hideBillingAddressFunction();
});

// Apply the checkbox's initial state at load — the handler above only ran on
// click, so a default-checked box still showed the expanded billing form.
if ($("#same_as_shipping_address").length) {
    hideBillingAddressFunction();
}

function hideBillingAddressFunction() {
    let checkSameAsShipping = $("#same_as_shipping_address").is(":checked");
    if (checkSameAsShipping) {
        $("#hide_billing_address").hide();
    } else {
        $("#hide_billing_address").show();
    }
}

$(".action-billing-address-hide").on("click", function () {
    billingAddressFunction();
});

function billingAddressFunction() {


    $("#bh-0").prop("checked", true);
    $("#billing_model").collapse();
}

$(".minimum-order-amount-message").on("click", function () {
    toastr.error($(this).data("title"), {
        CloseButton: true,
        ProgressBar: true,
    });
});

function productQuickViewFunctionalityInitialize() {
    cartQuantityInitialize();
    tellWhatIsGone();

    getVariantPrice("#quick-view .add-to-cart-details-form");

    $("#quick-view .add-to-cart-details-form input")
        .off("change.quickview")
        .on("change.quickview", function () {
            getVariantPrice("#quick-view .add-to-cart-details-form");
        });

    $(document).ready(function () {
        $('[data-toggle="tooltip"]').tooltip();
        $('[data-toggle="popover"]').popover();
    });

    $(".quick-view-preview-image-by-color").on("click", function () {
        let id = $("#preview-img" + $(this).data("key"));
        $(id).click();
    });
}

$(".product-details-sticky-collapse-btn").on("click", function () {
    const isOpening = !$(".product-details-sticky-top").is(":visible");
    $(this).toggleClass("rotate-180", isOpening).attr("aria-expanded", isOpening);
    $(".product-details-sticky-top").stop(true, true).slideToggle(250);
});

function hideProductDetailsStickySection() {
    if (document.querySelector("[data-lk-show]")) return;
    $("html, body").animate({ scrollTop: 0 }, window.lk?.still() ? 0 : "slow");
    setTimeout(() => {
        $(".product-details-sticky-section").removeClass("active");
    });
}

function addToCart(
    formSelector = ".add-to-cart-details-form",
    redirect_to_checkout = false,
    url = null
) {
    const pressed = window.lk && $(formSelector).data("pressed");
    if (checkValidityForVariantPrice(formSelector)) {
        $.ajaxSetup({
            headers: {
                "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
            },
        });

        // The exist-key must come from the form being submitted: the page holds
        // several add-to-cart forms (main, sticky, quick-view), and reading the
        // document's first key routed updates at the wrong cart line.
        let existCartItem = $(formSelector).find('.product-exist-in-cart-list[name="key"]').val() || "";
        // Buy-now buttons pass data-auth as a STRING; "false" is truthy, which
        // used to send buy_now=1 on the guest path and skip the update route.
        let redirectToCheckoutValue = redirect_to_checkout.toString();
        let redirectToCheckout = redirectToCheckoutValue === "true";

        let formActionUrl = $("#route-cart-add").data("url");
        if (existCartItem !== "" && !redirectToCheckout) {
            formActionUrl = $("#route-cart-updateQuantity-guest").data("url");
        }

        const putIn = () => $.post({
            url: formActionUrl,
            data: $(formSelector)
                .serializeArray()
                .concat({
                    name: "buy_now",
                    value: redirectToCheckout ? 1 : 0,
                }),
            beforeSend: function () {
                $("[data-lk-refused]").prop("hidden", true);
                // Each button says itself that it is at work; the page stays open for the next one.
                pressed ? window.lk.waits(pressed) : $("#loading").show();
            },
            success: function (response) {
                if (response.status === 2) {
                    if (redirectToCheckoutValue !== "false") {
                        hideProductDetailsStickySection();
                        $("#buyNowModal-body").html(
                            response.shippingMethodHtmlView
                        );
                        $("#quick-view").modal("hide");
                        $("#buyNowModal").modal("show");
                        return false;
                    }
                }
                if (response.status == 1) {
                    tellTheOtherWindows();
                    // Open the cart drawer once the refreshed cart is in the DOM,
                    // so the added item is visible — unless this add is about to
                    // redirect to checkout, where a drawer would only flash. When
                    // the drawer opens it IS the confirmation, so the toast only
                    // shows on the paths where no drawer will appear.
                    let drawerWillOpen =
                        redirectToCheckoutValue !== "true" &&
                        typeof window.openCartDrawer === "function";
                    updateNavCart(function () {
                        if (drawerWillOpen) {
                            window.openCartDrawer();
                        }
                    }).fail(() => drawerWillOpen && toastr.success(response.message));
                    if (!drawerWillOpen) {
                        toastr.success(response.message, {
                            CloseButton: true,
                            ProgressBar: true,
                        });
                    }

                    let actionAddToCartBtn = $(formSelector).find(".product-add-to-cart-button");
                    $(formSelector).find('.product-exist-in-cart-list[name="key"]').val(response.in_cart_key);
                    putWord(actionAddToCartBtn, actionAddToCartBtn.data("update"));

                    // The page of a product has two forms of it, above and in the bar at its foot. What goes in from a card
                    // beside it is another product, and says nothing about the two.
                    const ownForms = $(".add-to-cart-details-form, .add-to-cart-sticky-form").not("#quick-view *");
                    if ($(formSelector).is(ownForms)) {
                        const ownButtons = ownForms.find(".product-add-to-cart-button");
                        putWord(ownButtons, ownButtons.data("update"));
                        ownForms.find('.product-exist-in-cart-list[name="key"]').val(response.in_cart_key);
                    }

                    $(".close-quick-view-modal").click();

                    if (
                        redirectToCheckoutValue === "true" &&
                        response.redirect_to_url
                    ) {
                        setTimeout(function () {
                            location.href = response.redirect_to_url;
                        }, 100);
                    } else if (redirectToCheckoutValue === "true") {
                        setTimeout(function () {
                            location.href = url;
                        }, 100);
                    }

                    return false;
                } else if (response.status == 0) {
                    if (
                        redirectToCheckoutValue !== "false" ||
                        !redirect_to_checkout
                    ) {
                        const beside = $(formSelector).closest(".product-cart-option-container").find("[data-lk-refused]");
                        if (beside.length) {
                            beside.text(response.message).prop("hidden", false);
                            return false;
                        }
                        hideProductDetailsStickySection();
                        $("#out-of-stock-modal-message").html(response.message);
                        $("#out-of-stock-modal").modal("show");
                        return false;
                    }
                }
            },
            error: sayItFailed,
            complete: function () {
                pressed ? window.lk.waits(pressed, false) : $("#loading").hide();
            },
        });
        if (!isTheBasketBusy()) return void putIn();
        if (pressed) window.lk.waits(pressed);
        whenTheBasketRests().then(putIn);
    } else {
        Swal.fire({
            type: "info",
            title: $("#message-cart").data("text"),
            text: $("#message-please-choose-all-options").data("text"),
        });
    }
}

// Bound once for the whole page: a list that is filtered brings new cards, and a quick view must not bind the cards behind it again.
$(document).on("click", ".product-add-to-cart-button", function () {
    let parentElement = $(this).closest(".product-cart-option-container");
    let productCartForm = parentElement.find(".addToCartDynamicForm");
    if (!productCartForm.length && $(this).data("product-id")) {
        productCartForm = $("<form>")
            .append($("<input>", { type: "hidden", name: "id", value: $(this).data("product-id") }))
            .append($("<input>", { type: "hidden", name: "quantity", value: $(this).data("quantity") || 1 }));
    }
    productCartForm.data("pressed", this);
    addToCart(productCartForm);
});

$(document).on("click", ".product-action-add-wishlist", function () {
    let id = $(this).data("product-id");
    addWishlist(id);
});

function commonFunctionalityForProductView() {
    $(".product-buy-now-button").on("click", function () {
        let parentForm = $(this).data("form");
        let redirectStatus = $(this).data("auth")?.toString();
        let url = $(this).data("route");
        $(parentForm ?? ".add-to-cart-details-form").data("pressed", this);
        addToCart(
            parentForm ?? ".add-to-cart-details-form",
            redirectStatus,
            url
        );
        if (redirectStatus === "false") {
            setTimeout(function () {
                location.href = url;
            }, 100);
        }
    });

    $(".product-restock-request-button").on("click", function () {
        let isLoggedIn = $(this).data("auth")?.toString();
        if (isLoggedIn === "true" || isLoggedIn === "1") {
            let parentElement = $(this).closest(
                ".product-cart-option-container"
            );
            let productCartForm = parentElement.find(".addToCartDynamicForm");
            let getFrom = $(this).data("form")?.toString();

            if (productCartForm?.length <= 0 && getFrom && getFrom !== "") {
                productCartForm = $(getFrom);
            }
            requestProductRestock(productCartForm.serializeArray(), $(".product-restock-request-button"));
        } else {
            $("#login-alert-modal").modal("show");
        }
    });
}

commonFunctionalityForProductView();

function requestProductRestock(fields, button) {
    const onItself = window.lk && button.is(".ml-cart-btn, .lk-btn");
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        url: $("#route-product-restock-request").data("url"),
        type: "POST",
        data: fields,
        beforeSend: function () {
            onItself ? button.each((index, one) => window.lk.waits(one)) : $("#loading").show();
        },
        success: function (response) {
            responseManager(response);
            button.attr("disabled", true);
            putWord(button.find(".ml-cart-btn__word, [data-lk-word]").length ? button.find(".ml-cart-btn__word, [data-lk-word]") : button, button.data("requested"));

            try {
                subscribeToNotificationTopics([response?.fcm_topic]);
            } catch (e) {
                console.log(e);
            }
        },
        error: sayItFailed,
        complete: function () {
            onItself ? button.each((index, one) => window.lk.waits(one, false)) : $("#loading").hide();
        },
    });
}

$(document).on("click", "[data-restock-of]", function () {
    if (this.dataset.auth !== "1") {
        $("#login-alert-modal").modal("show");
        return;
    }
    let productId = this.dataset.restockOf;
    requestProductRestock({ id: productId, product_variation_code: "" }, $(`[data-restock-of="${productId}"]`));
});

function checkoutFromCartList(button) {
    let orderNote = $("#order_note").val();
    $.post({
        url: $("#route-order-note").data("url"),
        data: {
            _token: $('meta[name="_token"]').attr("content"),
            order_note: orderNote,
        },
        beforeSend: () => window.lk?.waits(button, true),
        success: function (response) {
            if (response.status === 0) {
                window.lk?.waits(button, false);
                response.message.map(function (message) {
                    toastr.error(message);
                });
                // Most often it is the way of sending that was not chosen yet, and that stands further up.
                const open = [...document.querySelectorAll(".lk-ways")].find((ways) => !ways.querySelector("[aria-pressed=true]"));
                open?.scrollIntoView({ block: "center", behavior: window.lk?.still() ? "auto" : "smooth" });
                open?.querySelector("button").focus({ preventScroll: true });
            } else {
                location.href = response.redirect
                    ? response.redirect
                    : $("#route-checkout-details").data("url");
            }
        },
        error(answer) {
            window.lk?.waits(button, false);
            sayItFailed(answer);
        },
    });
}

function orderSummaryStickyFunction() {
    try {
        const stickyElement = $(".bottom-sticky3");
        const offsetElement = $(".__cart-total_sticky .proceed_to_next_button");

        const elementOffset = offsetElement.offset().top;
        const scrollTop = $(window).scrollTop();
        if (scrollTop >= elementOffset - $(window).height() + 50) {
            stickyElement.addClass("stick");
            $(".floating-btn-grp").removeClass("style-2");
        } else {
            stickyElement.removeClass("stick");
            $(".floating-btn-grp").addClass("style-2");
        }
    } catch (e) { }
}

$(window).on("resize", orderSummaryStickyFunction);
$(window).on("scroll", orderSummaryStickyFunction);

/* ---- the basket: every press is heard once on the page itself, however often its parts are drawn anew ---- */
$(document).on("click", "button.action-update-cart-quantity", function () {
    updateCartQuantity(this.dataset.cartId, this.dataset.productId, this.dataset.action, this.dataset.event);
});

$(document).on("change", "input.action-update-cart-quantity", function () {
    updateCartQuantity(this.dataset.cartId, this.dataset.productId, 0, "");
});

/* A number is a number on every keyboard: Arabic and Persian digits are read like the others. */
$(document).on("input", ".cart-qty-input, .qty_input, .product-details-cart-qty", function () {
    const digits = this.value.replace(/[\u0660-\u0669\u06F0-\u06F9]/g, (digit) => digit.charCodeAt(0) & 15).replace(/[^0-9]/g, "");
    if (this.value !== digits) this.value = digits;
});

$(document).on("click", ".action-update-cart-quantity-list", function () {
    updateCartQuantityList(this.dataset.minimumOrder, this.dataset.cartId, this.dataset.increment, this.dataset.event);
});

$(document).on("change", ".action-change-update-cart-quantity-list", function () {
    updateCartQuantityList(this.dataset.minimumOrder, this.dataset.cartId, 0, "");
});

/*
 * What is changed in the basket goes to the server one thing after the other, so the last word of the customer is the last one the server hears. A newer word about the same thing takes the
 * place of the one that still waits. The page is drawn anew only when nothing is on its way any more: until then it shows what was asked for, and after a failure what the server holds.
 */
const PIECES = ".cart-qty-input, .qty_input";
const theBasket = { words: new Map(), underWay: null, changes: 0, isStale: false, drawings: 0, readings: 0, drawer: 0, page: 0, isReloading: false, wentWell: true, whenItRests: [] };

function isTheBasketBusy() {
    return !!theBasket.underWay || theBasket.words.size > 0 || theBasket.isReloading;
}

/** `rest` waits for the finger: several presses are one word. */
function tellTheBasket(word, rest = 0) {
    clearTimeout(theBasket.words.get(word.about)?.timer);
    theBasket.words.delete(word.about);
    theBasket.words.set(word.about, word);
    theBasket.changes++;
    word.isDue = !rest;
    if (rest) word.timer = setTimeout(() => { word.isDue = true; tellTheNextWord(); }, rest);
    tellTheNextWord();
}

function forgetTheWord(about) {
    clearTimeout(theBasket.words.get(about)?.timer);
    if (theBasket.words.delete(about)) tellTheNextWord();
}

function tellTheNextWord() {
    if (theBasket.underWay) return;
    const word = [...theBasket.words.values()].find((one) => one.isDue);
    if (!word) return theBasket.words.size ? undefined : theBasketRests();
    theBasket.words.delete(word.about);
    theBasket.underWay = word;
    $("[data-lk-sums]").addClass("is-counting");
    const isHeard = () => theBasket.underWay === word && !(theBasket.underWay = null);
    $.ajax({ url: word.url, type: word.type || "POST", data: { ...whoAsks(word), ...word.data }, timeout: 30000 })
        .always(() => setTimeout(tellTheNextWord))
        .done((response) => {
            if (!isHeard()) return;
            word.heard(response);
            tellTheOtherWindows();
        })
        .fail((answer) => {
            if (!isHeard()) return;
            theBasket.wentWell = false;
            theBasket.isStale = true;
            word.failed?.();
            sayItFailed(answer);
        });
}

/** The shop is often open in two windows: what is changed in one is read anew in the other, at the latest when it is looked at again. */
const CHANGED = "lk-basket-changed";

function tellTheOtherWindows() {
    localStorage.setItem(CHANGED, `${Date.now()}-${Math.random()}`);
}

addEventListener("storage", ({ key }) => {
    if (key !== CHANGED) return;
    theBasket.isStale = true;
    if (!document.hidden) readTheBasketAnew();
});
document.addEventListener("visibilitychange", () => document.hidden || readTheBasketAnew());

function whoAsks(word) {
    return word.type === "GET" ? {} : { _token: $('meta[name="_token"]').attr("content") };
}

function theBasketRests() {
    const wentWell = theBasket.wentWell;
    if (!theBasket.drawings) $("[data-lk-sums]").removeClass("is-counting");
    theBasket.wentWell = true;
    theBasket.whenItRests.splice(0).forEach((goOn) => goOn(wentWell));
    readTheBasketAnew();
}

/** Goes on when everything has been told, and says whether all of it was taken. */
function whenTheBasketRests() {
    if (!isTheBasketBusy()) return Promise.resolve(true);
    theBasket.words.forEach((word) => { clearTimeout(word.timer); word.isDue = true; });
    const rested = new Promise((goOn) => theBasket.whenItRests.push(goOn));
    tellTheNextWord();
    return rested;
}

/** Somebody is writing a number that was not told yet: the field is not taken away under their hands. */
function isANumberBeingWritten() {
    const field = document.activeElement;
    return !!field?.matches(PIECES) && field.value !== field.defaultValue;
}

/** Draws at once, or, where something else is on its way, once everything has been heard. */
function drawWhenNothingWaits(draw, asOf = theBasket.changes) {
    if (!isTheBasketBusy() && !isANumberBeingWritten() && asOf === theBasket.changes) return draw();
    theBasket.isStale = true;
    readTheBasketAnew();
}

function readTheBasketAnew() {
    if (!theBasket.isStale || isTheBasketBusy() || isANumberBeingWritten()) return;
    theBasket.isStale = false;
    updateNavCart();
    drawTheBasketAgain(true);
}

/**
 * Who leaves the page before the last word was told: it is told all the same. The page that comes next may have been drawn before that was heard, so it says these words once more, which changes
 * nothing where they were taken, and reads the basket after them.
 */
const UNTOLD = "lk-basket-untold";

addEventListener("pagehide", () => {
    const { underWay, words } = theBasket, untold = [...(underWay && !words.has(underWay.about) ? [underWay] : []), ...words.values()];
    untold.forEach((word) => {
        const said = $.param({ ...whoAsks(word), ...word.data }), headers = { "X-Requested-With": "XMLHttpRequest" };
        clearTimeout(word.timer);
        if (word.type === "GET") return fetch(`${word.url}?${said}`, { keepalive: true, headers }).catch(() => {});
        fetch(word.url, { method: "POST", keepalive: true, headers: { ...headers, "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" }, body: said }).catch(() => {});
    });
    words.clear();
    theBasket.underWay = null;
    theBasket.whenItRests = [];
    if (untold.length) sessionStorage.setItem(UNTOLD, JSON.stringify({ at: Date.now(), words: untold.map(({ about, url, type, data }) => ({ about, url, type, data })) }));
});

function sayTheUntoldAgain() {
    const { at = 0, words = [] } = JSON.parse(sessionStorage.getItem(UNTOLD) || "{}");
    sessionStorage.removeItem(UNTOLD);
    if (Date.now() - at > 60000) return;
    words.forEach((word) => {
        if (word.data.quantity) showPieces(word.data.key, word.data.quantity);
        tellTheBasket({
            ...word,
            heard({ status }) {
                if (status == 0) theBasket.wentWell = false;
                theBasket.isStale = true;
            },
        });
    });
}

$(sayTheUntoldAgain);

/** A page out of the memory of the browser shows the basket of an earlier hour. */
addEventListener("pageshow", ({ persisted }) => {
    if (!persisted) return;
    theBasket.isStale = true;
    theBasket.isReloading = false;
    theBasket.changes++;
    sayTheUntoldAgain();
    tellTheNextWord();
});

/** A page that is opened while a number is still on its way would be drawn with the former one: it is opened when the basket rests, the checkout only when everything was taken. */
addEventListener("click", (event) => {
    const link = event.target.closest?.("a[href]");
    if (!link || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !theBasket.words.size && !theBasket.underWay) return;
    if ((link.target && link.target !== "_self") || link.hasAttribute("download") || link.origin !== location.origin || (link.href.includes("#") && link.pathname === location.pathname && link.search === location.search)) return;
    const address = link.href, isToOrder = /\/checkout-/.test(link.pathname);
    event.preventDefault();
    window.lk?.waits(link, true);
    Promise.race([whenTheBasketRests(), ...(isToOrder ? [] : [new Promise((goOn) => setTimeout(goOn, 2000, true))])]).then((wentWell) => {
        if (wentWell || !isToOrder) location.assign(address);
        // A file that is kept leaves the page where it is.
        setTimeout(() => window.lk?.waits(link, false), wentWell || !isToOrder ? 4000 : 0);
    });
});

function sayItFailed(answer) {
    if (answer?.statusText !== "abort") toastr.error(inTheirWords("An unexpected error occurred. Please try again."));
}

/** The number stands in the drawer and on the page of the basket. At the least quantity the button that takes one away takes the line away, and says so with a bin. */
function showPieces(key, quantity, isStored = false) {
    $(`.cartQuantity${key}`).each((at, field) => {
        if (isStored) field.defaultValue = quantity;
        field.value = quantity;
        field.closest(".lk-stepper")?.classList.toggle("is-the-least", quantity <= (Number(field.dataset.min) || 1) || quantity > Number(field.dataset.currentStock));
    });
}

function storedPieces(key) {
    return $(`.cartQuantity${key}`).prop("defaultValue");
}

/** The finger that takes away one after the other does not take the line with it. */
function isStillPressed(key) {
    const word = theBasket.words.get(`line-${key}`);
    return !!word && !word.isDue;
}

/** A typed number (a step of 0) is told at once, a pressed one when the finger rests. A field that was left without a number says again what it said before. */
function wantPieces(key, field, step, { url, data, draw, taken }) {
    const about = `line-${key}`, onItsWay = theBasket.words.get(about) || (theBasket.underWay?.about === about ? theBasket.underWay : null);
    const least = Number(field.data("min")) || 1, shown = parseInt(field.val());
    if (Number.isNaN(shown)) {
        showPieces(key, onItsWay?.data.quantity ?? storedPieces(key));
        return readTheBasketAnew();
    }
    let quantity = shown + Number(step);
    if (quantity < least) {
        toastr.error($("#message-minimum-order-quantity-cannot-less-than").data("text").trim() + " " + least);
        quantity = least;
    }
    showPieces(key, quantity);
    if (quantity === Number(storedPieces(key)) && theBasket.underWay?.about !== about) {
        forgetTheWord(about);
        return readTheBasketAnew();
    }
    tellTheBasket({
        about,
        url,
        data: { ...data, key, quantity },
        heard(response) {
            const isRefused = response.status == 0, isNewerWanted = theBasket.words.has(about);
            const stored = isRefused ? response.qty : quantity, at = document.activeElement;
            if (!isNewerWanted && at?.matches(`.cartQuantity${key}`) && at.value !== String(quantity)) $(`.cartQuantity${key}`).prop("defaultValue", stored).not(at).val(stored);
            else if (isNewerWanted) $(`.cartQuantity${key}`).prop("defaultValue", stored).each((at, one) => { one.value = theBasket.words.get(about).data.quantity ?? stored; });
            else showPieces(key, stored, true);
            if (isRefused) {
                theBasket.wentWell = false;
                theBasket.isStale = true;
                return toastr.error(response.message);
            }
            taken?.(response);
            drawWhenNothingWaits(() => draw(response));
        },
        failed: () => { if (!theBasket.words.has(about)) showPieces(key, storedPieces(key)); },
    }, Number(step) ? 320 : 0);
}

/** A number that was written and left without the browser telling of a change: it is told, or, where it is the stored one, the page is read that waited for it. */
$(document).on("focusout", PIECES, function () {
    const isTold = [theBasket.underWay, ...theBasket.words.values()].some((word) => word?.about === `line-${this.dataset.cartId}`);
    if (this.value !== this.defaultValue && !isTold) return $(this).trigger("change");
    setTimeout(readTheBasketAnew);
});

function takeOutOfTheBasket(key, line, draw) {
    const quantity = storedPieces(key) || 1;
    line?.classList.add("is-leaving");
    tellTheBasket({
        about: `line-${key}`,
        url: $("#route-cart-remove").data("url"),
        data: { key },
        heard(response) {
            sayItIsGone(line, quantity);
            drawWhenNothingWaits(() => {
                updateNavCart().fail(() => line?.remove());
                draw(response);
            });
        },
        failed: () => line?.classList.remove("is-leaving"),
    });
}

$(document).on("change", ".shop-head-check", function () {
    $(this).closest(".cart_information").find(".shop-item-check").prop("checked", this.checked);
    sendWhatIsTicked();
});

$(document).on("change", ".shop-item-check", function () {
    cartListQuantityUpdateInit();
    sendWhatIsTicked();
});

/** The tick of a shop follows the ticks of its goods. */
function cartListQuantityUpdateInit() {
    document.querySelectorAll(".cart_information").forEach((shop) => {
        const goods = [...shop.querySelectorAll(".shop-item-check")], head = shop.querySelector(".shop-head-check");
        if (!head) return;
        head.checked = goods.every((one) => one.checked);
        head.indeterminate = !head.checked && goods.some((one) => one.checked);
    });
}

cartListQuantityUpdateInit();

function sendWhatIsTicked() {
    const ids = $(".cart_information .shop-item-check:checked").map((at, one) => one.value).get(), ticks = () => $(".cart_information .shop-item-check");
    tellTheBasket({
        about: "ticks",
        url: $("#get-cart-select-cart-items").data("route"),
        data: { ids },
        heard(response) {
            ticks().each((at, one) => { one.defaultChecked = ids.includes(one.value); });
            drawWhenNothingWaits(() => {
                putTheBasket(response.htmlView);
                updateNavCart();
            });
        },
        failed() {
            if (theBasket.words.has("ticks")) return;
            ticks().each((at, one) => { one.checked = one.defaultChecked; });
            cartListQuantityUpdateInit();
        },
    });
}

/** What the sums say now, and how far the van has come, so that the new ones can start from there. */
function sumsOf(place) {
    const figures = {}, ways = {};
    place.querySelectorAll("[data-lk-sum]").forEach((sum) => { const figure = sum.querySelector(".lk-price__now, bdi") || sum; figures[sum.dataset.lkSum] = [figure.innerHTML, figure.textContent.trim()]; });
    place.querySelectorAll("[data-lk-freight]").forEach((way) => { ways[way.dataset.lkFreight] = way.style.getPropertyValue("--way"); });
    return { figures, ways };
}

function rollTheSums(place, before) {
    place.querySelectorAll("[data-lk-sum]").forEach((sum) => {
        const figure = sum.querySelector(".lk-price__now, bdi") || sum, said = figure.textContent.trim(), old = before.figures[sum.dataset.lkSum];
        if (!old || old[1] === said || !window.lk) return;
        figure.innerHTML = old[0];
        window.lk.roll(figure, said);
    });
    place.querySelectorAll("[data-lk-freight]").forEach((way) => {
        const there = way.style.getPropertyValue("--way"), old = before.ways[way.dataset.lkFreight];
        if (old === undefined || old === there) return;
        way.style.setProperty("--way", old);
        way.offsetWidth;
        way.style.setProperty("--way", there);
    });
}

function howToFindAgain(at) {
    if (!at) return null;
    if (at.id) return "#" + CSS.escape(at.id);
    if (at.matches(".shop-item-check")) return `.shop-item-check[value="${at.value}"]`;
    if (at.dataset.cartId) return `.${at.classList[0]}[data-cart-id="${at.dataset.cartId}"]`;
    return at.dataset.id ? `[data-cart-group="${at.dataset.cartGroup}"][data-id="${at.dataset.id}"]` : null;
}

/** The basket as the server has drawn it, in the place of the one that was there: what is written, where one stands and what was read stay. */
function putTheBasket(html) {
    const place = document.getElementById("cart-summary");
    if (!place) return;
    const before = sumsOf(place), at = place.contains(document.activeElement) ? document.activeElement : null, note = place.querySelector("#order_note"), code = place.querySelector("#coupon-code-ajax [name=code]");
    const again = howToFindAgain(at);
    place.innerHTML = html;
    if (note && place.querySelector("#order_note")) place.querySelector("#order_note").value = note.value;
    if (code && place.querySelector("#coupon-code-ajax [name=code]")) place.querySelector("#coupon-code-ajax [name=code]").value = code.value;
    if (again) place.querySelector(again)?.focus({ preventScroll: true });
    cartListQuantityUpdateInit();
    orderSummaryStickyFunction();
    rollTheSums(place, before);
}

/**
 * Asks for the page once more and puts in only what was counted anew. Where this is another page by now (nothing is left to buy) that one is opened; the page one pays on has the sum in
 * every way to pay, so it is loaded whole, after a failure only where the sum is another one. `isQuiet`: the customer was told already that something failed, and the page stays with them although it cannot be read just now.
 */
function drawTheBasketAgain(isQuiet = false) {
    const basket = document.getElementById("cart-summary"), sums = document.querySelector("[data-lk-sums]");
    if (!basket && !sums) return;
    const openAnew = () => { theBasket.isReloading = true; location.reload(); }, asOf = theBasket.changes, turn = ++theBasket.readings;
    const isPaying = /checkout-payment\/?$/.test(location.pathname), sum = (page) => page.querySelector("[data-lk-sums]")?.textContent.replace(/\s+/g, "");
    if (isPaying && !isQuiet) return openAnew();
    $("[data-lk-sums]").addClass("is-counting");
    theBasket.drawings++;
    fetch(location.href, { credentials: "same-origin" }).then((answer) => {
        if (!answer.ok) throw new Error(answer.status);
        if (new URL(answer.url).pathname !== location.pathname) return location.assign(answer.url);
        return answer.text().then((text) => turn > theBasket.page && drawWhenNothingWaits(() => {
            theBasket.page = turn;
            const page = new DOMParser().parseFromString(text, "text/html"), there = page.getElementById("cart-summary");
            if (isPaying) return sum(page) === sum(document) ? undefined : openAnew();
            if (basket && there) return putTheBasket(there.innerHTML);
            if ((page.getElementById("physical_product") || {}).value !== (document.getElementById("physical_product") || {}).value) return openAnew();
            const before = sumsOf(document);
            ["[data-lk-sums]", "[data-lk-thumb]"].forEach((part) => { const fresh = page.querySelector(part), old = document.querySelector(part); if (fresh && old) old.replaceWith(fresh); });
            orderSummaryStickyFunction();
            rollTheSums(document, before);
        }, asOf));
    }).catch(() => isQuiet || openAnew()).finally(() => {
        theBasket.drawings--;
        if (!theBasket.drawings && !isTheBasketBusy()) $("[data-lk-sums]").removeClass("is-counting");
    });
}

/** What was taken out can be put back for as long as the message stands there: by the same address and with the same choice as from the page of the product. */
function sayItIsGone(line, quantity) {
    const words = $("#message-item-has-been-removed-from-cart").data("text"), again = line && line.dataset.lkAgain;
    if (!again || !window.lk) return toastr.info(words);
    window.lk.say(words, {
        action: {
            text: inTheirWords("Undo"),
            run: () => $.post($("#route-cart-add").data("url"), Object.assign(JSON.parse(again), { quantity, buy_now: 0, _token: $('meta[name="_token"]').attr("content") }), function (response) {
                if (response.status != 1) toastr.error(response.message);
                tellTheOtherWindows();
                updateNavCart();
                drawTheBasketAgain();
            }).fail(sayItFailed),
        },
    });
}

/** Kept by its name for the pages that call it: the buttons are heard on the page itself. */
function actionCheckoutFunctionInit() {}

$(document).on("click", ".action-checkout-function", function () {
    const page = String($("#route-action-checkout-function").data("route") || "");
    if (this.classList.contains("custom-disabled")) return toastr.info(inTheirWords("Tick what you want to order first."));
    if (isTheBasketBusy()) {
        // What was changed a moment ago is told first. On the page one pays on the sum is another one then, and is read before it is paid.
        window.lk?.waits(this, true);
        return whenTheBasketRests().then((wentWell) => {
            window.lk?.waits(this, false);
            if (wentWell && page !== "checkout-payment") goOnWithTheOrder(page, this.isConnected ? this : [...document.querySelectorAll(".action-checkout-function")].find((button) => button.offsetParent) || this);
        });
    }
    goOnWithTheOrder(page, this);
});

function goOnWithTheOrder(page, button) {
    if (page === "shop-cart") {
        checkoutFromCartList(button);
    } else if (page === "checkout-details") {
        checkoutFromShipping(button);
    } else if (page === "checkout-payment") {
        checkoutFromPayment(button);
    }
}

$(document).on("change", ".action-set-shipping-id", function () {
    setShippingId($(this).val(), $(this).data("product-id"));
});

function updateNavCart(afterUpdate) {
    const asOf = theBasket.changes, turn = ++theBasket.readings;
    return $.post($("#route-cart-nav-cart").data("url"), { _token: $('meta[name="_token"]').attr("content") }, function (response) {
        // An answer that was overtaken by a later one tells of a former basket.
        if (turn > theBasket.drawer) drawWhenNothingWaits(() => {
            theBasket.drawer = turn;
            const drawer = document.getElementById("cart_items"), again = drawer?.contains(document.activeElement) ? howToFindAgain(document.activeElement) : null;
            $(drawer).html(response.data);
            if (again) drawer.querySelector(again)?.focus({ preventScroll: true });
        }, asOf);
        if (typeof afterUpdate === "function") afterUpdate();
    });
}

/* Said beside the button where the page keeps a place for it, in a window where it does not. */
function refuseTheQuantity(container, words) {
    const beside = container.find("[data-lk-refused]");
    beside.length
        ? beside.text(words).prop("hidden", false)
        : Swal.fire({ icon: "error", title: $("#message-cart").data("text"), text: words });
}

function cartQuantityInitialize() {
    // off/on with a namespace: this runs again on every quick-view open, and
    // the plain .click() bindings used to stack — N opens meant a single tap
    // moved the quantity N+1 times.
    $(".btn-number").off("click.kqty").on("click.kqty", function (e) {
        e.preventDefault();
        let fieldName = $(this).attr("data-field");
        let type = $(this).attr("data-type");
        let productType = $(this).data("producttype");
        let input = $("input[name='" + fieldName + "']");
        let productContainer = $(this).closest(
            ".product-cart-option-container"
        );
        let currentVal = parseInt(productContainer.find(".input-number").val());
        if (!isNaN(currentVal)) {
            if (type == "minus") {
                if (
                    currentVal >
                    productContainer.find(".input-number").attr("min")
                ) {
                    productContainer
                        .find(".input-number")
                        .val(currentVal - 1)
                        .change();
                }
                if (
                    parseInt(productContainer.find(".input-number").val()) ==
                    productContainer.find(".input-number").attr("min")
                ) {
                    $(this).attr("disabled", true);
                }
            } else if (type == "plus") {
                if (
                    currentVal <
                    productContainer.find(".input-number").attr("max") ||
                    productType === "digital"
                ) {
                    productContainer
                        .find(".input-number")
                        .val(currentVal + 1)
                        .change();
                } else {
                    refuseTheQuantity(productContainer, $("#message-sorry-stock-limit-exceeded").data("text"));
                    productContainer
                        .find(".btn-number")
                        .val(productContainer.find(".btn-number").attr("max"));
                    productContainer.find(".btn-number").attr("disabled", true);
                }

                if (
                    parseInt(input.val()) ==
                    productContainer.find(".input-number").attr("max") &&
                    productType === "physical"
                ) {
                    $(this).attr("disabled", true);
                }
            }
        } else {
            productContainer.find(".input-number").val(0);
        }
    });

    $(".input-number").off("focusin.kqty").on("focusin.kqty", function () {
        $(this).data("oldValue", $(this).val());
    });

    $(".input-number").off("change.kqty").on("change.kqty", function () {
        let productType = $(this).data("producttype");
        let minValue = parseInt($(this).attr("min"));
        let maxValue = parseInt($(this).attr("max"));
        let valueCurrent = parseInt($(this).val());
        let name = $(this).attr("name");
        let productContainer = $(this).closest(
            ".product-cart-option-container"
        );
        productContainer.find("[data-lk-refused]").prop("hidden", true);
        if (valueCurrent >= minValue) {
            $(
                ".btn-number[data-type='minus'][data-field='" + name + "']"
            ).removeAttr("disabled");
        } else {
            refuseTheQuantity(productContainer, $("#message-minimum-order-quantity-cannot-less-than").data("text").trim() + " " + minValue);
            $(".input-number").val($(".input-number").attr("min"));
        }
        if (productType === "digital" || valueCurrent <= maxValue) {
            $(".btn-number[data-type='plus'][data-field='" + name + "']"
            ).removeAttr("disabled");
        } else {
            refuseTheQuantity(productContainer, $("#message-sorry-stock-limit-exceeded").data("text"));
            productContainer
                .find(".input-number")
                .val(productContainer.find(".input-number").attr("max"));
        }
    });

    $(".input-number").keydown(function (e) {
        if (
            $.inArray(e.keyCode, [46, 8, 9, 27, 13, 190]) !== -1 ||
            (e.keyCode == 65 && e.ctrlKey === true) ||
            (e.keyCode >= 35 && e.keyCode <= 39)
        ) {
            return;
        }
        if (
            (e.shiftKey || e.keyCode < 48 || e.keyCode > 57) &&
            (e.keyCode < 96 || e.keyCode > 105)
        ) {
            e.preventDefault();
        }
    });
}

function debounce(func, delay) {
    let debounceTimer;
    return function () {
        let context = this;
        let args = arguments;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => func.apply(context, args), delay);
    };
}
let currentPriceRequest = null;
const debouncedGetVariantPrice = debounce(getVariantPrice, 300);

$(".add-to-cart-details-form input").on("input change", () => {
    debouncedGetVariantPrice(".add-to-cart-details-form");
});

$(".add-to-cart-sticky-form input").on("input change", () => {
    debouncedGetVariantPrice(".add-to-cart-sticky-form");
});



/* How many of a line are wanted: read from where it was changed, and told to the server. */
function updateCartQuantity(cart_id, product_id, action, event) {
    const field = $(`#cart_items .cartQuantity${cart_id}`), shown = parseInt(field.val());
    if (event === "minus" && (!field.length || shown <= (Number(field.data("min")) || 1) || shown > field.data("current-stock"))) {
        return isStillPressed(cart_id) ? undefined : cartItemRemoveFunction(cart_id);
    }
    wantPieces(cart_id, field, action, {
        url: $("#route-cart-updateQuantity-guest").data("url"),
        data: { product_id },
        draw(response) {
            const drawer = $("#cart_items"), write = (selector, text) => drawer.find(selector).each((at, one) => window.lk ? window.lk.roll(one, text) : $(one).text(text));
            write(".cart_total_amount, .cart-total-price", response.total_price);
            Object.entries(response["price_of_each_line"] || { [cart_id]: response["discount_price"] }).forEach(([line, price]) => write(`.discount_price_of_${line}`, price));
            write(".total_discount", response["total_discount_price"]);
            const way = drawer.find("[data-lk-freight]"), isFree = response.free_delivery_status.amount_need <= 0;
            way.toggleClass("is-there", isFree).css("--way", isFree ? 100 : response.free_delivery_status.percentage);
            write(".free_delivery_amount_need", response.free_delivery_status.amount_need_written);
            drawTheBasketAgain();
        },
        taken: (response) => $('.product-exist-in-cart-list[name="key"]').val(response.in_cart_key),
    });
}

function cartItemRemoveFunction(key) {
    takeOutOfTheBasket(key, document.querySelector(`#cart_items [data-lk-line="${key}"]`), (response) => {
        getUpdateProductAddUpdateCartBtn(response);
        drawTheBasketAgain();
    });
}

function getUpdateProductAddUpdateCartBtn(response) {
    try {
        let productInfo = $(".product-generated-variation-code");
        let productVariantExist = false;

        response?.cartList?.map(function (item, index) {
            if (
                productInfo.data("product-id") == item?.id &&
                productInfo.val() == item?.variant
            ) {
                productVariantExist = true;
            }
        });

        if (!productVariantExist) {
            let actionAddToCartBtn = $(".product-add-to-cart-button");
            putWord(actionAddToCartBtn, actionAddToCartBtn.data("add"));
            $('.product-exist-in-cart-list[name="key"]').val("");
        }
    } catch (e) { }
}

$(".add-to-cart-details-form").on("submit", function (event) {
    event.preventDefault();
});

// The debounced input/change bindings above are the only variant_price
// triggers; a second, un-debounced pair used to fire here as well, sending
// two requests for every option or quantity change.

let checkFirstTimeVariant = true;
function quantitiesChosen() {
    return $(".product-details-cart-qty").map((_, field) => $(field).val()).get().join();
}

// What was chosen when the first question still without an answer was asked: a question that replaces another one keeps it.
let quantitiesBeforeTheAnswer = null;

// The answer names the quantity it was asked for: a quantity chosen while it was on its way stands.
function showTheQuantityOfTheAnswer(formSelector, response) {
    if (!response?.quantity_changed_since) {
        $(formSelector).find(".product-details-cart-qty").val(response?.in_cart_quantity);
    }
}

/* Less and more are free again, and less only where there is less to be had. */
function freeTheSteps() {
    $(".btn-number").each(function () {
        const many = $(this).closest(".product-cart-option-container").find(".input-number");
        $(this).attr("disabled", $(this).data("type") === "minus" && parseInt(many.val()) <= (parseInt(many.attr("min")) || 1));
    });
}

function getVariantPrice(formSelector = ".add-to-cart-details-form") {
    $(".btn-number").attr("disabled", false);
    if (checkValidityForVariantPrice(formSelector)) {
        $.ajaxSetup({
            headers: {
                "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
            },
        });

        if (currentPriceRequest) {
            currentPriceRequest.abort();
        }

        quantitiesBeforeTheAnswer ??= quantitiesChosen();
        currentPriceRequest = $.ajax({
            type: "POST",
            url: $("#route-cart-variant-price").data("url"),
            data: $(formSelector).serializeArray().concat([
                {
                    name: "is_first_check",
                    value: checkFirstTimeVariant ? 1 : 0
                }
            ]),
            beforeSend: function () {
                $(".btn-number").attr("disabled", true);
            },
            success: function (response) {
                response.quantity_changed_since = quantitiesBeforeTheAnswer !== quantitiesChosen();
                quantitiesBeforeTheAnswer = null;
                if (formSelector === ".add-to-cart-sticky-form" || checkFirstTimeVariant) {
                    checkFirstTimeVariant = false;
                }
                updateProductDetailsTopSection(formsAnsweredBy(formSelector), response);
                if (!String(formSelector).startsWith("#quick-view")) {
                    updateProductDetailsBottomSection(".add-to-cart-sticky-form", response);
                }
                applyVariantStockLimit(response);
                if (response?.discount_amount > 0) {
                    if (response?.discount_type === "flat") {
                        $(formSelector).find(".discounted_badge").html(`${response?.discount}`);
                    } else {
                        $(formSelector).find(".discounted_badge").html(`- ${response?.discount}`);
                    }
                    $(formSelector).find(".discounted-badge-element").removeClass("d-none");
                } else {
                    $(formSelector).find(".discounted-badge-element").addClass("d-none");
                }

                if (response.quantity_changed_since) {
                    getVariantPrice(formSelector);
                }
                formsAnsweredBy(formSelector).each((_, form) => form.dispatchEvent(new CustomEvent("lk:price")));

            },
            complete: function (request, reason) {
                if (reason !== "abort") freeTheSteps();
            },
            error: function (request, reason) {
                currentPriceRequest = null;
                if (reason !== "abort") {
                    quantitiesBeforeTheAnswer = null;
                }
            },
        });
    }
}


/**
 * Re-limit the quantity box to the stock of the variant the customer just chose.
 *
 * The page renders max="{{ $product->current_stock }}" — the product's TOTAL stock across every
 * variant. So on a product with 8 small and 2 large, choosing "large" still offered up to 10. The
 * server does refuse it (CartManager checks the variant's own qty), so nothing oversells; the cost
 * is that the page invites a quantity it is about to reject, and the customer only finds out after
 * pressing Add to cart.
 *
 * The variant response already carries the right number — it was simply never applied. Digital
 * products report 100 rather than a stock level, which is the existing convention and is left alone.
 */
function applyVariantStockLimit(response) {
    var available = parseInt(response?.quantity);
    if (isNaN(available)) {
        return;
    }

    $(".product-details-cart-qty").each(function () {
        var $input = $(this);
        $input.attr("max", available);

        // Clamp a quantity that was valid for the previous variant but is not for this one, so the
        // box can never sit on a value the server will reject.
        var current = parseInt($input.val());
        var minimum = parseInt($input.attr("min")) || 1;
        if (!isNaN(current) && current > available) {
            $input.val(available > 0 ? Math.max(minimum, available) : minimum);
        }
    });
}

$(".product-details-cart-qty").on("keypress keyup input", function (event) {
    if (parseInt($(this).val()) > $(this).attr("max")) {
        event.preventDefault();
        $(this).val($(this).attr("min") ?? 1);
        return false;
    }
});

$(".product-quantity-minus").on("click", function () {
    $(this).attr("disabled", true);
});

$(".product-quantity-plus").on("click", function () {
    $(this).attr("disabled", true);
});

function checkValidityForVariantPrice(formSelector) {
    return (
        $(formSelector).find("input[name=quantity]").val() > 0 &&
        checkAddToCartValidity(formSelector)
    );
}

let isBottomSectionUpdated = false;

/* What cannot be had of a product is crossed out where it is chosen, and the title over a row says which one is chosen. */
function tellWhatIsGone() {
    if (!window.lk || !window.lk.costOf) return;
    $(".add-to-cart-details-form, .add-to-cart-sticky-form").each(function () {
        const source = this.querySelector("[data-lk-told]") || document.querySelector(".lk-product [data-lk-told]");
        if (!source) return;
        const told = JSON.parse(source.textContent);
        const chosen = (name) => (this.querySelector(`[name="${CSS.escape(name)}"]:checked`) || {}).value || "";
        this.querySelectorAll(".lk-kind input[type=radio]").forEach((option) => {
            const cost = window.lk.costOf(told, (name) => name === option.name ? option.value : chosen(name));
            const isGone = Boolean(cost) && !cost.is_there, label = option.nextElementSibling, head = option.closest(".lk-kind").querySelector(".lk-kind__head");
            const marks = [label.querySelector("[data-lk-gone]"), option.checked && head.querySelector("[data-lk-gone]")];
            label.classList.toggle("is-gone", isGone);
            marks.filter(Boolean).forEach((mark) => mark.hidden = !isGone);
            const picked = option.checked && head.querySelector("[data-lk-picked]");
            if (picked && label.dataset.title) picked.textContent = label.dataset.title;
        });
    });
}
$(window).on("load", tellWhatIsGone);
$(document).on("change", ".lk-kind input[type=radio]", () => setTimeout(tellWhatIsGone));

/* A price as the server wrote it, put where the old one stands: its figures roll to it where the look has figures that do. */
function putPrice(places, amount) {
    if (!window.lk && document.readyState !== "complete") return void $(window).one("load", () => putPrice(places, amount));
    places.each((index, place) => window.lk && place.classList.contains("lk-price__now")
        ? window.lk.roll(place, amount ?? "")
        : $(place).html(amount ?? ""));
}

/* What a button says, beside its icon where it has a place for the word. */
function putWord(buttons, word) {
    if (word === undefined) return;
    buttons.each((index, button) => $(button.querySelector("[data-lk-word]") || button).html(word));
}

/* What is chosen, in the words of the page: the answer of the server tells it as the code the stock is kept under. */
function chosenInWords(formSelector, response) {
    const picked = [...formsAnsweredBy(formSelector).first().find(".lk-kind input[type=radio]:checked")]
        .map((option) => (option.labels[0]?.dataset.title || option.labels[0]?.querySelector("bdi")?.textContent || "").trim())
        .filter(Boolean);
    return picked.length ? picked.join(document.documentElement.lang === "ar" ? "\u060c " : ", ") : response?.variation_code;
}

/* The page of a product and the window over it hold forms of one name: what is chosen in the one is not written into the other. */
function formsAnsweredBy(formSelector) {
    return String(formSelector).startsWith("#quick-view") ? $("#quick-view .add-to-cart-details-form") : $(".add-to-cart-details-form").not("#quick-view *");
}

function updateProductDetailsBottomSection(formSelector, response) {
    let productDetailsStickySection = $(".product-details-sticky-section");
    putPrice($(".product-bottom-section-price"), response?.price);

    $(formSelector).find(".product-details-cart-qty").attr("max", response?.quantity);
    showTheQuantityOfTheAnswer(formSelector, response);

    productDetailsStickySection.find(".discounted-unit-price").html(response?.discounted_unit_price);
    productDetailsStickySection.find(".product-total-unit-price").html(response?.discount_amount > 0 ? response?.total_unit_price : "");
    productDetailsStickySection.find(".product-details-sticky-color-name").html(response?.color_name ? `(${response?.color_name})` : "");

    productDetailsStickySection.find(".product-generated-variation-code").val(response?.variation_code);
    productDetailsStickySection.find(".product-generated-variation-text").text(chosenInWords(formSelector, response));

    if (response?.discount_amount > 0) {
        productDetailsStickySection.find(".discounted_badge").html(`- ${response?.discount}`);
        productDetailsStickySection.find(".discounted-badge-element").removeClass("d-none");
    } else {
        productDetailsStickySection.find(".discounted-badge-element").addClass("d-none");
    }
    let actionAddToCartBtn = $(formSelector).find(".product-add-to-cart-button");
     let topAddToCartBtn = $('.add-to-cart-details-form').find(".product-add-to-cart-button");
    if (response?.in_cart_status === 1) {
        $(formSelector).find('.product-exist-in-cart-list[name="key"]').val(response?.in_cart_key);
        putWord(actionAddToCartBtn, actionAddToCartBtn.data("update"));
        putWord(topAddToCartBtn, topAddToCartBtn.data("update"));
    } else {
        $(formSelector).find('.product-exist-in-cart-list[name="key"]').val(response?.in_cart_key);
        putWord(actionAddToCartBtn, actionAddToCartBtn.data("add"));
    }
    if (response?.product_type?.toString() === "physical") {
        let productRestockRequestButton = $(formSelector).find(
            ".product-restock-request-button"
        );
        $('[data-lk-stands="there"]').prop("hidden", response?.quantity <= 0);
        $('[data-lk-stands="gone"]').prop("hidden", response?.quantity > 0);
        if (response?.quantity <= 0) {
            $(formSelector).find(".product-restock-request-section").prop("hidden", false);
            productRestockRequestButton.removeAttr("disabled");
            $(formSelector).find(".product-add-and-buy-section").prop("hidden", true);
        } else {
            $(formSelector).find(".product-restock-request-section").prop("hidden", true);
            $(formSelector).find(".product-add-and-buy-section").prop("hidden", false);
        }
        if (response?.restock_request_status) {
            putWord(productRestockRequestButton, productRestockRequestButton.data("requested"));
            productRestockRequestButton.attr("disabled", true);
        } else {
            putWord(productRestockRequestButton, productRestockRequestButton.data("default"));
        }
    }
}

function updateProductDetailsTopSection(formSelector, response) {
    $(formSelector).find(".product-details-chosen-price-section").removeClass("d-none");
    putPrice($(formSelector).find(".product-details-chosen-price-amount"), response?.price);


    $(formSelector).find(".product-details-cart-qty").attr("max", response?.quantity);

    if (response?.product_type?.toString() === "physical") {
        let productRestockRequestButton = $(formSelector).find(".product-restock-request-button");
        if (response?.quantity <= 0) {
            $(formSelector).find(".product-restock-request-section").prop("hidden", false);
            productRestockRequestButton.removeAttr("disabled");
            $(formSelector).find(".product-add-and-buy-section").prop("hidden", true);
        } else {
            $(formSelector).find(".product-restock-request-section").prop("hidden", true);
            $(formSelector).find(".product-add-and-buy-section").prop("hidden", false);
        }
        if (response?.restock_request_status) {
            putWord(productRestockRequestButton, productRestockRequestButton.data("requested"));
            productRestockRequestButton.attr("disabled", true);
        } else {
            putWord(productRestockRequestButton, productRestockRequestButton.data("default"));
        }
    }

    showTheQuantityOfTheAnswer(formSelector, response);
    $(formSelector).find(".product-generated-variation-code").val(response?.variation_code);
    $(formSelector).find(".product-generated-variation-text").text(chosenInWords(formSelector, response));

    putPrice($(formSelector).find(".discounted-unit-price"), response?.discounted_unit_price);
    $(formSelector).find(".product-total-unit-price").html(response?.discount_amount > 0 ? response?.total_unit_price : "");

    let actionAddToCartBtn = $(formSelector).find(".product-add-to-cart-button");
    if (response?.in_cart_status === 1) {
        $(formSelector).find('.product-exist-in-cart-list[name="key"]').val(response?.in_cart_key);
        putWord(actionAddToCartBtn, actionAddToCartBtn.data("update"));
    } else {
        $(formSelector).find('.product-exist-in-cart-list[name="key"]').val(response?.in_cart_key);
        putWord(actionAddToCartBtn, actionAddToCartBtn.data("add"));
    }

    if (
        $(formSelector).find(".product-details-cart-qty").attr("min") <
        parseFloat($(formSelector).find(".product-details-cart-qty").val())
    ) {
        setTimeout(() => {
            $(formSelector).find(".btn-number[data-type='minus'][data-field='quantity']").removeAttr("disabled");
        }, 1000);
    } else {
        $(formSelector).find(".btn-number[data-type='minus'][data-field='quantity']").attr("disabled", true);
    }
}
document.addEventListener('change', function(e){
    const t = e.target;
    if (!t.matches('input[type="radio"][name="color"], input[type="radio"][name="variant_key"], input[type="radio"][name^="choice_"]') || t.closest("#quick-view")) return;

    const val = (t.value || '').toLowerCase();
    const name = t.name;
    const isSticky = t.id && t.id.startsWith('sticky-');

    let selector;
    if (isSticky) {
        selector = 'input[type="radio"][name="' + name + '"]:not([id^="sticky-"], #quick-view *)';
    } else {
        selector = 'input[id^="sticky-"][name="' + name + '"]';
    }
    let match = Array.from(document.querySelectorAll(selector)).find(i => (i.value || '').toLowerCase() === val);
    if (!match && name === "color" && !isSticky) {
        const code = val.replace('#','');
        match = document.querySelector('input[id^="sticky-"][id$="-color-' + code + '"]');
    }
    if (match) match.checked = true;
});
function checkAddToCartValidity(formSelector = ".add-to-cart-details-form") {
    var names = {};
    $(formSelector)
        .find("input:radio")
        .each(function () {
            names[$(this).attr("name")] = true;
        });
    var count = 0;
    $.each(names, function () {
        count++;
    });

    if ($(formSelector).find("input:radio:checked").length == count) {
        return true;
    }
    return false;
}

$(".image-preview-before-upload").on("change", function () {
    let getElementId = $(this).data("preview");
    $(getElementId).attr("src", window.URL.createObjectURL(this.files[0]));
    $(getElementId).removeClass("d-none");
    $(getElementId)
        .closest(".custom_upload_input")
        .find(".placeholder-image")
        .css("opacity", "0");
});

$(document).on("ready", function () {
    if ($(".image-preview-before-upload").length) {
        $(".image-preview-before-upload").each(function () {
            if ($(this).data("image")) {
                let getElementId = $(this).data("preview");
                $(getElementId).attr("src", $(this).data("image"));
                $(getElementId).removeClass("d-none");
                $(getElementId)
                    .closest(".custom_upload_input")
                    .find(".placeholder-image")
                    .css("opacity", "0");
            }
        });
    }
});

$("#vendor-remember-input-checked").on("change", function () {
    if ($(this).is(":checked")) {
        $("#apply").removeAttr("disabled");
    } else {
        $("#apply").attr("disabled", "disabled");
    }
});

$("#exampleInputPassword, #exampleRepeatPassword").on("keyup", function () {
    let password = $("#exampleInputPassword").val();
    let passwordRepeat = $("#exampleRepeatPassword").val();
    if (password != "" && passwordRepeat != "") {
        if (password.toString() === passwordRepeat.toString()) {
            $(".pass").hide();
        } else {
            $(".pass").show();
        }
    } else {
        $(".pass").hide();
    }
});

$(".alert-insufficient-loyalty-point").on("click", function () {
    let message = $(this).data("insufficient-point");
    toastr.error(message);
});

/*
 * Which network a share button is for, taken from the endpoint it posts to.
 *
 * Every share button in the shop went through this one handler and sent the bare canonical URL, so
 * a share that arrived without a Referer — which is most of them, from a messaging app — came back
 * as (direct) and the share buttons looked like they produced nothing.
 */
function shareNetworkOf(endpoint) {
    let host = String(endpoint || "").split("/")[0].toLowerCase();

    if (host.indexOf("facebook") !== -1) return "facebook";
    if (host.indexOf("twitter") !== -1 || host === "x.com") return "twitter";
    if (host.indexOf("linkedin") !== -1) return "linkedin";
    if (host.indexOf("whatsapp") !== -1) return "whatsapp";
    if (host.indexOf("telegram") !== -1 || host === "t.me") return "telegram";
    if (host.indexOf("pinterest") !== -1) return "pinterest";
    if (host.indexOf("reddit") !== -1) return "reddit";

    return host.split(".")[0] || "social";
}

/* Tag a link this shop is handing out, without touching one that is already tagged or foreign. */
function taggedShareUrl(rawUrl, network) {
    let parsed;

    try {
        parsed = new URL(rawUrl, window.location.origin);
    } catch (error) {
        return rawUrl;
    }

    if (parsed.origin !== window.location.origin) {
        return rawUrl;
    }

    // A referral link already says where it came from, and that is the more specific truth.
    if (!parsed.searchParams.has("utm_source")) {
        parsed.searchParams.set("utm_source", network);
        parsed.searchParams.set("utm_medium", "social");
        parsed.searchParams.set("utm_campaign", "share_button");
    }

    return parsed.toString();
}

$(document).on("click", ".share-on-social-media", function (e) {
    e.preventDefault();
    let social = $(this).data("social-media-name");
    let url = taggedShareUrl($(this).data("action"), shareNetworkOf(social));
    let width = 600,
        height = 400,
        left = (screen.width - width) / 2,
        top = (screen.height - height) / 2;

    window.open(
        "https://" + social + encodeURIComponent(url),
        "Popup",
        "toolbar=0,status=0,width=" +
        width +
        ",height=" +
        height +
        ",left=" +
        left +
        ",top=" +
        top
    );
});


var directionFromSession = $("#direction-from-session").data("value");
directionFromSession = directionFromSession ? directionFromSession : "ltr";

const themeDirection = $("html").attr("dir");

function renderOwlCarouselSilder() {
    var sync1 = $("#sync1");
    var sync2 = $("#sync2");
    var thumbnailItemClass = ".owl-item";
    var slides = sync1
        .owlCarousel({
            startPosition: 12,
            items: 1,
            loop: false,
            margin: 0,
            mouseDrag: true,
            touchDrag: true,
            pullDrag: false,
            scrollPerPage: true,
            autoplayHoverPause: false,
            nav: false,
            dots: false,
            rtl: themeDirection && themeDirection.toString() === "rtl",
        })
        .on("changed.owl.carousel", syncPosition);

    function syncPosition(el) {
        var owl_slider = $(this).data("owl.carousel");
        var loop = owl_slider.options.loop;

        if (loop) {
            var count = el.item.count - 1;
            var current = Math.round(el.item.index - el.item.count / 2 - 0.5);
            if (current < 0) {
                current = count;
            }
            if (current > count) {
                current = 0;
            }
        } else {
            var current = el.item.index;
        }

        var owl_thumbnail = sync2.data("owl.carousel");
        var itemClass = "." + owl_thumbnail.options.itemClass;

        var thumbnailCurrentItem = sync2
            .find(itemClass)
            .removeClass("synced")
            .eq(current);
        thumbnailCurrentItem.addClass("synced");

        if (!thumbnailCurrentItem.hasClass("active")) {
            var duration = 500;
            sync2.trigger("to.owl.carousel", [current, duration, true]);
        }
    }

    var thumbs = sync2
        .owlCarousel({
            startPosition: 12,
            items: 4,
            loop: false,
            margin: 10,
            autoplay: false,
            nav: false,
            dots: false,
            rtl: themeDirection && themeDirection.toString() === "rtl",
            responsive: {
                576: {
                    items: 4,
                },
                768: {
                    items: 4,
                },
                992: {
                    items: 4,
                },
                1200: {
                    items: 5,
                },
                1400: {
                    items: 5,
                },
            },
            onInitialized: function (e) {
                var thumbnailCurrentItem = $(e.target)
                    .find(thumbnailItemClass)
                    .eq(this._current);
                thumbnailCurrentItem.addClass("synced");
            },
        })
        .on("click", thumbnailItemClass, function (e) {
            e.preventDefault();
            var duration = 500;
            var itemIndex = $(e.target).parents(thumbnailItemClass).index();
            sync1.trigger("to.owl.carousel", [itemIndex, duration, true]);
        })
        .on("changed.owl.carousel", function (el) {
            var number = el.item.index;
            var owl_slider = sync1.data("owl.carousel");
            owl_slider.to(number, 500, true);
        });
    sync1.owlCarousel();
}

renderOwlCarouselSilder();

function findCountryObject(data) {
    return data.find((obj) => obj.types && obj.types.includes("country"));
}

$(".close-element-onclick-by-data").on("click", function () {
    $($(this).data("selector")).slideUp("slow").fadeOut("slow");
});
$(".password-check").on("keyup keypress change click", function () {
    let password = $(this).val();
    let passwordError = $(".password-error");
    let passwordErrorMessage = $("#password-error-message");
    switch (true) {
        case password.length < 8:
            passwordError
                .html(passwordErrorMessage.data("max-character"))
                .removeClass("d-none");
            break;
        case !/[a-z]/.test(password):
            passwordError
                .html(passwordErrorMessage.data("lowercase-character"))
                .removeClass("d-none");
            break;
        case !/[A-Z]/.test(password):
            passwordError
                .html(passwordErrorMessage.data("uppercase-character"))
                .removeClass("d-none");
            break;
        case !/\d/.test(password):
            passwordError
                .html(passwordErrorMessage.data("number"))
                .removeClass("d-none");
            break;
        case !/[@.#$!%*?&]/.test(password):
            passwordError
                .html(passwordErrorMessage.data("symbol"))
                .removeClass("d-none");
            break;
        default:
            passwordError.addClass("d-none").empty();
    }
});

function setEqualHeight(slides) {
    let maxHeight = 0;

    slides.forEach((slide) => {
        slide.style.height = "";
        if (slide.offsetHeight > maxHeight) {
            maxHeight = slide.offsetHeight;
        }
    });

    slides.forEach((slide) => {
        slide.style.height = maxHeight + "px";
    });
}

$(".footer-slider").owlCarousel({
    margin: 10,
    items: 3,
    // responsiveClass: true,
    nav: false,
    dots: false,
    loop: false,
    autoplay: false,
    rtl: themeDirection && themeDirection.toString() === "rtl",
    autoHeight: true,
    responsive: {
        768: {
            items: $(".footer-slider")?.data('item') ?? 4,
            margin: 40,
        },
    },
});

$(".footer-top-slider").owlCarousel({
    margin: 20,
    items: 2,
    nav: false,
    dots: false,
    loop: false,
    autoplay: false,
    responsiveClass: true,
    rtl: themeDirection && themeDirection.toString() === "rtl",
    autoHeight: true,
    responsive: {
        500: {
            items: 3,
        },
        768: {
            items: 4,
        },
    },
});
// $(".footer-top-slider").each(function(){
//     let maxItems = $(this).data('slide-items');
//     $(this).owlCarousel({
//         autoplay: true,
//         margin: 20,
//         nav: true,
//         navText:
//             directionFromSession === "rtl"
//                 ? [
//                     "<i class='czi-arrow-right'></i>",
//                     "<i class='czi-arrow-left'></i>",
//                 ]
//                 : [
//                     "<i class='czi-arrow-left'></i>",
//                     "<i class='czi-arrow-right'></i>",
//                 ],
//         dots: false,
//         autoplayHoverPause: true,
//         rtl: directionFromSession === "rtl",

//         responsive: {
//             500: {
//                 items: 3,
//                 loop: maxItems > 3
//             },
//             768: {
//                 items: 4,
//                 loop: maxItems > 4
//             },
//         },
//     });
// })

function sameHeight() {
    setEqualHeight(
        document.querySelectorAll(
            ".footer-slider-container .footer-slider .owl-item"
        )
    );
    setEqualHeight(document.querySelectorAll(".footer-top-slider .owl-item"));
}

sameHeight();

$(window).on("resize", sameHeight);

$(".promotional-banner-slider").owlCarousel({
    margin: 20,
    items: 1,
    nav: true,
    dots: false,
    loop: true,
    rtl: themeDirection && themeDirection.toString() === "rtl",
    responsive: {
        768: {
            items: 2,
            nav: true,
            dots: false,
            loop: true,
        },
    },
});

function playAudio() {
    document.getElementById("myAudio").play();
}

$(window).on("load", function () {
    $(".upload-file__input").on("change", function () {
        if (this.files && this.files[0]) {
            let reader = new FileReader();
            let img = $(this)
                .siblings(".upload-file__img")
                .find("img")
                .removeAttr("hidden");
            $(this)
                .siblings(".upload-file__img")
                .find(".temp-img-box")
                .remove();

            reader.onload = function (e) {
                img.attr("src", e.target.result);
            };

            reader.readAsDataURL(this.files[0]);
        }
    });
});

function downloadFileUsingFileUrl(url) {
    fetch(url)
        .then((response) => {
            if (!response.ok) throw new Error(response.status);
            return response.blob();
        })
        .then((blob) => {
            const filename = url.split("?")[0].split("/").pop();
            const blobUrl = window.URL.createObjectURL(new Blob([blob]));
            const link = document.createElement("a");
            link.href = blobUrl;
            link.setAttribute("download", filename);
            document.body.appendChild(link);
            link.click();
            link.parentNode.removeChild(link);
        })
        .catch(sayItFailed);
}

$(".getDownloadFileUsingFileUrl").on("click", function () {
    let getLink = $(this).data("file-path");
    downloadFileUsingFileUrl(getLink);
});
$(".sidebar-overlay").on("click", function () {
    $(".cz-sidebar").removeClass("show active");
});


$(".otp-login-btn").on("click", function () {
    $(this).addClass("d-none");
    $(".manual-login-btn").removeClass("d-none");
    $(".manual-login-items").addClass("d-none");
    $(".otp-login-items").removeClass("d-none");
    $(".phone-input-with-country-picker").attr("required", true);
    $(".auth-email-input").attr("required", false);
    $(".auth-password-input").attr("required", false);
    $(".auth-login-type-input").val("otp-login");
});

$(".manual-login-btn").on("click", function () {
    $(this).addClass("d-none");
    $(".otp-login-btn").removeClass("d-none");
    $(".otp-login-items").addClass("d-none");
    $(".manual-login-items").removeClass("d-none");
    $(".phone-input-with-country-picker").attr("required", false);
    $(".auth-email-input").attr("required", true);
    $(".auth-password-input").attr("required", true);
    $(".auth-login-type-input").val("manual-login");
});

$(".customer-centralize-login-form").on("submit", async function (event) {
    event.preventDefault();
    const form = this;

    $.ajax({
        url: $(this).attr("action"),
        method: $(this).attr("method"),
        data: $(this).serialize(),
        beforeSend: function () {
            $("#loading").show();
        },
        success: function (response) {
            if (!isSaidAtTheForm(form, response)) {
                responseManager(response);
            }
        },
        error: function (xhr) {
            sayRefusal(form, xhr);
        },
        complete: function () {
            $("#loading").hide();
        },
    });
});

function responseManager(response) {
    if (response.status === "success") {
        if (response.message) {
            toastr.success(response.message);
        }
        if (response?.redirectRoute) {
            location.href = response.redirectRoute;
        } else if (response?.redirect_url) {
            location.href = response?.redirect_url;
        }
    } else if (response.status === "error") {
        if (response.message) {
            toastr.error(response.message);
        }
    } else if (response.status === "warning") {
        if (response.message) {
            toastr.warning(response.message);
        }
    }

    if (response.errors) {
        for (let index = 0; index < response.errors.length; index++) {
            toastr.error(response.errors[index].message, {
                CloseButton: true,
                ProgressBar: true,
            });
        }
    } else if (response.error) {
        toastr.error(response.error, {
            CloseButton: true,
            ProgressBar: true,
        });
    }

    if (response?.reload && !response?.redirectRoute && !response?.redirect_url) {
        location.reload();
    }
}

$(".clean-phone-input-value").on("input", function () {
    $(this).val($(this).val().replace(/\s/g, ""));
});

function productRestockStockLimitStatus(response) {
    let mainElement = $(".product-restock-stock-alert");
    mainElement.find(".title").text(response?.title);
    mainElement.find(".image").attr("width", 50).attr("src", response?.image);
    mainElement.find(".message").text(response?.body);
    mainElement.find(".product-link").removeAttr("data-link");
    mainElement.find(".product-link").attr("data-link", response?.route);
    mainElement.addClass("active");
    setTimeout(() => {
        mainElement.removeClass("active");
    }, 100000);
}

$(".product-restock-stock-close").on("click", function () {
    $(".product-restock-stock-alert").removeClass("active");
});

$('.only-integer-input-field').on("keypress keyup change", function (event) {
    let inputValue = $(this).val();
    if (event.type === "keypress" && (event.which < 48 || event.which > 57) && event.which !== 46) {
        event.preventDefault();
    }
    if ((inputValue.match(/\./g) || []).length > 1) {
        $(this).val(inputValue.slice(0, inputValue.lastIndexOf('.')));
    }
    $(this).val(inputValue.replace(/[^0-9.]/g, '').replace(/(\..*)\./g, '$1'));
});

$('.form-loading-button-form').on('submit', function () {
    $(this).find('[type="submit"]').addClass('active-loading').attr('disabled', true);
    $(this).find('.form-cancel-button').attr('disabled', true);
});
// The page comes back from the memory of the browser as it was left.
addEventListener("pageshow", ({ persisted }) => {
    if (persisted) $('.form-loading-button-form').find('[type="submit"], .form-cancel-button').removeClass('active-loading').attr('disabled', false);
});

//  ---- tooltip control fr chatting
function isElementVisibleInContainer($el, $container) {
    const el = $el[0];
    const container = $container[0];

    const elRect = el.getBoundingClientRect();
    const containerRect = container.getBoundingClientRect();

    return (
        elRect.top >= containerRect.top &&
        elRect.bottom <= containerRect.bottom
    );
}

function updateTooltipsBasedOnVisibility() {
    try {
        const $container = $('#chatting-messages-section');
        $container.find('[data-toggle="tooltip"]').each(function () {
            const $el = $(this);
            const isVisible = isElementVisibleInContainer($el, $container);

            const tooltipInstance = bootstrap.Tooltip.getInstance(this);

            if (isVisible) {
                if (!tooltipInstance) {
                    new bootstrap.Tooltip(this);
                }
            } else {
                if (tooltipInstance) {
                    tooltipInstance.dispose();
                }
            }
        });
    } catch (e) {
    }
}

$(document).ready(function () {
    updateTooltipsBasedOnVisibility();

    $('#chatting-messages-section').on('scroll', function () {
        updateTooltipsBasedOnVisibility();
    });

    // ---- swipper slider and zoom
    function initSliderWithZoom() {
        const shown = document.querySelector(".lk-product [data-lk-show]");
        if (shown) {
            (shown.classList.contains("has-many") ? window.lkNeeds("swiper") : Promise.resolve()).then(() => showPhotographs(".lk-product .quickviewSlider2", ".lk-product .quickviewSliderThumb2", ".lk-product .swiper-quickview-button-next", ".lk-product .swiper-quickview-button-prev"));
            return;
        }

        $(".easyzoom").each(function () {
            $(this).easyZoom();
        });

        if (typeof Swiper === "undefined") {
            if (window.lkNeeds && document.querySelector(".quickviewSlider2")) {
                window.lkNeeds("swiper").then(function () {
                    if (typeof Swiper !== "undefined") initSliderWithZoom();
                });
            }
            return;
        }

        new Swiper(".quickviewSlider2", {
            slidesPerView: 1,
            spaceBetween: 10,
            loop: false,
            thumbs: {
                swiper: new Swiper(".quickviewSliderThumb2", {
                    spaceBetween: 10,
                    slidesPerView: 'auto',
                    watchSlidesProgress: true,
                    navigation: {
                        nextEl: ".swiper-quickview-button-next",
                        prevEl: ".swiper-quickview-button-prev",
                    },
                }),
            },
        });
    }
    initSliderWithZoom();
});

/*
 * The photographs of a product, one at a time: by finger, by the two arrows, by the keys and by the small ones beside them. A mouse sees
 * each closer where it lies. A finger does not: the magnifier would hold the page under it.
 */
function showPhotographs(main, thumbs, next, previous) {
    const frame = document.querySelector(main);
    if (!frame) return;
    const show = frame.closest("[data-lk-show]"), many = show.classList.contains("has-many"), small = [...document.querySelectorAll(`${thumbs} [data-lk-photo]`)];
    const tell = (at) => {
        const now = show.querySelector("[data-lk-photo-now]");
        if (now) now.textContent = at + 1;
        small.forEach((one, place) => place === at ? one.setAttribute("aria-current", "true") : one.removeAttribute("aria-current"));
        const line = small[at] && small[at].closest(".quickviewSliderThumb2");
        if (line) {
            const own = small[at].getBoundingClientRect(), all = line.getBoundingClientRect();
            line.scrollBy({ top: own.top + own.height / 2 - all.top - all.height / 2, left: own.left + own.width / 2 - all.left - all.width / 2, behavior: window.lk?.still() ? "auto" : "smooth" });
        }
    };
    if (many && typeof Swiper === "undefined") return;
    // One photograph alone needs no slider.
    const pictures = many ? new Swiper(main, {
        initialSlide: Number(show.dataset.opening) || 0,
        slidesPerView: 1,
        spaceBetween: 24,
        keyboard: { enabled: true, onlyInViewport: true },
        navigation: { nextEl: next, prevEl: previous },
        a11y: { prevSlideMessage: $(previous).attr("aria-label"), nextSlideMessage: $(next).attr("aria-label") },
        on: { slideChange: (moved) => tell(moved.activeIndex) },
    }) : { activeIndex: 0, slideTo: () => {} };
    tell(pictures.activeIndex);
    small.forEach((one, place) => one.addEventListener("click", () => pictures.slideTo(place)));
    if (matchMedia("(hover: hover) and (pointer: fine)").matches) $(frame).find(".easyzoom").easyZoom();
    $(frame).on("click", ".easyzoom a", function (event) {
        event.preventDefault();
        if (this.dataset.lkPage) location.href = this.dataset.lkPage;
    });

    // The photograph of a shade comes with the shade.
    $(show.closest(".modal-body") || ".lk-product, .product-details-sticky").on("change", 'input[name="color"]', function () {
        const place = [...frame.querySelectorAll(".swiper-slide")].findIndex((slide) => slide.dataset.color && slide.dataset.color.toLowerCase() === this.value.replace("#", "").toLowerCase());
        if (place !== -1) pictures.slideTo(place);
    });
}

// --- Text Descrition toggle bases on char limit ---
$(function () {
    let seeMoreText = $('#see-more-less').data('see-more') || 'See More';
    let seeLessText = $('#see-more-less').data('see-less') || 'See Less';

    $('.review-wrapper').each(function () {

        let wrapper = $(this);
        let textEl = wrapper.find('.review-des');
        let button = wrapper.find('.see_more_btn');
        let limit = parseInt(wrapper.attr('data-char-limit')) || 150;

        let fullText = $.trim(textEl.text());

        if (fullText.length <= limit) return;

        let shortText = fullText.substring(0, limit) + '...';

        textEl.data('full', fullText);
        textEl.data('short', shortText);

        textEl.text(shortText);
        button.text(seeMoreText).removeClass('d-none');
    });


    $(document).on('click', '.see_more_btn', function () {

        let btn = $(this);
        let wrapper = btn.closest('.review-wrapper');
        let textEl = wrapper.find('.review-des');

        if (btn.hasClass('open')) {
            textEl.text(textEl.data('short'));
            btn.removeClass('open').text(seeMoreText);
        } else {
            textEl.text(textEl.data('full'));
            btn.addClass('open').text(seeLessText);
        }

    });

});

document.addEventListener("keydown", function (event) {
    const input = event.target;

    if (!input.classList.contains("only-number-input-with-decimal-point")) {
        return;
    }
    if (
        event.key === "Backspace" ||
        event.key === "Delete" ||
        event.key === "ArrowLeft" ||
        event.key === "ArrowRight" ||
        event.key === "Tab"
    ) {
        return;
    }
    if (event.key === "." && input.value.includes(".")) {
        event.preventDefault();
        return;
    }
    if (!/^[0-9.]$/.test(event.key)) {
        event.preventDefault();
    }
});
