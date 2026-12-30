"use strict";
$(document).ready(function () {
    // A key or a value of the language file may hold what a visitor typed: it is text on this screen, never markup.
    function escapeHtml(text) {
        return (text === null || text === undefined ? "" : String(text)).replace(
            /[&<>"']/g,
            function (character) {
                return {
                    "&": "&amp;",
                    "<": "&lt;",
                    ">": "&gt;",
                    '"': "&quot;",
                    "'": "&#39;",
                }[character];
            }
        );
    }

    // A key that carries the inner name of the platform or that of its maker says nothing to whoever writes the texts of a shop: the text stands there without it.
    const isNamedAfterThePlatform = (key) => /(?:^|_)lavkoo(?:_|$)|6valley|6amtech/i.test(key);
    const originalOf = (data) => data.original || (isNamedAfterThePlatform(data.key) ? data.value : String(data.key).replace(/_/g, " "));

    const sign = (path) => `<svg class="k-icon" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`;
    const isFromTheRight = document.documentElement.dir === "rtl";
    const signs = {
        suggest: sign("M11 4l1.7 5.3L18 11l-5.3 1.7L11 18l-1.7-5.3L4 11l5.3-1.7zM19 3v4M17 5h4"),
        back: sign(isFromTheRight ? "M9 5l7 7-7 7" : "M15 5l-7 7 7 7"),
        on: sign(isFromTheRight ? "M15 5l-7 7 7 7" : "M9 5l7 7-7 7"),
    };

    let getDataTable = $("#get-data-table-route-and-text");
    let dataTablePageLength = [
        getDataTable.data("page-length"),
        10,
        20,
        50,
        100,
    ];
    dataTablePageLength.sort(function (a, b) {
        return a - b;
    });
    let uniquePageLengths = dataTablePageLength.filter(function (
        value,
        index,
        self
    ) {
        return self.indexOf(value) === index;
    });

    let dataTable = $("#dataTable").DataTable({
        pageLength: getDataTable.data("page-length"),
        lengthMenu: uniquePageLengths,
        ajax: {
            type: "get",
            url: getDataTable.data("route"),
            dataSrc: "",
        },
        language: {
            info: getDataTable.data("info"),
            infoEmpty: getDataTable.data("info-empty"),
            infoFiltered: getDataTable.data("info-filtered"),
            emptyTable: getDataTable.data("empty-table"),
            search: getDataTable.data("search"),
            lengthMenu: getDataTable.data("length-menu"),
            paginate: {
                first: "",
                last: "",
                next: signs.on,
                previous: signs.back,
            },
        },
        // What is still English comes first, and everything else in the order of its file.
        order: [[0, "desc"]],
        columns: [
            {
                visible: false,
                data: "waits",
                render: function (data, type) {
                    return type === "display" ? "" : Number(data);
                },
            },
            {
                className: "k-lines__original",
                orderable: false,
                data: null,
                render: function (data, type) {
                    const original = originalOf(data);
                    if (type !== "display") {
                        return `${original} ${data.key}`;
                    }
                    const isNamed = !isNamedAfterThePlatform(data.key) && original.toLowerCase() !== String(data.key).replace(/_/g, " ").toLowerCase();
                    return `<bdi dir="ltr" lang="en">${escapeHtml(original)}</bdi>${isNamed ? `<code dir="ltr">${escapeHtml(data.key)}</code>` : ""}`;
                },
            },
            {
                className: "k-lines__written",
                orderable: false,
                data: null,
                render: function (data, type, full, meta) {
                    if (type !== "display") {
                        return data.value;
                    }
                    return `<textarea class="form-control" dir="auto" rows="1" id="value-${meta.row + 1}" aria-label="${escapeHtml(originalOf(data))}">${escapeHtml(data.value)}</textarea>`;
                },
            },
            {
                className: "k-lines__do",
                orderable: false,
                data: null,
                render: function (data, type, full, meta) {
                    if (type !== "display") {
                        return "";
                    }
                    const suggest = escapeHtml(getDataTable.data("suggest"));
                    return `<button type="button" class="k-round k-round--small autoTranslate" data-key="${escapeHtml(data.encode)}" data-index="${meta.row + 1}" aria-label="${suggest}" data-k-tip="${suggest}">${signs.suggest}</button>
                        <button type="button" class="k-btn k-btn--secondary k-btn--sm update-lang" data-key="${escapeHtml(data.encode)}" data-index="${meta.row + 1}">${escapeHtml(getDataTable.data("save"))}</button>`;
                },
            },
        ],
        createdRow: function (row, data) {
            row.classList.toggle("is-waiting", Boolean(data.waits));
        },
        initComplete: function () {
            let dataTableWrapper = $("#dataTable_wrapper");
            let dataTablesLength = dataTableWrapper.find(".dt-length");
            let dataTablesInfo = dataTableWrapper.find(".dt-info");

            if (dataTablesLength.length && dataTablesInfo.length) {
                dataTablesLength.insertBefore(dataTablesInfo);
            }
            $(".dt-paging .first, .dt-paging .last").remove();
            $(".dt-length label")
                .contents()
                .filter(function () {
                    return this.nodeType === 3;
                })
                .remove();
            $("#dataTable_wrapper .dt-layout-row:has(input[type='search'])").addClass('d-none');
        },
        drawCallback: function () {
            $(".dt-paging .first, .dt-paging .last").remove();

        },
    });

    $("[data-k-lines]").on("click", function () {
        $("[data-k-lines]").removeAttr("aria-current");
        $(this).attr("aria-current", "true");
        const asked = String($(this).attr("data-k-lines"));
        dataTable.column(0).search(asked ? `^${asked}$` : "", true, false).draw();
    });

    // A line that differs from what is stored is lit, and the keyboard saves it without leaving the field.
    $("#dataTable").on("input", "textarea", function () {
        this.closest("tr").classList.toggle("is-changed", this.value !== this.defaultValue);
    }).on("keydown", "textarea", function (event) {
        if (event.key === "Enter" && (event.ctrlKey || event.metaKey)) {
            event.preventDefault();
            this.closest("tr").querySelector(".update-lang").click();
        }
    });
});

// What the field holds is what the file holds now: the line rests, and is no longer counted among the English ones.
function theLineIsStored() {
    const line = this.closest("tr");
    const original = line.querySelector(".k-lines__original bdi").textContent;
    this.defaultValue = this.value;
    line.classList.remove("is-changed");
    if (line.classList.contains("is-waiting") && this.value.trim() !== original.trim()) {
        line.classList.remove("is-waiting");
        const left = document.querySelector("[data-k-lines-left]");
        if (left) {
            left.textContent = Math.max(0, Number(left.textContent.replace(/\D/g, "")) - 1).toLocaleString("en-US");
        }
    }
}

$(document).on("click", ".autoTranslate", function () {
    let currentElement = $(this);
    let autoTranslate = $("#get-auto-translate-route-and-text");

    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });

    $.ajax({
        url: autoTranslate.data("route"),
        method: "POST",
        data: {
            key: $(this).data("key"),
        },
        beforeSend: function () {
            $("#loading").fadeIn();
        },
        success: function (response) {
            toastMagic.success(autoTranslate.data("success-text"));
            $("#value-" + currentElement.data("index")).val(
                response.translated_data
            ).each(theLineIsStored);
        },
        complete: function () {
            $("#loading").fadeOut();
        },
    });
});

