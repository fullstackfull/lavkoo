/* Theme Studio: the look panel, undo and redo, and what the preview shows only to whoever is editing. The builder's own script keeps sections and blocks. */
(function () {
    "use strict";
    const app = document.querySelector(".tb-app");
    const source = document.getElementById("ts-data");
    const studio = window.themeBuilder;
    if (!app || !source || !studio) return;

    const data = JSON.parse(source.textContent);
    const words = data.words;
    const editable = app.dataset.editable === "1";
    const frame = document.getElementById("tb-frame");
    const find = (id) => document.getElementById(id);
    const make = (tag, className, text) => {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    };
    const remembered = {
        read: (key) => { try { return sessionStorage.getItem("ts-" + key); } catch (unavailable) { return null; } },
        write: (key, value) => { try { sessionStorage.setItem("ts-" + key, value); } catch (unavailable) { /* it only saves a click */ } },
    };

    let look = data.look;
    let surface = app.dataset.channel === "customer_app" ? "app" : "web";
    let group = remembered.read("group") || "colors";
    let palette = "light";
    let mode = remembered.read("mode") || "";

    /* ---- the preview ------------------------------------------------------------------------------------------------------------------------------ */
    const page = () => { try { return frame && frame.contentDocument; } catch (foreign) { return null; } };

    function dress() {
        const inside = page();
        const sheet = inside && inside.getElementById("lk-experience");
        // While the page is still arriving it may have its head and no body yet: it is asked for again instead.
        if (!sheet || !inside.body) return false;
        sheet.textContent = look.css;
        Object.entries(look.attributes).forEach(([name, value]) => inside.body.setAttribute(name, value));
        const root = inside.documentElement;
        root.dataset.lkMode = root.dataset.kTheme = mode || (look.web.appearance.color_mode === "dark" ? "dark" : "light");
        root.dataset.lkMotion = matchMedia("(prefers-reduced-motion: reduce)").matches ? "off" : look.web.motion.level;
        return true;
    }

    /* What the page is written with, and not only dressed in. */
    const WRITTEN = ["card_pictures", "shades", "sold_out", "page_shades", "option_prices"];

    const redraws = (before, after) => before.web.appearance.allow_toggle !== after.web.appearance.allow_toggle
        || WRITTEN.some((part) => before.web.components[part] !== after.web.components[part])
        || (before.web.motion.level === "off") !== (after.web.motion.level === "off");

    function wear(next) {
        const before = look;
        look = next;
        if (redraws(before, next) || !dress()) studio.refreshPreview();
        paintHistoryless();
    }

    function playMotion() {
        const inside = page();
        if (!inside) return;
        inside.querySelectorAll(".lk-rise").forEach((item) => item.classList.remove("lk-rise", "is-in"));
        const view = frame.contentWindow.innerHeight;
        const cards = [...inside.querySelectorAll(".ml-card, .ml-cat-tile, .lk-wall__plate, .ml-hero__cap, .tbs-usp_strip li")].filter((card) => {
            const box = card.getBoundingClientRect();
            return box.bottom > 0 && box.top < view && box.width > 0;
        });
        cards.forEach((card, order) => {
            card.style.setProperty("--lk-order", String(Math.min(order, 6)));
            card.classList.add("lk-rise");
        });
        void inside.body.offsetHeight;
        frame.contentWindow.requestAnimationFrame(() => cards.forEach((card) => card.classList.add("is-in")));
    }

    /* Slots that draw nothing are shown here and nowhere else: they are put into this frame by this script, never into the page the server sends. */
    function showEmptySlots() {
        const inside = page();
        const host = inside && inside.querySelector("[data-tb-section]");
        if (!editable || !host || app.dataset.page === "header" || app.dataset.page === "footer") return;
        const style = inside.createElement("style");
        style.textContent = ".ts-empty{display:flex;align-items:center;justify-content:center;gap:.5rem;width:min(100% - 32px,1200px);min-height:72px;margin:12px auto;padding:12px 20px;"
            + "border:1.5px dashed #8a9a90;border-radius:18px;background:rgb(255 255 255 / .55);color:#33473d;font:500 14px/1.6 inherit;cursor:pointer;text-align:center}"
            + ".ts-add{position:absolute;z-index:9;inset-inline-start:50%;bottom:-16px;width:32px;height:32px;margin-inline-start:-16px;border:2px solid #fff;border-radius:50%;background:#1E5B4C;"
            + "color:#fff;font:700 18px/1 system-ui;cursor:pointer;opacity:0;transition:opacity .15s}[data-tb-section]:hover>.ts-add,.ts-add:focus-visible{opacity:1}";
        inside.head.append(style);
        let last = null;
        document.querySelectorAll("#tb-structure .tb-item").forEach((item) => {
            const drawn = inside.querySelector(`[data-tb-section="${item.dataset.id}"]`);
            if (drawn) {
                last = drawn;
                if (editable) {
                    const add = inside.createElement("button");
                    add.type = "button";
                    add.className = "ts-add";
                    add.textContent = "+";
                    add.setAttribute("aria-label", words.add_after);
                    add.addEventListener("click", (event) => {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                        studio.openPicker(item.dataset.id);
                    }, true);
                    drawn.append(add);
                }
                return;
            }
            if (item.dataset.visible !== "1") return;
            const slot = inside.createElement("div");
            slot.className = "ts-empty";
            slot.setAttribute("role", "button");
            slot.tabIndex = 0;
            slot.textContent = item.querySelector(".tb-item__label").textContent.trim() + " — " + words.empty_slot;
            slot.addEventListener("click", () => { openSections(); studio.selectSection(item, false); });
            slot.addEventListener("keydown", (event) => { if (event.key === "Enter") slot.click(); });
            if (last) last.after(slot); else host.before(slot);
            last = slot;
        });
        inside.querySelectorAll("[data-tb-section]").forEach((section) => section.addEventListener("click", (event) => {
            if (!event.target.closest(".ts-add")) openSections();
        }, true));
    }

    if (frame) {
        frame.addEventListener("load", () => { if (look.web) dress(); showEmptySlots(); });
        if (page() && page().readyState === "complete" && page().body && page().body.children.length) { dress(); showEmptySlots(); }
    }

    /* A desktop is shown at a desktop's width and made to fit, so the page answers with its desktop arrangement however narrow this column is. */
    const DESKTOP = 1280;
    const stage = document.querySelector(".tb-stage");
    function fit() {
        if (!stage || !frame) return;
        const room = stage.clientWidth;
        const scale = stage.dataset.device === "desktop" && room < DESKTOP ? room / DESKTOP : 1;
        frame.style.cssText = scale === 1 ? "" : `width:${DESKTOP}px;height:${stage.clientHeight / scale}px;transform:scale(${scale});transform-origin:0 0;position:absolute;left:0;top:0;`;
    }
    if (stage && window.ResizeObserver) {
        new ResizeObserver(fit).observe(stage);
        new MutationObserver(fit).observe(stage, { attributes: true, attributeFilter: ["data-device"] });
    }

    /* What opens from the bar and under the shop closes when something else is pressed, and with Escape. */
    const drops = ".tb-drop[open], .tb-note[open]";
    document.addEventListener("click", (event) => document.querySelectorAll(drops).forEach((drop) => { if (!drop.contains(event.target) || event.target.closest(".tb-jump")) drop.open = false; }));
    document.addEventListener("keydown", (event) => {
        const drop = event.key === "Escape" && document.querySelector(drops);
        if (!drop) return;
        drop.open = false;
        drop.querySelector("summary").focus();
    });
    window.addEventListener("blur", () => { if (document.activeElement === frame) document.querySelectorAll(drops).forEach((drop) => { drop.open = false; }); });

    find("ts-mode").querySelectorAll("button").forEach((button) => {
        const mark = () => button.setAttribute("aria-pressed", String((mode || "light") === button.dataset.mode));
        button.addEventListener("click", () => {
            mode = button.dataset.mode;
            remembered.write("mode", mode);
            find("ts-mode").querySelectorAll("button").forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
            dress();
        });
        mark();
        button.hidden = !look.web;
    });
    find("ts-language").addEventListener("change", (event) => {
        const address = new URL(frame.src);
        if (event.target.value) address.searchParams.set("studio_language", event.target.value); else address.searchParams.delete("studio_language");
        frame.src = address.toString();
    });

    /* ---- saving --------------------------------------------------------------------------------------------------------------------------------- */
    let timer = null;
    let waiting = 0;

    /* What this draft says itself, never what it only inherits: the server keeps no more than differs from what lies beneath. */
    const chosen = () => JSON.parse(JSON.stringify(look.own || {}));

    let unsent = null;
    let inFlight = 0;
    let sent = Promise.resolve();

    function send(next, wait, part) {
        look.own = next;
        clearTimeout(timer);
        unsent = { look: next, part: part || "", redraw: !wait, turn: ++waiting };
        studio.setStatus(words.saving, "saving");
        timer = setTimeout(flush, wait || 0);
    }

    /* One save after the other, and what waits for a save waits for the last of them. */
    function flush() {
        clearTimeout(timer);
        if (!unsent) return sent;
        const { look: next, part, redraw, turn } = unsent;
        unsent = null;
        inFlight++;
        sent = sent.then(() => studio.post(data.urls.look, { version_id: Number(app.dataset.version), look: next, part })).then((result) => {
            if (turn !== waiting) return;
            if (!result.ok) {
                studio.setStatus(words.failed, "error");
                studio.notify(result);
                return;
            }
            studio.setStatus(words.saved, "saved");
            wear(result.body.look);
            history(result.body.history);
            if (redraw) paint();
        }).catch(() => studio.setStatus(words.failed, "error")).then(() => { inFlight--; });
        return sent;
    }

    const saved = () => Promise.all([studio.settle(), flush()]);

    /* Publishing takes what is on the screen, so a form that acts on this version waits for it. */
    document.addEventListener("submit", (event) => {
        if (event.target.dataset.waited || !(unsent || inFlight)) return;
        event.preventDefault();
        const button = event.submitter;
        saved().then(() => {
            event.target.dataset.waited = "1";
            if (button && button.isConnected) button.click(); else event.target.requestSubmit();
        });
    });
    window.addEventListener("beforeunload", (event) => { if (unsent || inFlight) event.preventDefault(); });

    function set(name, key, value, wait) {
        const next = chosen();
        const place = surface === "app" ? (next.app = Object.assign({}, next.app)) : next;
        place[name] = Object.assign({}, place[name]);
        if (value === null) delete place[name][key]; else place[name][key] = value;
        if (!Object.keys(place[name]).length) delete place[name];
        send(next, wait, `${surface}.${name}.${key}`);
    }

    function resetGroup(name) {
        const next = chosen();
        const place = surface === "app" ? (next.app || {}) : next;
        parts[name].forEach((part) => delete place[part]);
        send(next);
        if (parts[name].includes("search")) saved().then(studio.refreshPreview);
    }

    /* ---- undo and redo --------------------------------------------------------------------------------------------------------------------------- */
    function history(depth) {
        find("ts-undo").disabled = !editable || !depth || !depth.undo;
        find("ts-redo").disabled = !editable || !depth || !depth.redo;
    }

    function travel(url) {
        saved().then(() => studio.post(url, { version_id: Number(app.dataset.version) })).then((result) => {
            if (!result.ok) { studio.notify(result); history(null); return; }
            const { look: next, history: depth, sections_changed: moved } = result.body;
            return (moved ? studio.redrawRows() : Promise.resolve()).then(() => {
                history(depth);
                wear(next);
                if (document.body.classList.contains("ts-looking")) paint();
            });
        });
    }
    find("ts-undo").addEventListener("click", () => travel(data.urls.undo));
    find("ts-redo").addEventListener("click", () => travel(data.urls.redo));
    document.addEventListener("keydown", (event) => {
        if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== "z" || /^(input|textarea|select)$/i.test(event.target.tagName)) return;
        event.preventDefault();
        const button = find(event.shiftKey ? "ts-redo" : "ts-undo");
        if (!button.disabled) button.click();
    });
    studio.onSaved = () => history({ undo: 1, redo: 0 });
    history(data.history);

    /* ---- the panel --------------------------------------------------------------------------------------------------------------------------------- */
    const panel = find("ts-inspector");
    const rail = find("ts-groups");
    const parts = {
        preset: [], colors: ["light", "dark"], typography: ["typography"], layout: ["layout"], shape: ["shape"], glass: ["glass"], motion: ["motion"], components: ["components", "search"], appearance: ["appearance"],
    };

    const drawnBy = () => (surface === "app" ? look.app : look.web);
    const saidBy = (name, key) => {
        const place = surface === "app" ? (look.own.app || {}) : look.own;
        return place[name] !== undefined && place[name][key] !== undefined;
    };
    const wordFor = (option) => words.options[option] || option;

    function openLook() {
        remembered.write("side", "look");
        document.body.classList.add("ts-looking");
        find("ts-tab-look").setAttribute("aria-selected", "true");
        find("ts-tab-sections").setAttribute("aria-selected", "false");
        paint();
    }

    function openSections() {
        remembered.write("side", "sections");
        document.body.classList.remove("ts-looking");
        find("ts-tab-look").setAttribute("aria-selected", "false");
        find("ts-tab-sections").setAttribute("aria-selected", "true");
    }
    find("ts-tab-look").addEventListener("click", openLook);
    find("ts-tab-sections").addEventListener("click", openSections);

    rail.addEventListener("click", (event) => {
        const button = event.target.closest("button[data-group]");
        if (!button) return;
        group = button.dataset.group;
        remembered.write("group", group);
        paint();
    });

    function paintHistoryless() {
        const counts = find("ts-warnings");
        const troubles = look.contrast.length + Object.keys(look.clear_glass || {}).length;
        counts.hidden = !troubles;
        counts.textContent = String(troubles);
    }

    function paint() {
        paintHistoryless();
        if (!parts[group]) group = "colors";
        rail.querySelectorAll("button[data-group]").forEach((button) => {
            button.setAttribute("aria-current", String(button.dataset.group === group));
            const own = (parts[button.dataset.group] || []).some((part) => Object.keys((surface === "app" ? look.own.app || {} : look.own)[part] || {}).length);
            button.classList.toggle("is-own", own);
        });
        panel.replaceChildren();
        panel.append(make("h3", "ts-title", words.groups[group]));
        if (look.inherits) panel.append(make("p", "ts-note", words.inherited));
        if (group === "preset") return paintPresets();
        panel.append(surfaceSwitch());
        if (group === "colors") paintColors();
        if (group === "glass") paintGlassNote();
        if (group === "motion") paintPlay();
        (group === "colors" ? [palette] : parts[group]).forEach((part) => Object.entries(data.schema.groups[part]).forEach(([key, field]) => {
            if (surface === "app" && (data.schema.web_only[part] || []).includes(key)) return;
            panel.append(row(part, key, field));
        }));
        if (editable) {
            const back = make("button", "tb-icon-btn ts-wide", words.reset_group);
            back.type = "button";
            back.addEventListener("click", () => resetGroup(group));
            const all = make("button", "tb-icon-btn ts-wide", words.reset_all);
            all.type = "button";
            all.disabled = !hasChoices();
            all.addEventListener("click", () => { if (confirm(words.reset_all_ask)) send(presetAlone()); });
            panel.append(back, all);
        }
    }

    function segmented(options, current, pick, label) {
        const holder = make("div", "ts-seg");
        holder.setAttribute("role", "group");
        holder.setAttribute("aria-label", label);
        options.forEach(([value, text]) => {
            const button = make("button", "", text);
            button.type = "button";
            button.setAttribute("aria-pressed", String(value === current));
            button.addEventListener("click", () => pick(value));
            holder.append(button);
        });
        return holder;
    }

    function surfaceSwitch() {
        const box = make("div", "ts-box");
        box.append(segmented([["web", words.web_and_app], ["app", words.app_only]], surface, (value) => { surface = value; paint(); }, words.surface));
        if (surface === "app") box.append(make("p", "tb-hint", words.app_only_hint));
        return box;
    }

    const presetAlone = () => (look.own.preset ? { preset: look.own.preset } : {});
    const hasChoices = () => Object.keys(look.own).some((key) => key !== "preset");

    function paintPresets() {
        panel.append(make("p", "tb-hint", words.presets_hint));
        const cards = make("div", "ts-presets");
        Object.entries(data.schema.presets).forEach(([name, preset]) => {
            const card = make("button", "ts-preset");
            card.type = "button";
            card.disabled = !editable;
            card.dataset.preset = name;
            card.setAttribute("aria-pressed", String(look.web.preset === name));
            const { light, dark, appearance, shape, components, glass } = preset.look;
            const colors = appearance.color_mode === "dark" ? dark : light;
            const scene = make("span", `ts-preset__scene is-${components.hero} is-${components.header}`);
            scene.style.cssText = `--ground:${colors.background};--alt:${colors.surface_alt};--pane:${colors.surface};--line:${colors.border};--main:${colors.primary};--accent:${colors.accent};`
                + `--light:${colors.highlight};--round:${Math.min(12, shape.radius_card / 2)}px;--clear:${glass.enabled ? glass.opacity : 100}%`;
            ["header", "hero", "card", "card", "card"].forEach((piece) => scene.append(make("i", `is-${piece}`)));
            card.append(scene, make("strong", "", preset.label), make("small", "", preset.hint));
            card.addEventListener("click", () => {
                if (hasChoices() && !confirm(words.preset_replaces)) return;
                send({ preset: name });
            });
            cards.append(card);
        });
        panel.append(cards);
        if (editable && look.has_shared && look.own.preset) {
            const inherit = make("button", "tb-icon-btn ts-wide", words.reset_to_inherited);
            inherit.type = "button";
            inherit.addEventListener("click", () => { if (!hasChoices() || confirm(words.preset_replaces)) send({}); });
            panel.append(inherit);
        }
    }

    function paintColors() {
        panel.append(segmented([["light", words.options.light], ["dark", words.options.dark]], palette, (value) => {
            palette = value;
            mode = value;
            dress();
            paint();
        }, words.palette));
        const failing = look.contrast.filter((item) => item.mode === palette);
        const box = make("div", failing.length ? "ts-note ts-note--stop" : "ts-note ts-note--good");
        box.setAttribute("role", "status");
        box.append(make("strong", "", failing.length ? words.contrast_low : words.contrast_good));
        failing.forEach((item) => {
            const line = make("span", "ts-pair");
            const sample = make("i", "", "Aa");
            sample.style.color = look.web[item.mode][item.foreground];
            sample.style.background = look.web[item.mode][item.background];
            line.append(sample, make("span", "", `${words.fields[item.foreground]} / ${words.fields[item.background]} — ${item.ratio}:1 (${words.needs} ${item.needed}:1)`));
            box.append(line);
        });
        panel.append(box);
    }

    function paintGlassNote() {
        const sample = make("div", "ts-glass");
        const glass = drawnBy().glass;
        const colors = drawnBy().light;
        const pane = make("span", "", "LAVKOO");
        const blur = `blur(${glass.enabled ? glass.blur : 0}px)`;
        pane.style.cssText = `background:color-mix(in srgb, ${colors.glass_tint} ${glass.enabled ? glass.opacity : 100}%, transparent);-webkit-backdrop-filter:${blur};backdrop-filter:${blur};border-radius:${glass.radius}px;`
            + `border:1px solid rgb(255 255 255 / ${glass.border_opacity}%);color:${colors.text};box-shadow:inset 0 1.5px 0 rgb(255 255 255 / ${glass.border_opacity}%),0 14px 30px -14px rgb(5 53 34 / ${glass.shadow}%)`;
        sample.append(pane);
        panel.append(sample);
        const least = Math.max(0, ...Object.values(look.clear_glass || {}));
        if (least) panel.append(make("p", "ts-note ts-note--warn", `${words.glass_clear} ${least}%`));
    }

    function paintPlay() {
        const play = make("button", "tb-icon-btn tb-icon-btn--primary ts-wide", words.play_motion);
        play.type = "button";
        play.addEventListener("click", playMotion);
        panel.append(play, make("p", "tb-hint", words.motion_hint));
    }

    /* One value: its name, whose it is, its control, and the way back to what it would be without it. */
    function row(name, key, field) {
        const value = drawnBy()[name][key];
        const own = saidBy(name, key);
        const line = make("div", "ts-row" + (own ? " is-own" : ""));
        const id = `ts-${name}-${key}`;
        const head = make("div", "ts-row__head");
        const label = make("label", "", words.fields[key] || key);
        label.htmlFor = id;
        head.append(label);
        const back = make("button", "ts-back", "↺");
        back.type = "button";
        back.title = words.reset;
        back.setAttribute("aria-label", `${words.reset}: ${label.textContent}`);
        back.hidden = !own || !editable;
        back.addEventListener("click", () => set(name, key, null));
        const change = (next, wait) => {
            line.classList.add("is-own");
            back.hidden = false;
            set(name, key, next, wait);
        };

        if (field.type === "number") {
            const shown = make("output", "", value + (field.unit || ""));
            const range = make("input", "ts-range");
            Object.assign(range, { type: "range", id, min: field.min, max: field.max, step: 1, value, disabled: !editable });
            const fill = () => range.style.setProperty("--at", ((range.value - field.min) / (field.max - field.min)) * 100 + "%");
            range.addEventListener("input", () => { shown.textContent = range.value + (field.unit || ""); fill(); change(Number(range.value), 220); });
            range.addEventListener("change", () => { if (name === "glass") setTimeout(paint, 700); });
            fill();
            head.append(shown, back);
            line.append(head, range);
        } else if (field.type === "boolean") {
            const box = make("input", "tb-input");
            Object.assign(box, { type: "checkbox", id, checked: value, disabled: !editable });
            box.addEventListener("change", () => change(box.checked));
            head.append(back, box);
            line.append(head);
        } else if (field.type === "color") {
            const holder = make("div", "ts-color");
            const swatch = make("input", "");
            Object.assign(swatch, { type: "color", id, value: value.toLowerCase(), disabled: !editable });
            const code = make("input", "tb-input");
            Object.assign(code, { type: "text", value, maxLength: 7, dir: "ltr", disabled: !editable });
            code.setAttribute("aria-label", label.textContent + " HEX");
            swatch.addEventListener("input", () => { code.value = swatch.value.toUpperCase(); change(swatch.value, 220); });
            swatch.addEventListener("change", () => setTimeout(paint, 700));
            code.addEventListener("change", () => {
                if (/^#[0-9a-f]{6}$/i.test(code.value.trim())) change(code.value.trim()); else code.value = value;
            });
            holder.append(swatch, code);
            head.append(back);
            line.append(head, holder);
        } else if (field.type === "lines") {
            const text = make("textarea", "tb-input");
            Object.assign(text, { id, value, rows: 4, dir: "auto", disabled: !editable });
            text.addEventListener("change", () => {
                const lines = text.value.split("\n").map((one) => one.replace(/\s+/g, " ").trim().slice(0, field.longest).trim()).filter(Boolean);
                text.value = [...new Set(lines)].slice(0, field.most).join("\n");
                change(text.value);
                saved().then(studio.refreshPreview);
            });
            head.append(back);
            line.append(head, text, make("p", "tb-hint", words.one_on_each_line));
        } else if (field.options.length <= 3) {
            head.append(back);
            const choice = segmented(field.options.map((option) => [option, wordFor(option)]), value, (option) => { if (editable) change(option); }, label.textContent);
            label.removeAttribute("for");
            line.append(head, choice);
        } else {
            const select = make("select", "tb-input");
            select.id = id;
            select.disabled = !editable;
            field.options.forEach((option) => select.append(new Option(wordFor(option), option, false, option === value)));
            select.addEventListener("change", () => change(select.value));
            head.append(back);
            line.append(head, select);
        }
        if (words.hints[key]) line.append(make("p", "tb-hint", words.hints[key]));
        return line;
    }

    /* ---- a section goes to another market ------------------------------------------------------------------------------------------------------------ */
    const market = find("ts-market");
    if (market) {
        market.addEventListener("change", () => {
            const section = studio.section();
            const target = market.value;
            market.value = "";
            if (!section || !target) return;
            studio.settle().then(() => studio.post(data.urls.copy, { version_id: Number(app.dataset.version), sections: [Number(section)], market: target })).then((result) => {
                studio.notify(result);
                if (result.ok && window.toastMagic) toastMagic.success(result.body.message);
            });
        });
    }

    if (remembered.read("side") === "look") openLook(); else paintHistoryless();
})();
