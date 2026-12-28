/* Theme Studio: the component library, copy and paste, what is kept to be used again, and the panels of the left side. */
(function () {
    "use strict";
    const app = document.querySelector(".tb-app");
    const source = document.getElementById("ts-data");
    const studio = window.themeBuilder;
    if (!app || !source || !studio) return;

    const data = JSON.parse(source.textContent);
    const words = data.words.workshop;
    const editable = app.dataset.editable === "1";
    const version = Number(app.dataset.version);
    const page = app.dataset.page;
    const find = (id) => document.getElementById(id);
    const make = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };
    const say = (text) => window.toastMagic ? toastMagic.success(text) : studio.setStatus(text, "saved");
    const read = (url, query) => fetch(url + "?" + new URLSearchParams(query), { headers: { "X-Requested-With": "XMLHttpRequest" } }).then((answer) => answer.json());

    /* ---- the library -------------------------------------------------------------------------------------------------------------------------- */
    const library = find("tb-picker");
    const search = find("ts-library-search");
    const cards = [...library.querySelectorAll(".tb-card[data-type]")];
    let family = "";
    let onlyApp = false;

    function sift() {
        const sought = search.value.trim().toLowerCase();
        let shown = 0;
        cards.forEach((card) => {
            const fits = (!family || card.dataset.category === family) && (!onlyApp || card.dataset.app === "1") && (!sought || card.textContent.toLowerCase().includes(sought) || card.dataset.type.replaceAll("_", " ").includes(sought));
            card.hidden = !fits;
            shown += fits;
        });
        library.querySelectorAll(".ts-family").forEach((group) => { group.hidden = !group.querySelector(".tb-card:not([hidden])"); });
        find("ts-library-none").hidden = shown > 0;
    }
    search.addEventListener("input", sift);
    find("ts-library-app").addEventListener("change", (event) => { onlyApp = event.target.checked; sift(); });
    find("ts-families").addEventListener("click", (event) => {
        const button = event.target.closest("button[data-family]");
        if (!button) return;
        family = button.dataset.family;
        find("ts-families").querySelectorAll("button").forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
        sift();
    });
    library.addEventListener("click", (event) => {
        const tab = event.target.closest("[data-shelf]");
        if (!tab) return;
        library.querySelectorAll("[data-shelf]").forEach((other) => other.setAttribute("aria-selected", String(other === tab)));
        library.querySelectorAll("[data-shelf-of]").forEach((shelf) => { shelf.hidden = shelf.dataset.shelfOf !== tab.dataset.shelf; });
        if (tab.dataset.shelf !== "components") drawShelves();
    });

    /* ---- what is kept, and the ready-made arrangements ------------------------------------------------------------------------------------------ */
    function put(body, after) {
        return studio.settle()
            .then(() => studio.post(data.urls.put, Object.assign({ version_id: version, page, after: Number(after) || null }, body)))
            .then(studio.notify)
            .then((result) => {
                if (!result.ok) return result;
                library.classList.remove("is-open");
                say(result.body.left_out.length ? `${result.body.message} — ${words.some_sections_cannot_stand_on_this_page_and_were_left_out}: ${result.body.left_out.length}` : result.body.message);
                return studio.redrawRows(result.body.placed[0]).then(() => result);
            });
    }

    /* A whole page asks first whether it comes after what is there or takes its place. */
    function use(body, isPage) {
        const after = studio.addedAfter() || studio.section();
        if (!isPage || !studio.rows().length) return put(body, after);
        return studio.ask({
            title: words.use_this_page_layout, text: words.replacing_can_be_undone,
            buttons: [{ value: null, label: words.cancel }, { value: "replace", label: words.replace_the_sections_here }, { value: "add", label: words.add_below_them, primary: true }],
        }).then((answer) => answer.value && put(Object.assign({ replace: answer.value === "replace" }, body), null));
    }

    function partCard(part) {
        const card = make("div", "ts-part");
        card.dataset.part = part.id || part.ready;
        const text = make("div", "ts-part__text");
        text.append(make("strong", "", part.name), make("span", "", part.types.map((type) => data.labels[type] || type).join(document.documentElement.dir === "rtl" ? "، " : ", ")));
        const chips = make("div", "tb-chips");
        chips.append(make("span", "tb-chip", part.kind === "page" ? words.whole_page : words.section));
        if (part.market) chips.append(make("span", "tb-chip", data.markets[part.market] || part.market));
        text.append(chips);
        const buttons = make("div", "ts-part__buttons");
        const add = make("button", "tb-icon-btn tb-icon-btn--primary", words.add);
        add.type = "button";
        add.addEventListener("click", () => use(part.ready ? { ready: part.ready } : { part_id: part.id }, part.kind === "page"));
        buttons.append(add);
        card.append(text, buttons);
        if (part.ready) return card;
        const drop = make("button", "tb-icon-btn tb-icon-btn--danger", words.delete);
        drop.type = "button";
        drop.addEventListener("click", () => {
            if (!confirm(words.remove_this_from_the_library)) return;
            studio.post(data.urls.forget, { version_id: version, part_id: part.id }).then(studio.notify).then((result) => { if (result.ok) shelve(result.body.parts); });
        });
        buttons.append(drop);
        return card;
    }

    function shelve(parts) {
        find("ts-kept").replaceChildren(...(parts.length ? parts.map(partCard) : [make("p", "tb-hint", words.nothing_kept_yet)]));
    }
    function drawShelves() {
        read(data.urls.parts, { version_id: version }).then((answer) => {
            shelve(answer.parts || []);
            find("ts-ready").replaceChildren(...(answer.ready || []).map(partCard));
        });
    }

    function keep(kind, sections, name) {
        studio.ask({
            title: kind === "page" ? words.keep_this_page_layout : words.keep_this_section,
            text: words.kept_things_can_be_added_to_any_page,
            input: { label: words.name_it, value: name },
            buttons: [{ value: null, label: words.cancel }, { value: "ok", label: words.save, primary: true }],
        }).then((answer) => {
            if (!answer.value) return;
            studio.settle().then(() => studio.post(data.urls.keep, { version_id: version, page, kind, sections, name: answer.text })).then(studio.notify).then((result) => { if (result.ok) say(result.body.message); });
        });
    }

    /* ---- copy and paste --------------------------------------------------------------------------------------------------------------------------- */
    const POCKET = "ts-clipboard";
    const pocket = () => { try { return JSON.parse(localStorage.getItem(POCKET)); } catch (unreadable) { return null; } };
    const markPaste = () => { if (editable) find("ts-paste").disabled = !pocket(); };

    function copy() {
        const section = studio.section();
        if (!section) return;
        studio.settle().then(() => read(data.urls.take, { version_id: version, page, "sections[]": section })).then((answer) => {
            if (!answer.taken || !answer.taken.sections.length) return;
            localStorage.setItem(POCKET, JSON.stringify(answer.taken));
            markPaste();
            say(words.section_copied);
        });
    }
    const paste = () => { const taken = pocket(); if (taken) put({ taken }, studio.section()); };

    if (editable) {
        find("ts-copy").addEventListener("click", copy);
        find("ts-paste").addEventListener("click", paste);
        find("ts-keep").addEventListener("click", () => studio.section() && keep("section", [Number(studio.section())], find("tb-inspector-title").textContent.trim()));
        find("ts-keep-page")?.addEventListener("click", () => keep("page", [], ""));
        find("ts-paste-below").addEventListener("click", paste);
        document.addEventListener("keydown", (event) => {
            const key = event.key.toLowerCase();
            if (!(event.ctrlKey || event.metaKey) || !["c", "v", "d", "s"].includes(key)) return;
            if (key === "s") { event.preventDefault(); find("tb-save").click(); return; }
            if (/^(input|textarea|select)$/i.test(event.target.tagName) || event.target.isContentEditable || String(getSelection())) return;
            event.preventDefault();
            ({ c: copy, v: paste, d: () => find("tb-duplicate").click() })[key]();
        });
        window.addEventListener("storage", markPaste);
        markPaste();
    }

    /* ---- the left side: sections, pages, look ------------------------------------------------------------------------------------------------------- */
    const pages = find("ts-tab-pages");
    const settle = (isPages) => {
        document.body.classList.toggle("ts-paging", isPages);
        pages.setAttribute("aria-selected", String(isPages));
        if (isPages) {
            document.body.classList.remove("ts-looking");
            ["ts-tab-sections", "ts-tab-look"].forEach((id) => find(id).setAttribute("aria-selected", "false"));
        }
    };
    pages.addEventListener("click", () => settle(true));
    ["ts-tab-sections", "ts-tab-look"].forEach((id) => find(id).addEventListener("click", () => settle(false)));
    window.studioShelf = { use, put };
})();
