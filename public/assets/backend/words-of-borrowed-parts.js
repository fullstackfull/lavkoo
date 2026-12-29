"use strict";

/**
 * What a page borrows from others speaks English until the page lends it words: the list with a search, the picture that fills the screen, the calendar and the
 * field of a telephone number. It stands behind the list and the field and before what starts them, and has the words on its own tag.
 */
(function () {
    const words = document.currentScript.dataset;
    const language = document.documentElement.lang || "en";

    /** What a reader calls a country where the language data of the browser has another name for it. */
    const ALSO_CALLED = { ar: { ps: "فلسطين" } };

    if (window.jQuery?.fn.select2) {
        const say = (word) => () => words[word];
        window.jQuery.fn.select2.defaults.set("language", {
            noResults: say("nothing"),
            searching: say("loading"),
            loadingMore: say("loading"),
            search: say("search"),
            removeItem: say("remove"),
            removeAllItems: say("clear"),
        });
    }

    // The picture that fills the screen comes with a later script, and its arrows are made once the page is ready.
    window.addEventListener("load", () => window.jQuery?.(() => {
        window.lightbox?.option({ albumLabel: words.photo });
        document.querySelector(".lb-prev")?.setAttribute("aria-label", words.previous);
        document.querySelector(".lb-next")?.setAttribute("aria-label", words.next);
    }));

    // So does the list of the countries at the checkout, which is made once the page is ready.
    window.jQuery?.(() => {
        if (window.jQuery.fn.selectpicker) {
            window.jQuery.fn.selectpicker.defaults = { noneSelectedText: words.choose, noneResultsText: words.nothing };
        }
    });
    window.jQuery?.(() => {
        if (window.jQuery.fn.daterangepicker) {
            window.jQuery.fn.daterangepicker.defaultOptions = wordsOfTheCalendar();
        }
    });
    window.jQuery?.(document).on("loaded.bs.select", ({ target }) => target.closest(".bootstrap-select")?.querySelector(".bs-searchbox input")?.setAttribute("aria-label", words.search));

    /** The days a calendar writes into a field stay as the server reads them; only what is read on it changes. */
    function wordsOfTheCalendar() {
        const name = (form, day) => new Intl.DateTimeFormat(`${document.documentElement.dataset.dates || language}-u-ca-gregory`, { ...form, timeZone: "UTC" }).format(day);
        const itsOwnNames = {
            daysOfWeek: Array.from({ length: 7 }, (_, day) => name({ weekday: "narrow" }, Date.UTC(2023, 0, 1 + day))),
            monthNames: Array.from({ length: 12 }, (_, month) => name({ month: "short" }, Date.UTC(2023, month, 1))),
        };

        return {
            called: {
                "Today": words.today, "Yesterday": words.yesterday, "Last 7 Days": words.week, "Last 30 Days": words.days,
                "This Month": words.month, "Last Month": words.before, "Clear": words.empty,
            },
            locale: {
                direction: document.documentElement.dir || "ltr", applyLabel: words.apply, cancelLabel: words.cancel, customRangeLabel: words.chosen,
                ...(language.startsWith("en") ? {} : itsOwnNames),
                // A week begins with Monday in France and in Italy.
                ...(["fr", "it"].includes(language) ? { firstDay: 1 } : {}),
            },
        };
    }

    if (window.intlTelInputGlobals) {
        nameTheCountriesOfATelephoneNumber(window.intlTelInputGlobals);
    }

    function nameTheCountriesOfATelephoneNumber({ defaults, getCountryData }) {
        defaults.i18n = { searchPlaceholder: words.search, countryListAriaLabel: words.countries, selectedCountryAriaLabel: words.country };
        if (language.startsWith("en") || !Intl.DisplayNames) {
            return;
        }

        const names = new Intl.DisplayNames([language], { type: "region" });
        const english = Object.fromEntries(getCountryData().map(({ iso2, name }) => [iso2, name]));
        const called = Object.fromEntries(Object.keys(english).map((country) => [country, ALSO_CALLED[language]?.[country] ?? names.of(country.toUpperCase())]));
        Object.assign(defaults.i18n, called);

        const start = window.intlTelInput;
        window.intlTelInput = (input, options) => {
            const field = start(input, options);
            const { _filterCountries: search, _normaliseString: plain } = field;

            // A name is found without the marks that are seldom typed: «الامارات» finds «الإمارات».
            field._normaliseString = (said) => plain(said).replace(/[\u0653-\u0655]/g, "");
            // While it is searched for, a country has its English name as well.
            field._filterCountries = function (...asked) {
                this.countries.forEach((country) => { country.name = `${called[country.iso2]} ${english[country.iso2]}`; });
                search.apply(this, asked);
                this.countries.forEach((country) => { country.name = called[country.iso2]; });
            };

            return field;
        };
    }
})();