$(document).on("click", ".update-lang", function () {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });

    const translate = $("#get-translate-route-and-text");
    const field = $("#value-" + $(this).data("index"));
    const value = field.val();

    $.ajax({
        url: translate.data("route"),
        method: "POST",
        data: {
            key: $(this).data("key"),
            value: value,
        },
        beforeSend: function () {
            $("#loading").fadeIn();
        },
        success: function () {
            toastMagic.success(translate.data("success-text"));
            field.each(theLineIsStored);
        },
        complete: function () {
            $("#loading").fadeOut();
        },
    });
});

let totalMessagesOfCurrentLanguageElement = $(
    "#total-messages-of-current-language"
);
var needToTranslateCall =
    parseInt(totalMessagesOfCurrentLanguageElement.data("total")) /
    totalMessagesOfCurrentLanguageElement.data("message-group");
var translateInitValue = 0;
var translateInitSpeedValue = 1000;
$("#translating-modal-start").on("click", function () {
    $(".translating-modal-success-rate").html("0%");
    $(".translating-modal-success-bar").attr("style", "--k-part:0");
    autoTranslationFunction();
});

function autoTranslationFunction() {
    $.ajaxSetup({
        headers: {
            "X-CSRF-TOKEN": $('meta[name="_token"]').attr("content"),
        },
    });
    $.ajax({
        url: $("#get-auto-translate-all-route-and-text").data("route"),
        method: "POST",
        beforeSend: function () {
            $("#translating-modal").modal("show");
        },
        success: function (response) {
            if (response.status != 1) {
                stopTranslating(response.message);
            } else if (response.due_message != 0) {
                translateInitValue +=
                    Math.round((100 / needToTranslateCall) * 100) / 100;
                translateInitValue =
                    translateInitValue > 100 ? 100 : translateInitValue;
                $(".translating-modal-success-bar").attr(
                    "style",
                    "--k-part:" + translateInitValue
                );
                $(".translating-modal-success-rate").html(
                    parseFloat(translateInitValue.toFixed(2)) + "%"
                );
                autoTranslationFunction();
            } else {
                toastMagic.success(response.message);
                $(".translateCountSuccess").html(
                    response.translate_success_message
                );
                translateInitSpeedValue = 10;
                translatingModalSuccessRate(translateInitSpeedValue);
                translateInitSpeedValue = 1000;
                setTimeout(() => {
                    $("#translating-modal").modal("hide");
                    setTimeout(() => {
                        $("#complete-modal").modal("show");
                    }, 500);
                }, 2000);
            }
        },
        error: function (xhr) {
            stopTranslating(xhr.responseJSON?.message);
        },
    });
}

function stopTranslating(message) {
    $("#translating-modal").modal("hide");
    toastMagic.error(message);
}

function translatingModalSuccessRate(SpeedValue) {
    const translatingRateInterval = setInterval(() => {
        if (translateInitValue < 100) {
            $(".translating-modal-success-rate").html(translateInitValue + "%");
            $(".translating-modal-success-bar").attr(
                "style",
                    "--k-part:" + translateInitValue
            );
            translateInitValue++;
        }
    }, SpeedValue);
    if (SpeedValue !== translateInitSpeedValue) {
        clearInterval(translatingRateInterval);
    }
}

$('#searchLanguage').on('input', function () {
    $('#dataTable').DataTable().search(this.value).draw();
});
