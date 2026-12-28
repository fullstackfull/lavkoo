/* One component by itself: every arrangement and state it has, at three sizes, in both languages and both palettes. Nothing here is saved. */
(() => {
    const host = document.getElementById("ts-play");
    if (!host) return;
    const find = (id) => document.getElementById(id);
    const data = JSON.parse(find("ts-play-data").textContent);
    const frame = find("ts-play-frame");
    const stage = frame.parentElement;
    const DESKTOP = 1280;
    const chosen = { type: null, state: "", mode: "light", surface: "", device: "desktop", every: null, tried: {} };

    const make = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    function address() {
        const url = new URL(data.address, location.origin);
        url.searchParams.set("component", chosen.type);
        url.searchParams.set("studio_language", find("ts-play-language").value);
        if (chosen.state) url.searchParams.set("state", chosen.state);
        if (chosen.surface) url.searchParams.set(data.surfaceKey, chosen.surface);
        if (chosen.every) url.searchParams.set("every", chosen.every);
        Object.entries(chosen.tried).forEach(([key, value]) => { if (key !== chosen.every) url.searchParams.set(`try[${key}]`, value); });
        return url.toString();
    }

    const draw = () => { frame.contentWindow.location.replace(address()); };

    function dress() {
        const root = frame.contentDocument && frame.contentDocument.documentElement;
        if (root) root.dataset.lkMode = root.dataset.kTheme = chosen.mode;
    }

    function fit() {
        const scale = chosen.device === "desktop" && stage.clientWidth < DESKTOP ? stage.clientWidth / DESKTOP : 1;
        frame.style.cssText = scale === 1 ? "" : `width:${DESKTOP}px;height:${stage.clientHeight / scale}px;transform:scale(${scale});transform-origin:0 0;position:absolute;left:0;top:0;`;
    }

    function chip(text, isOn, choose) {
        const button = make("button", null, text);
        button.type = "button";
        button.setAttribute("aria-pressed", String(isOn));
        button.addEventListener("click", choose);
        return button;
    }

    function tryOut(key, value) {
        if (chosen.every === key) chosen.every = null;
        chosen.tried[key] = value;
        drawSettings();
        draw();
    }

    function drawSettings() {
        const box = find("ts-play-settings");
        box.textContent = "";
        Object.entries(data.components[chosen.type].schema).forEach(([key, field]) => {
            const row = make("div", "ts-play__field");
            const id = `ts-play-try-${key}`;
            const label = make("label", null, field.label);
            const value = key in chosen.tried ? chosen.tried[key] : field.default;
            row.dataset.key = key;
            row.append(label);
            if (field.type === "select") {
                label.id = id;
                const options = make("div", "ts-play__options");
                options.setAttribute("role", "group");
                options.setAttribute("aria-labelledby", id);
                field.options.forEach((option) => options.append(chip(data.options[option] || option, chosen.every !== key && String(value) === String(option), () => tryOut(key, option))));
                options.append(chip(data.words.all, chosen.every === key, () => { chosen.every = key; drawSettings(); draw(); }));
                row.append(options);
            } else {
                const input = make("input", "tb-input");
                input.id = id;
                label.htmlFor = id;
                input.type = { boolean: "checkbox", number: "range", color: "color" }[field.type];
                if (field.type === "boolean") input.checked = value === true || value === "1";
                if (field.type === "number") {
                    Object.assign(input, { min: field.min ?? 0, max: field.max ?? 100, step: field.step || 1 });
                    input.value = value ?? field.min ?? 0;
                    label.append(make("output", null, input.value));
                    input.addEventListener("input", () => { label.querySelector("output").textContent = input.value; });
                }
                if (field.type === "color") input.value = value || "#ffffff";
                input.addEventListener("change", () => tryOut(key, field.type === "boolean" ? (input.checked ? "1" : "0") : input.value));
                row.append(input);
            }
            box.append(row);
        });
    }

    function open(type) {
        const component = data.components[type];
        chosen.type = type;
        chosen.every = null;
        chosen.tried = {};
        host.querySelectorAll("[data-type]").forEach((button) => button.setAttribute("aria-current", String(button.dataset.type === type)));
        find("ts-play-name").textContent = find("ts-play-shown").textContent = component.label;
        find("ts-play-hint").textContent = component.hint;
        const facts = find("ts-play-facts");
        facts.textContent = "";
        facts.append(make("span", `tb-chip ${component.app ? "tb-chip--app" : "tb-chip--web"}`, component.app ? data.words.website_and_app : data.words.web_only));
        [component.app_reason, component.performance, ...component.accessibility].filter(Boolean).forEach((note) => facts.append(make("span", "ts-play__note", note)));
        history.replaceState(null, "", `#${type}`);
        drawSettings();
        draw();
    }

    host.querySelectorAll("[data-choice]").forEach((group) => group.addEventListener("click", (event) => {
        const button = event.target.closest("button");
        if (!button) return;
        chosen[group.dataset.choice] = button.dataset.value;
        group.querySelectorAll("button").forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
        if (group.dataset.choice === "mode") return dress();
        if (group.dataset.choice === "device") { stage.dataset.device = chosen.device; return fit(); }
        draw();
    }));
    host.querySelectorAll("[data-type]").forEach((button) => button.addEventListener("click", () => {
        open(button.dataset.type);
        if (window.matchMedia("(max-width: 991px)").matches) host.querySelector(".tb-canvas").scrollIntoView({ block: "start" });
    }));
    find("ts-play-language").addEventListener("change", draw);
    find("ts-play-again").addEventListener("click", draw);
    find("ts-play-search").addEventListener("input", (event) => {
        const asked = event.target.value.trim().toLowerCase();
        host.querySelectorAll("[data-type]").forEach((button) => { button.hidden = !(button.textContent + button.dataset.type).toLowerCase().includes(asked); });
        host.querySelectorAll(".ts-play__list h6").forEach((title) => {
            let next = title.nextElementSibling;
            title.hidden = true;
            for (; next && next.tagName !== "H6"; next = next.nextElementSibling) if (!next.hidden) title.hidden = false;
        });
    });
    frame.addEventListener("load", dress);
    new ResizeObserver(fit).observe(stage);
    if (window.matchMedia("(max-width: 767px)").matches) host.querySelector('[data-choice="device"] [data-value="mobile"]').click();
    const named = location.hash.slice(1);
    open(data.components[named] ? named : Object.keys(data.components)[0]);
})();
