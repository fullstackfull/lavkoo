"use strict";
$(function () {
    const form = document.querySelector(".chatting-messages-form"), talk = document.getElementById("chatting-messages-section");
    const line = document.getElementById("msgInputValue"), sends = form.querySelector("progress"), button = document.getElementById("msgSendBtn");
    const addressOf = (person) => $("#chatting-post-url").data("url") + person.data("user-id");
    const chosen = () => $(".get-ajax-message-view.active");
    let shown = chosen();

    $.ajaxSetup({ headers: { "X-XSRF-TOKEN": $('meta[name="csrf-token"]').attr("content") } });

    $("#myInput").on("input", function () {
        const sought = this.value.toLowerCase().trim();
        $(".list_filter").each(function () {
            this.hidden = !$(this).find(".lk-person__name").text().toLowerCase().includes(sought);
        });
    });

    function shopIs(person) {
        const isClosed = parseInt(person["temporary-close-status"]) === 1, isAway = parseInt(person["vacation-status"]) === 1;
        $('[data-shop-is="closed"]').prop("hidden", !isClosed);
        $('[data-shop-is="away"]').prop("hidden", isClosed || !isAway);
        form.hidden = isClosed;
    }

    /** The letters of the other shop did not come: the mark goes back to the shop whose letters and name stand there. */
    function stayWith(person) {
        if (!person.is(chosen())) return;
        person.removeClass("active");
        shown.addClass("active");
        toastr.error(inTheirWords("An unexpected error occurred. Please try again."));
    }

    $(".get-ajax-message-view").on("click", function () {
        const person = $(this), before = chosen();
        if (person.is(before)) return;
        before.removeClass("active");
        person.addClass("active").removeClass("is-new");
        $("#count-unread-messages-" + person.data("user-id")).remove();
        form.reset();
        talk.setAttribute("aria-busy", "true");
        $.get(addressOf(person)).done((answer) => {
            if (!person.is(chosen())) return;
            if (!answer.userData) return stayWith(person);
            talk.innerHTML = answer.chattingMessages;
            $(".profile-image").attr("src", answer.userData.image);
            $(".profile-name").text(answer.userData.name);
            shopIs(answer.userData);
            shown = person;
        }).fail(() => stayWith(person)).always(() => talk.removeAttribute("aria-busy"));
    });

    $(form).on("submit", function (event) {
        event.preventDefault();
        const person = chosen();
        $.ajax({
            type: "POST",
            url: addressOf(person),
            data: new FormData(form),
            processData: false,
            contentType: false,
            xhr() {
                const request = new XMLHttpRequest();
                request.upload.addEventListener("progress", (sent) => {
                    if (!sent.lengthComputable || sent.total < 200000) return;
                    sends.hidden = false;
                    sends.value = (sent.loaded / sent.total) * 100;
                });
                return request;
            },
            beforeSend() {
                button.disabled = true;
                lk.waits(button);
            },
            success(answer) {
                if (answer.errors) return answer.errors.forEach((wrong) => toastr.error(wrong.message));
                if (answer.error || String(answer.status) === "error") return toastr.error(answer.error || answer.message);
                if (person.is(chosen())) talk.innerHTML = answer.chattingMessages;
                person.find(".lk-person__last").text(line.value.trim() || person.data("word-file"));
                form.reset();
            },
            error(refusal) {
                toastr.error(refusal.status === 413 ? form.dataset.wordFailed : refusal.responseJSON?.message || inTheirWords("An unexpected error occurred. Please try again."));
            },
            complete() {
                button.disabled = false;
                lk.waits(button, false);
                sends.hidden = true;
            },
        });
    });
});
