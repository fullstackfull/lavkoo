/* What only some pages need is fetched when a page turns out to need it: a slider, a zoom, a gallery, the sheet behind an icon.
   The layout names each thing and its files in `data-things`; `window.lkNeeds("swiper")` answers a promise that is kept once they are there. */
(function (own) {
    "use strict";

    const things = JSON.parse(own.dataset.things), asked = {};
    const place = document.getElementById("on-demand");
    const fetched = (element) => new Promise((there) => { element.onload = element.onerror = there; });

    /* A sheet takes the place it always had among the others, so that what stands after it still outweighs it. */
    const sheet = (href) => {
        const link = Object.assign(document.createElement("link"), { rel: "stylesheet", href });
        const there = fetched(link);
        place ? place.before(link) : document.head.append(link);
        return there;
    };
    const script = (src) => {
        const element = Object.assign(document.createElement("script"), { src, async: false });
        const there = fetched(element);
        document.head.append(element);
        return there;
    };
    const needs = (...names) => Promise.all(names.map((name) => asked[name] = asked[name]
        || Promise.all((things[name] || []).map((file) => (/\.css(\?|$)/.test(file) ? sheet : script)(file)))));
    window.lkNeeds = needs;

    /* A plugin of jQuery that is called before it is there is fetched and then called; on a page with nothing to dress it is never fetched. */
    [["owlCarousel", "owl"], ["easyZoom", "easyzoom"]].forEach(([plugin, thing]) => {
        const standIn = function (...given) {
            if (this.length) needs(thing).then(() => jQuery.fn[plugin] !== standIn && jQuery.fn[plugin].apply(this, given));
            return this;
        };
        jQuery.fn[plugin] = standIn;
    });

    /* The question window is fetched with the first question; without it the browser asks itself. */
    if (!window.Swal) {
        const standIn = window.Swal = { fire: (...given) => needs("question").then(() => {
            if (window.Swal !== standIn) return window.Swal.fire(...given);
            const { title = "", text = "", showCancelButton = false } = given[0] || {}, words = [title, text].filter(Boolean).join("\n");
            return showCancelButton ? { value: confirm(words) } : void alert(words);
        }) };
    }

    /* The older pages name icons of four large sheets. Most of those icons are drawn by the look itself; a sheet is fetched for one that nobody has drawn. */
    const icons = { "icons-regular": "[class*='fi-rr-'], [class*='fi-br-']", "icons-solid": "[class*='fi-sr-']", "icons-panel": "[class*='tio-']", "icons-awesome": ".fa, [class^='fa-'], [class*=' fa-']" };
    const drawn = (icon) => !["none", "normal", ""].includes(getComputedStyle(icon, "::before").content) || !["none", "normal", ""].includes(getComputedStyle(icon, "::after").content);
    const look = () => {
        Object.entries(icons).forEach(([thing, which]) => {
            if (!asked[thing] && things[thing] && [...document.querySelectorAll(which)].some((icon) => !drawn(icon))) needs(thing);
        });
        if (document.querySelector("[data-lightbox]")) needs("lightbox");
        if (document.querySelector("[class*='form-advance-']")) needs("forms");
        if (document.querySelector("lk-later")) needs("later");
    };
    document.addEventListener("DOMContentLoaded", look);
    document.addEventListener("lk:start", look);
    jQuery(document).on("ajaxComplete shown.bs.modal shown.bs.dropdown", () => setTimeout(look));
})(document.currentScript);
