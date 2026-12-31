/**
 * What a page on the signature engine does as it is used: the header gathers, the dock slides, a product's picture travels and a finished action is seen to
 * have finished. Nothing here sends a request, delays one or decides anything about a cart, a price or an order: it listens for the answers the storefront's
 * own scripts receive and shows them.
 */
(function (root, body) {
    "use strict";

    const moves = new Set((body.dataset.lkMoves || "").split(" "));
    const time = () => parseFloat(getComputedStyle(root).getPropertyValue("--lk-time")) || 0;
    const still = () => root.dataset.lkMotion === "off" || time() === 0;
    const can = (move) => moves.has(move) && !still();
    const remember = (key, value) => {
        try {
            value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value);
        } catch (unavailable) { /* the choice lasts for this page */ }
    };

    /* ---- what every page may use: window.lk ------------------------------------------------------------------------------------------------------------- */
    const once = new WeakMap();
    /** Does something with an element only the first time it is met, however often a page says that something new arrived. */
    const first = (element, name) => {
        const known = once.get(element) || once.set(element, new Set()).get(element);
        return known.has(name) ? false : Boolean(known.add(name));
    };
    const each = (part, selector, name, work) => [...(part.matches && part.matches(selector) ? [part] : []), ...part.querySelectorAll(selector)].forEach((element) => first(element, name) && work(element));
    const DIGIT = /[0-9\u0660-\u0669]/;

    /** Writes `text` where an amount stands, digit by digit; what is left there is exactly the text that was given, in the parts <x-lk.price> has. */
    const roll = (element, text) => {
        const wanted = String(text).trim(), before = element.textContent.trim(), parts = /^(\D*)([\d,\u066c\u0660-\u0669]+)([.\u066b][\d\u0660-\u0669]+)?(\D*)$/.exec(wanted);
        if (before === wanted) return;
        const write = () => {
            if (!parts || !element.classList.contains("lk-price__now")) return void (element.textContent = wanted);
            element.replaceChildren(...[parts[1], parts[2], parts[3], parts[4]].map((part, place) => part && (place === 1 ? document.createTextNode(part) : Object.assign(document.createElement("i"), { textContent: part }))).filter(Boolean));
        };
        element.setAttribute("aria-label", wanted);
        if (still() || document.hidden || !before || !element.offsetWidth) return write();
        write();
        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT), nodes = [], old = [...before].filter((sign) => DIGIT.test(sign)), fresh = [...wanted].filter((sign) => DIGIT.test(sign));
        while (walker.nextNode()) nodes.push(walker.currentNode);
        let place = 0;
        nodes.forEach((node) => node.replaceWith(...[...node.textContent].map((sign) => {
            if (!DIGIT.test(sign)) return document.createTextNode(sign);
            const was = old[old.length - fresh.length + place], order = place++;
            if (was === sign) return document.createTextNode(sign);
            const cell = document.createElement("span");
            cell.className = "lk-rolls__digit";
            cell.innerHTML = "<b></b><i></i><i></i>";
            cell.children[0].textContent = cell.children[2].textContent = sign;
            cell.children[1].textContent = was || "";
            const up = was === undefined || sign > was ? 1 : -1, timing = { duration: 420, delay: Math.min(order * 28, 160), easing: "cubic-bezier(.32,.72,0,1)", fill: "both" };
            cell.children[1].animate([{ transform: "none" }, { transform: `translateY(${-105 * up}%)` }], timing);
            cell.children[2].animate([{ transform: `translateY(${105 * up}%)` }, { transform: "none" }], timing);
            return cell;
        })));
        clearTimeout(element.lkRolls);
        element.lkRolls = setTimeout(write, 640);
    };

    /** A value that follows its goal like something with weight and never passes it. `draw(value)` is called with each step; the answer sets a new goal, also on the way. */
    const follow = (start, draw, { stiffness = 220 } = {}) => {
        let at = start, speed = 0, goal = start, running = 0, then = 0;
        const step = (now) => {
            const passed = Math.min((now - then) / 1000, .032), damping = 2 * Math.sqrt(stiffness);
            then = now;
            speed += (stiffness * (goal - at) - damping * speed) * passed;
            at += speed * passed;
            if (Math.abs(goal - at) < .001 && Math.abs(speed) < .01) { at = goal; speed = running = 0; } else running = requestAnimationFrame(step);
            draw(at);
        };
        return (to, jump = false) => {
            goal = to;
            if (jump || still() || document.hidden) { cancelAnimationFrame(running); running = 0; at = to; speed = 0; return draw(to); }
            if (!running) { then = performance.now(); running = requestAnimationFrame(step); }
        };
    };

    /** Counts a whole number up to the one the server wrote, once, when it is seen. */
    const count = (element) => {
        const wanted = element.textContent.trim(), number = Number(wanted.replaceAll(",", ""));
        if (still() || !/^[\d,]+$/.test(wanted) || !number) return;
        const write = follow(0, (value) => { element.textContent = value === number ? wanted : Math.round(value).toLocaleString("en-US"); }, { stiffness: 60 });
        write(number);
    };

    /** Says something small at the foot of the page and takes it away again: lk.say("…", { kind: "good" | "warning" | "wrong", action: { text, run } }). */
    const say = (text, { kind = "good", action = null, stay = action ? 7000 : 4200 } = {}) => {
        const place = document.querySelector(".lk-sayings") || body.appendChild(Object.assign(document.createElement("div"), { className: "lk-sayings" }));
        place.setAttribute("aria-live", kind === "wrong" ? "assertive" : "polite");
        const said = document.createElement("div"), mark = document.createElement("span");
        said.className = `lk-said is-${kind}`;
        mark.className = "lk-said__mark";
        mark.innerHTML = `<i class="lk-i lk-i-${kind === "good" ? "check" : kind === "wrong" ? "close" : "bell"}" aria-hidden="true"></i>`;
        said.append(mark, Object.assign(document.createElement("span"), { textContent: text }));
        const go = () => { said.classList.add("is-going"); setTimeout(() => said.remove(), still() ? 0 : 260); };
        if (action) {
            const button = Object.assign(document.createElement("button"), { type: "button", textContent: action.text });
            button.addEventListener("click", () => { action.run(); go(); });
            said.append(button);
        }
        place.append(said);
        while (place.children.length > 3) place.firstElementChild.remove();
        let leave = setTimeout(go, stay);
        said.addEventListener("pointerenter", () => clearTimeout(leave));
        said.addEventListener("pointerleave", () => { leave = setTimeout(go, 1600); });
        return go;
    };

    /** A button that is at work, and one that has finished. */
    const waits = (button, does = true) => { button.classList.toggle("is-waiting", does); does ? button.setAttribute("aria-busy", "true") : button.removeAttribute("aria-busy"); };
    const done = (button) => { waits(button, false); button.classList.add("is-done"); setTimeout(() => button.classList.remove("is-done"), 1800); };

    /** Opens and shuts a <x-lk.window>. */
    const shut = (panel) => {
        if (!panel.open || panel.classList.contains("is-going")) return;
        if (still()) return panel.close();
        panel.classList.add("is-going");
        const end = () => { panel.classList.remove("is-going"); if (panel.open) panel.close(); };
        const leave = setTimeout(end, 400);
        panel.addEventListener("animationend", ({ target }) => { if (target === panel) { clearTimeout(leave); end(); } }, { once: true });
    };
    const open = (id, by = null) => {
        const panel = document.getElementById(id);
        if (!panel || panel.open) return;
        const isNear = by && panel.classList.contains("is-near");
        if (isNear) {
            const box = by.getBoundingClientRect(), wide = Math.min(parseFloat(getComputedStyle(panel).getPropertyValue("--lk-window")) || 380, innerWidth - 32);
            panel.style.setProperty("--lk-x", Math.max(16, Math.min(innerWidth - wide - 16, box.left + box.width / 2 - wide / 2)) + "px");
            panel.style.setProperty("--lk-y", "16px");
        }
        panel.showModal();
        // Beside its button, and higher where the room under the button is less than it needs.
        if (isNear) panel.style.setProperty("--lk-y", Math.max(16, Math.min(by.getBoundingClientRect().bottom + 12, innerHeight - panel.offsetHeight - 20)) + "px");
        panel.dispatchEvent(new CustomEvent("lk:open", { bubbles: true }));
        start(panel);
    };
    document.addEventListener("click", (event) => {
        const by = event.target.closest("[data-lk-open]"), away = event.target.closest("[data-lk-shut]");
        if (by) { event.preventDefault(); open(by.dataset.lkOpen, by); }
        if (away) shut(away.closest("dialog"));
        if (event.target.matches && event.target.matches("dialog.lk-window[open]")) {
            const box = event.target.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) shut(event.target);
        }
    });
    document.addEventListener("cancel", (event) => { if (event.target.matches("dialog.lk-window")) { event.preventDefault(); shut(event.target); } }, true);

    /** One small note for the whole page: any element with `data-lk-tip` is explained by it under the pointer and under the keyboard. */
    let note = null, noted = 0;
    const tip = (element, text = element.dataset.lkTip) => {
        note = note || body.appendChild(Object.assign(document.createElement("div"), { className: "lk-tip", role: "tooltip" }));
        const shelf = element.closest("dialog[open]") || body;
        if (note.parentElement !== shelf) shelf.append(note);
        note.textContent = text;
        const box = element.getBoundingClientRect(), own = note.getBoundingClientRect(), above = box.top - own.height - 10;
        note.style.left = Math.max(12, Math.min(innerWidth - own.width - 12, box.left + box.width / 2 - own.width / 2)) + "px";
        note.style.top = (above > 8 ? above : box.bottom + 10) + "px";
        note.classList.add("is-shown");
    };
    const untip = () => { clearTimeout(noted); if (note) note.classList.remove("is-shown"); };
    document.addEventListener("pointerover", (event) => {
        const element = event.pointerType === "mouse" && event.target instanceof Element && event.target.closest("[data-lk-tip]");
        untip();
        if (element) noted = setTimeout(() => tip(element), 350);
    });
    document.addEventListener("focusin", (event) => { const element = event.target.closest("[data-lk-tip]"); if (element && element.matches(":focus-visible")) tip(element); });
    ["focusout", "pointerdown", "scroll", "keydown"].forEach((name) => addEventListener(name, untip, { passive: true, capture: true }));

    /** The lit pill of a row goes to what is chosen there, whoever changes the choice. */
    const CHOSEN = ".active:not(.disabled), .is-active, [aria-selected='true'], [aria-current]";
    const pills = (row) => {
        const pill = Object.assign(document.createElement("span"), { className: "lk-pill" });
        pill.setAttribute("aria-hidden", "true");
        row.prepend(pill);
        let asked = null;
        const go = () => {
            const chosen = asked || row.querySelector(CHOSEN);
            row.classList.toggle("has-pill", Boolean(chosen && chosen.offsetWidth));
            if (!chosen || !chosen.offsetWidth) return;
            const box = chosen.getBoundingClientRect(), frame = row.getBoundingClientRect();
            row.style.setProperty("--lk-at", box.left - frame.left - row.clientLeft + row.scrollLeft + "px");
            row.style.setProperty("--lk-wide", box.width + "px");
        };
        const rest = () => { asked = null; go(); };
        if (row.dataset.lkPill === "follows") {
            row.addEventListener("pointerover", ({ target, pointerType }) => { const item = target.closest("[data-lk-stop]"); if (item && pointerType === "mouse" && !still()) { asked = item; go(); } });
            row.addEventListener("pointerleave", rest);
        }
        new MutationObserver(rest).observe(row, { subtree: true, attributes: true, attributeFilter: ["class", "aria-selected", "aria-current"] });
        if (window.ResizeObserver) new ResizeObserver(go).observe(row);
        if (document.fonts) document.fonts.ready.then(go);
        go();
        const chosen = row.querySelector(CHOSEN);
        if (chosen && row.scrollWidth > row.clientWidth) row.scrollLeft += chosen.getBoundingClientRect().left + chosen.offsetWidth / 2 - row.getBoundingClientRect().left - row.clientWidth / 2;
    };

    /** A strip of pictures plays when it is seen, as often as it says, and rests on its last. */
    const scenes = "IntersectionObserver" in window ? new IntersectionObserver((entries) => entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
        scenes.unobserve(target);
        if (still()) return;
        const frames = Number(target.dataset.lkFrames), length = target.offsetWidth * frames;
        target.animate([{ backgroundPositionX: "0px" }, { backgroundPositionX: `${-length}px` }], { duration: Number(target.dataset.lkSeconds) * 1000, iterations: Number(target.dataset.lkRounds) || 1, easing: `steps(${frames})` });
    }), { threshold: .4 }) : null;
    const fetchStrip = (scene) => { scene.style.backgroundImage = `url("${scene.dataset.lkStrip}")`; };
    const strips = "IntersectionObserver" in window ? new IntersectionObserver((entries) => entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
        strips.unobserve(target);
        fetchStrip(target);
    }), { rootMargin: "700px" }) : null;

    ["pointerdown", "keydown", "focusin"].forEach((touch) => addEventListener(touch, () => document.body.classList.add("is-woken"), { once: true, passive: true }));

    /** One part of the page after the other is laid out for good while the page has nothing else to do, and all of them at once for whoever moves on or comes back to where they stood. */
    const notLaid = [...document.querySelectorAll(".tbs ~ .tbs, .lk-screen ~ .theme-builder-sections > .tbs, .lk-item__more, .lk-item__like, .lk-foot")];
    const layOutAll = () => notLaid.splice(0).forEach((part) => part.classList.add("is-laid"));
    const layOutNext = () => notLaid.length && (window.requestIdleCallback || setTimeout)(() => {
        notLaid.splice(0, 1).forEach((part) => part.classList.add("is-laid"));
        layOutNext();
    });
    if (location.hash || performance.getEntriesByType("navigation")[0]?.type !== "navigate") layOutAll();
    ["wheel", "touchstart", "keydown", "scroll"].forEach((move) => addEventListener(move, layOutAll, { once: true, passive: true }));
    addEventListener("load", layOutNext);

    /** Wakes the parts inside `part`. A page calls it for what arrived later: lk.start(element). */
    const start = (part = document) => {
        each(part, "[data-lk-pill]", "pill", pills);
        each(part, "[data-lk-strip]", "strip", (scene) => strips ? strips.observe(scene) : fetchStrip(scene));
        each(part, "[data-lk-seconds]", "scene", (scene) => scenes && scenes.observe(scene));
        each(part, "[data-lk-count]", "count", count);
        document.dispatchEvent(new CustomEvent("lk:start", { detail: part }));
    };
    document.addEventListener("click", (event) => {
        const button = event.target.closest(".lk-stepper [data-lk-step]"), field = button && button.closest(".lk-stepper").querySelector("input");
        if (!field) return;
        const wanted = (Number(field.value) || 0) + Number(button.dataset.lkStep);
        field.value = Math.min(field.max === "" ? Infinity : Number(field.max), Math.max(field.min === "" ? -Infinity : Number(field.min), wanted));
        field.dispatchEvent(new Event("input", { bubbles: true }));
        field.dispatchEvent(new Event("change", { bubbles: true }));
    });
    document.addEventListener("submit", (event) => {
        const button = event.target.matches("[data-lk-waits]") && (event.submitter || event.target.querySelector('[type="submit"]'));
        if (button) setTimeout(() => { if (!event.defaultPrevented) waits(button); });
    });
    addEventListener("pageshow", ({ persisted }) => { if (persisted) document.querySelectorAll(".is-waiting").forEach((button) => waits(button, false)); });
    window.lk = { start, roll, count, follow, say, tip, waits, done, open, shut: (id) => shut(document.getElementById(id)), can, still };

    /* On a slow connection the pictures further down come as sharp as an ordinary screen draws them; what is there or on its way stays as it is. */
    if (root.classList.contains("lk-slow") && devicePixelRatio > 1) {
        document.querySelectorAll("img[loading='lazy'][srcset]").forEach((image) => {
            if (!image.currentSrc && image.clientWidth) image.sizes = `${Math.ceil(image.clientWidth / devicePixelRatio)}px`;
        });
    }

    /* The page says when the connection is lost and when it is back. */
    const network = document.getElementById("text-validate-translate");
    let lost = null;
    addEventListener("offline", () => { lost = lost || say(network?.dataset.networkError || "", { kind: "warning", stay: 86400000 }); });
    addEventListener("online", () => {
        if (!lost) return;
        lost();
        lost = null;
        say(network?.dataset.networkBack || "");
    });

    /* ---- header and dock ------------------------------------------------------------------------------------------------------------------------------ */
    let last = scrollY, waiting = false;
    const settle = () => {
        waiting = false;
        const now = Math.max(0, scrollY), down = now > last + 6, up = now < last - 6;
        if (moves.has("header")) {
            root.classList.toggle("lk-gathered", now > 96 && (down || (!up && root.classList.contains("lk-gathered"))));
        }
        root.classList.toggle("lk-away", can("mobile_nav") && now > 240 && (down || (!up && root.classList.contains("lk-away"))) && now + innerHeight < root.scrollHeight - 80);
        if (down || up) root.classList.toggle("lk-returning", up && now > innerHeight / 2);
        if (now + innerHeight > root.scrollHeight - 80) root.classList.remove("lk-returning");
        if (down || up) last = now;
        nightfall();
    };
    /* What floats wears the night for as long as something of the night lies under it: the stage a page begins with, the garden it ends in. */
    const head = document.querySelector(".lk-top"), bottomBar = document.querySelector(".lk-dock"), garden = document.querySelector("footer[data-lk-scheme='dark']");
    const firstStage = head && head.matches("[data-lk-over]") ? document.querySelector(".lk-stage.is-first, [data-lk-begins-at-night]") : null;
    const wearsNight = (one, night) => { if (night !== (one.dataset.lkScheme === "dark")) night ? one.dataset.lkScheme = "dark" : delete one.dataset.lkScheme; };
    const nightfall = () => {
        const gardenTop = garden ? garden.getBoundingClientRect().top : Infinity;
        if (head) wearsNight(head, Boolean(firstStage) && firstStage.getBoundingClientRect().bottom > head.offsetHeight * .7 || gardenTop < head.offsetHeight * .7);
        if (bottomBar) wearsNight(bottomBar, gardenTop < innerHeight - bottomBar.offsetHeight * .7);
        root.classList.toggle("lk-at-end", scrollY > 0 && scrollY + innerHeight > root.scrollHeight - 160);
    };
    nightfall();
    addEventListener("scroll", () => {
        if (!waiting) {
            waiting = true;
            requestAnimationFrame(settle);
        }
    }, { passive: true });

    /* The round buttons stand above the bar that lies along the bottom, and the page ends above it. Beside a total that is being paid they leave the
       screen's edge and wait at the end of the page. */
    const corner = document.querySelector(".floating-btn-grp"), foot = document.querySelector("footer");
    if (corner && foot && document.querySelector(".__cart-total_sticky, .bottom-sticky3")) {
        foot.before(corner);
        corner.classList.add("lk-in-page");
    }
    /* Once the page comes to rest the buttons show only where they lie on nothing that is read or pressed. On a wide page they climb its edge to the next free
       place first; where the whole edge is taken they stay beside a price or a button rather than on it. */
    const read = "dd, dt, a, button, input, select, textarea, label, p, li, td, h1, h2, h3, h4, h5, h6, [class*='price']";
    const costly = "button, input, select, textarea, label, .btn, .ml-btn, .lk-btn, [class*='price']";
    const covers = (one, lift = 0, what = read) => {
        const box = one.getBoundingClientRect();
        if (!box.width) return false;
        return [.1, .5, .9].some((x) => [.1, .5, .9].some((y) => {
            const under = document.elementsFromPoint(box.left + box.width * x, box.top - lift + box.height * y).find((each) => !corner.contains(each));
            return under && under.closest(what);
        }));
    };
    const climb = () => {
        corner.style.removeProperty("--lk-lift");
        const seen = [...corner.querySelectorAll("a")].filter((one) => getComputedStyle(one).visibility !== "hidden");
        const free = (what) => [0, 70, 140, 210, 280, 350].find((lift) => !seen.some((one) => covers(one, lift, what)));
        const lift = free(read) ?? free(costly) ?? 0;
        if (lift) corner.style.setProperty("--lk-lift", `${lift}px`);
    };
    let rest = 0;
    const stepAside = () => {
        clearTimeout(rest);
        if (!corner || corner.classList.contains("lk-in-page")) return;
        if (innerWidth > 767) {
            corner.classList.remove("lk-aside");
            rest = setTimeout(climb, 220);
            return;
        }
        corner.style.removeProperty("--lk-lift");
        corner.classList.add("lk-aside");
        rest = setTimeout(() => corner.classList.toggle("lk-aside", [...corner.querySelectorAll("a")].some((one) => covers(one))), 220);
    };
    addEventListener("scroll", stepAside, { passive: true });
    addEventListener("resize", stepAside, { passive: true });
    addEventListener("load", stepAside);
    stepAside();

    // The bar of the basket is drawn anew with every change, so the bars are asked for each time.
    const fixed = () => [...document.querySelectorAll(".lk-dock, .product-details-sticky, .lk-thumb")];
    const clear = () => root.style.setProperty("--lk-bars", Math.max(0, ...fixed().map((one) => one.offsetHeight ? innerHeight - one.offsetTop : 0)) + "px");
    if (window.ResizeObserver) {
        const watcher = new ResizeObserver(() => requestAnimationFrame(clear));
        fixed().forEach((one) => watcher.observe(one));
    }
    addEventListener("resize", clear, { passive: true });
    clear();

    document.querySelectorAll(".order-details-nav .active").forEach((tab) => {
        const row = tab.closest(".order-details-nav"), at = tab.getBoundingClientRect(), box = row.getBoundingClientRect();
        row.scrollLeft += (at.left + at.right - box.left - box.right) / 2;
    });
    const chat = document.querySelector(".lk-chat");
    if (chat) {
        chat.addEventListener("click", (event) => {
            if (event.target.closest(".get-ajax-message-view")) {
                chat.classList.add("is-reading");
            } else if (event.target.closest(".lk-chat__back")) {
                chat.classList.remove("is-reading");
            }
        });
    }
    const bar = document.querySelector(".navbar-sticky");
    if (bar && window.jQuery) {
        jQuery(bar).on("shown.bs.dropdown hidden.bs.dropdown", (event) => bar.classList.toggle("is-open", event.type === "shown"));
    }
    /* The drawer of the menu goes by Escape and by a press beside it, and nothing else does while it is open. */
    const drawer = document.getElementById("navbarCollapse"), way = document.querySelector(".lk-top__departments");
    const folded = () => drawer && window.jQuery && drawer.classList.contains("show") && jQuery(drawer).collapse("hide");
    document.addEventListener("click", (event) => {
        if (!event.target.closest("#navbarCollapse, [data-target='#navbarCollapse'], .lk-window")) folded();
        const pane = document.querySelector(".megamenu-wrap.show");
        if (pane && !event.target.closest(".megamenu-wrap, .category-menu-toggle-btn")) pane.classList.remove("show");
    });
    document.addEventListener("keydown", (event) => {
        if (event.key !== "Escape") return;
        folded();
        const pane = document.querySelector(".megamenu-wrap.show");
        if (pane) {
            pane.classList.remove("show");
            if (way) way.focus();
        }
    });
    if (way && window.MutationObserver) {
        const pane = document.querySelector(".megamenu-wrap");
        new MutationObserver(() => way.setAttribute("aria-expanded", String(pane.classList.contains("show")))).observe(pane, { attributes: true, attributeFilter: ["class"] });
    }
    /* A lamp with nothing waiting is out. */
    const lamps = () => document.querySelectorAll(".lk-top__lamp").forEach((lamp) => lamp.classList.toggle("is-none", !parseInt(lamp.textContent, 10)));
    lamps();

    const dock = document.querySelector(".lk-dock");
    const tally = dock && dock.querySelector("[data-lk-cart-count]");
    const cartCount = () => {
        const label = document.querySelector("#cart_items .navbar-tool-label");
        const amount = label ? parseInt(label.textContent, 10) || 0 : 0;
        if (tally) tally.textContent = amount ? String(amount) : "";
        lamps();
    };
    if (dock) {
        const tabs = [...dock.querySelectorAll(".lk-dock__tab")], active = tabs.findIndex((tab) => tab.classList.contains("is-active"));
        const point = (index) => dock.style.setProperty("--lk-tab", String(index));
        if (active > -1) {
            point(active);
            dock.classList.add("has-active");
        }
        dock.addEventListener("pointerdown", (event) => {
            const tab = event.target.closest(".lk-dock__tab");
            if (tab && can("mobile_nav")) {
                point(tabs.indexOf(tab));
                dock.classList.add("has-active");
            }
        });
        addEventListener("pageshow", () => active > -1 && point(active));
    }
    cartCount();

    /* ---- the panes a page can afford ------------------------------------------------------------------------------------------------------------------- */
    const allowed = parseInt(body.dataset.lkLivePanes, 10) || 3;
    const budget = () => {
        let live = 0;
        document.querySelectorAll(".lk-top__glass, .lk-dock__pane, .product-details-sticky-section, .ml-hero__slide.is-active .ml-hero__cap").forEach((pane) => {
            const box = pane.getBoundingClientRect(), seen = box.height > 0 && getComputedStyle(pane).display !== "none";
            pane.classList.toggle("is-flat", seen && ++live > allowed);
        });
    };
    budget();
    addEventListener("resize", () => requestAnimationFrame(budget), { passive: true });

    /* ---- light, dark and less movement ------------------------------------------------------------------------------------------------------------------ */
    const speak = () => {
        document.querySelectorAll('[data-lk-toggle="mode"]').forEach((button) => button.setAttribute("aria-pressed", String(root.dataset.lkMode === "dark")));
        document.querySelectorAll('[data-lk-toggle="motion"]').forEach((button) => button.setAttribute("aria-pressed", String(root.dataset.lkMotion === "off")));
        const colour = document.querySelector('meta[name="theme-color"]');
        if (colour) colour.content = getComputedStyle(root).getPropertyValue("--lk-background").trim();
    };
    const turn = (mode) => {
        root.dataset.lkMode = root.dataset.kTheme = mode;
        remember("lk-mode", mode);
        speak();
    };
    document.addEventListener("click", (event) => {
        const button = event.target.closest("[data-lk-toggle]");
        if (!button) return;
        if (button.dataset.lkToggle === "motion") {
            const off = root.dataset.lkMotion !== "off";
            remember("lk-motion", off ? "off" : null);
            root.dataset.lkMotion = off ? "off" : button.dataset.lkLevel;
            speak();
            return;
        }
        const mode = root.dataset.lkMode === "dark" ? "light" : "dark";
        if (!can("theme_reveal") || !document.startViewTransition) return turn(mode);
        const box = button.getBoundingClientRect();
        root.style.setProperty("--lk-x", box.left + box.width / 2 + "px");
        root.style.setProperty("--lk-y", box.top + box.height / 2 + "px");
        root.classList.add("lk-turning");
        document.startViewTransition(() => turn(mode)).finished.finally(() => root.classList.remove("lk-turning"));
    });
    speak();

    /* ---- a finished action is seen ------------------------------------------------------------------------------------------------------------------------ */
    const replay = (element, name) => {
        if (!element) return;
        element.classList.remove(name);
        void element.offsetWidth;
        element.classList.add(name);
        element.addEventListener("animationend", () => element.classList.remove(name), { once: true });
    };
    const cartIcon = () => [...document.querySelectorAll("#cart_items .navbar-tool-icon-box, .lk-dock [data-lk-cart-count]")].map((found) => found.closest(".lk-dock__icon") || found)
        .find((found) => found.getBoundingClientRect().height > 0);
    let pressed = null;
    document.addEventListener("click", (event) => {
        const button = event.target.closest(".product-add-to-cart-button");
        if (button) pressed = button;
    }, true);
    const travel = () => {
        const card = pressed && (pressed.closest(".ml-card, .product-single-hover, .product-cart-option-container, .modal-body") || document);
        const picture = card && (card.querySelector(".quickviewSlider2 .swiper-slide-active img, .ml-card__thumb img, img") || document.querySelector(".quickviewSlider2 .swiper-slide-active img"));
        const goal = cartIcon();
        if (!picture || !goal || !can("add_to_cart")) return;
        const from = picture.getBoundingClientRect(), to = goal.getBoundingClientRect();
        if (from.width < 24 || from.bottom < 0 || from.top > innerHeight) return;
        const ghost = new Image();
        ghost.src = picture.currentSrc || picture.src;
        ghost.alt = "";
        ghost.className = "is-flying";
        const size = Math.min(from.width, 220);
        Object.assign(ghost.style, { left: from.left + (from.width - size) / 2 + "px", top: from.top + (from.height - size) / 2 + "px", width: size + "px", height: size + "px" });
        body.appendChild(ghost);
        const x = to.left + to.width / 2 - (from.left + from.width / 2), y = to.top + to.height / 2 - (from.top + from.height / 2);
        ghost.animate([
            { transform: "none", opacity: 1 },
            { transform: `translate3d(${x * .45}px, ${y * .62 - 40}px, 0) scale(.52)`, opacity: .95, offset: .55 },
            { transform: `translate3d(${x}px, ${y}px, 0) scale(.08)`, opacity: .2 },
        ], { duration: time() * 1.5, easing: "cubic-bezier(.32,.72,0,1)" }).finished.finally(() => {
            ghost.remove();
            replay(cartIcon(), "lk-pop");
        });
    };
    if (window.jQuery) {
        const address = (id) => (document.getElementById(id) || { dataset: {} }).dataset.url;
        const same = (asked, known) => known && new URL(asked, location.href).pathname === new URL(known, location.href).pathname;
        jQuery(document).ajaxSuccess((event, request, settings) => {
            const answer = request.responseJSON || {};
            if (same(settings.url, address("route-cart-add")) && Number(answer.status) === 1) {
                root.classList.remove("lk-away");
                travel();
                if (pressed && (can("add_to_cart") || pressed.matches(".ml-cart-btn"))) {
                    const button = pressed;
                    if (button.matches(".lk-btn")) return void done(button);
                    button.classList.add("lk-done");
                    setTimeout(() => button.classList.remove("lk-done"), 1600);
                }
            }
            if (same(settings.url, address("route-cart-nav-cart"))) setTimeout(cartCount);
            if (same(settings.url, address("route-store-wishlist")) && Number(answer.value) === 1 && can("wishlist")) {
                const product = new URLSearchParams(typeof settings.data === "string" ? settings.data : "").get("product_id");
                if (/^\d+$/.test(product || "")) document.querySelectorAll(".wishlist_icon_" + product).forEach((heart) => replay(heart, "lk-heart"));
            }
        });
    }

    /* ---- the choices of a product: its shades in a list, and what each option costs ----------------------------------------------------------------------------- */
    const costOf = ({ names, kinds, variants, any }, pick) => {
        const parts = [names[pick("color")] || "", ...kinds.map((kind) => pick(kind).replaceAll(" ", ""))];
        return any || variants[(parts[0] ? parts : parts.slice(1)).join("-")];
    };
    window.lk.costOf = costOf;
    const choices = document.getElementById("lk-choices");
    if (choices) {
        const told = JSON.parse(choices.textContent), { names } = told;
        const form = document.querySelector(".add-to-cart-details-form");
        const chosen = (name) => (form.querySelector(`[name="${CSS.escape(name)}"]:checked`) || {}).value || "";
        const priced = (instead) => costOf(told, (name) => name in instead ? instead[name] : chosen(name));
        const lists = document.getElementById("lk-shades");

        const tell = () => {
            form.querySelectorAll("[data-lk-costs]").forEach((cost) => {
                const option = document.getElementById(cost.closest("label").htmlFor), told = priced({ [option.name]: option.value });
                cost.textContent = told ? told.price : "";
                cost.classList.toggle("is-gone", Boolean(told) && !told.is_there);
            });
            form.querySelectorAll("[data-lk-shade-name]").forEach((name) => name.textContent = names[chosen("color")] || "");
            document.querySelectorAll("[data-lk-more-shades]").forEach((more) => {
                const line = [...more.parentElement.querySelectorAll("li")];
                more.firstElementChild.textContent = `+${line.filter((shade) => getComputedStyle(shade).display === "none").length}`;
            });
        };
        const fill = () => lists.querySelectorAll(".lk-choose__row").forEach((row) => {
            const code = row.querySelector("input").value, told = priced({ color: code }), stock = row.querySelector("small");
            row.querySelector("input").checked = code === chosen("color");
            row.querySelector(".lk-choose__price b").textContent = told ? told.price : "";
            row.querySelector(".lk-choose__price del").textContent = told && told.before || "";
            row.classList.toggle("is-gone", !told || !told.is_there);
            stock.textContent = told && told.is_there ? stock.dataset.there : stock.dataset.gone;
        });

        document.addEventListener("change", (event) => { if (!lists || !lists.contains(event.target)) tell(); });
        addEventListener("resize", tell, { passive: true });
        tell();

        if (lists) {
            document.addEventListener("click", (event) => {
                if (event.target === lists) lists.close("");
                if (!event.target.closest("[data-lk-more-shades]")) return;
                fill();
                lists.returnValue = "";
                lists.showModal();
                const now = lists.querySelector("input:checked");
                if (now) { now.focus(); now.closest("label").scrollIntoView({ block: "center" }); }
            });
            lists.addEventListener("close", () => {
                const wanted = lists.returnValue === "choose" && lists.querySelector("input:checked");
                const shade = wanted && [...form.querySelectorAll('[name="color"]')].find((option) => option.value === wanted.value);
                if (shade && !shade.checked) form.querySelector(`label[for="${CSS.escape(shade.id)}"]`).click();
            });
        }
    }

    /* ---- a product and what goes with it: one total, and one request for each ------------------------------------------------------------------------------------ */
    document.querySelectorAll("[data-lk-pair]").forEach((pair) => {
        const page = document.querySelector(".add-to-cart-details-form"), button = pair.querySelector("[data-lk-pair-add]"), said = pair.querySelector("[data-lk-pair-said]");
        const items = [...pair.querySelectorAll("[data-lk-pair-item]")].map((row) => ({ row, told: JSON.parse(row.querySelector("script").textContent), tick: row.querySelector(".lk-pair__tick") }));
        const pictures = pair.querySelectorAll(".lk-pair__pictures li"), own = items[0].row;
        const NUMBER = /\d[\d,]*(\.\d+)?/;
        const amount = (price) => Number(price.match(NUMBER)[0].replaceAll(",", ""));
        const costs = ({ row, told }) => costOf(told, (name) => (row.querySelector(`select[name="${CSS.escape(name)}"]`) || {}).value || "");
        const wanted = () => items.filter((item) => (!item.tick || item.tick.checked) && (costs(item) || {}).is_there);

        /* The sum is of the prices as they are read, and written the way they are. */
        const add = () => {
            items.forEach((item, place) => {
                const cost = costs(item), isThere = Boolean(cost && cost.is_there);
                item.row.querySelector(".lk-pair__price b").textContent = isThere ? cost.price : "";
                item.row.querySelector(".lk-pair__gone").hidden = isThere;
                pictures[place].classList.toggle("is-out", !wanted().includes(item));
            });
            const some = wanted(), first = some.length ? costs(some[0]).price : "";
            const decimals = ((first.match(NUMBER) || [])[1] || ".").length - 1;
            const total = some.reduce((sum, item) => sum + amount(costs(item).price) * Number(item.row.dataset.quantity), 0);
            pair.querySelector("[data-lk-pair-total]").textContent = first.replace(NUMBER, total.toLocaleString("en-US", { minimumFractionDigits: decimals, maximumFractionDigits: decimals }));
            button.disabled = !some.length;
        };
        const ask = async (key, { row }, more = {}) => {
            const body = new URLSearchParams({ id: row.dataset.id, quantity: row.dataset.quantity, _token: document.querySelector('meta[name="_token"]').content, ...more });
            row.querySelectorAll("select").forEach((select) => body.set(select.name, select.value));
            const answer = await fetch(document.getElementById(key).dataset.url, { method: "POST", body, headers: { "X-Requested-With": "XMLHttpRequest", Accept: "application/json" } });
            const said = answer.ok ? await answer.json() : {};
            window.adEvents?.tell?.(said.ad_events);
            return said;
        };
        /* What is in the basket already stays there as it is: adding it again would set its number back. */
        const put = async (item) => {
            try {
                if ((await ask("route-cart-variant-price", item)).in_cart_status === 1) return null;
                const answer = await ask("route-cart-add", item, { buy_now: 0 });
                return answer.status === 1 ? null : answer.message || said.dataset.retry;
            } catch {
                return said.dataset.retry;
            }
        };

        own.addEventListener("change", ({ target }) => {
            const same = target.matches("select") && page && [...page.querySelectorAll(`[name="${CSS.escape(target.name)}"]`)].find((option) => option.value === target.value);
            if (same && !same.checked) page.querySelector(`label[for="${CSS.escape(same.id)}"]`).click();
        });
        document.addEventListener("change", ({ target }) => {
            const same = page && page.contains(target) && target.type === "radio" && own.querySelector(`select[name="${CSS.escape(target.name)}"]`);
            if (same) same.value = target.value;
            if (same || pair.contains(target)) { said.replaceChildren(); add(); }
        });
        button.addEventListener("click", async () => {
            const some = wanted(), failed = [];
            button.disabled = true;
            pair.setAttribute("aria-busy", "true");
            said.replaceChildren();
            for (const item of some) {
                const why = await put(item);
                if (why) failed.push(`${said.dataset.failed} ${item.row.querySelector(".lk-pair__name").textContent.trim()}: ${why}`);
            }
            said.replaceChildren(...failed.map((line) => Object.assign(document.createElement("span"), { textContent: line })));
            pair.removeAttribute("aria-busy");
            button.disabled = false;
            if (failed.length < some.length && window.updateNavCart) updateNavCart(() => { if (!failed.length && window.openCartDrawer) openCartDrawer(button); });
        });
        if (page) own.querySelectorAll("select").forEach((select) => {
            const now = page.querySelector(`[name="${CSS.escape(select.name)}"]:checked`);
            if (now) select.value = now.value;
        });
        add();
    });

    /* ---- how many products stand in a row, as the shopper likes it ---------------------------------------------------------------------------------------------------- */
    const rows = document.querySelector("[data-lk-rows]");
    if (rows) {
        const ways = [...rows.querySelectorAll("[data-lk-row]")];
        const tellRows = () => {
            const cells = [...document.querySelectorAll("#ajax-products-view > .product-with-bg")];
            const now = cells.length ? Math.round(cells[0].parentElement.clientWidth / cells[0].getBoundingClientRect().width) : 0;
            ways.forEach((way) => way.setAttribute("aria-pressed", String(Number(way.value) === now)));
        };
        rows.addEventListener("click", ({ target }) => {
            const way = target.closest("[data-lk-row]");
            if (!way) return;
            document.body.setAttribute(`data-lk-row-${way.dataset.lkRow}`, way.value);
            try { localStorage.setItem(`lk-row-${way.dataset.lkRow}`, way.value); } catch { /* the browser keeps nothing */ }
            tellRows();
        });
        addEventListener("resize", tellRows, { passive: true });
        tellRows();
    }

    /* ---- the pictures of a product inside its card: a finger swipes them, a pointer sees the second, and none is fetched before it is come to ------------------------ */
    const slides = (frame) => [...frame.querySelectorAll("img")];
    const fetchUpTo = (frame, last) => slides(frame).slice(0, last + 1).forEach((image) => {
        if (!image.dataset.lkSrc) return;
        if (image.dataset.lkSrcset) image.srcset = image.dataset.lkSrcset;
        image.src = image.dataset.lkSrc;
        delete image.dataset.lkSrc;
    });
    const show = (frame, index) => frame.scrollTo({ left: index * frame.clientWidth * (getComputedStyle(frame).direction === "rtl" ? -1 : 1), behavior: still() ? "auto" : "smooth" });
    const frameOf = (event) => event.target instanceof Element && event.target.closest(".lk-pictures");
    document.addEventListener("touchstart", (event) => {
        const frame = frameOf(event);
        if (frame && getComputedStyle(frame).overflowX === "auto") fetchUpTo(frame, 1);
    }, { passive: true });
    document.addEventListener("scroll", (event) => {
        const frame = event.target;
        if (!(frame instanceof Element) || !frame.matches(".lk-pictures")) return;
        const at = Math.abs(frame.scrollLeft) / frame.clientWidth;
        fetchUpTo(frame, Math.round(at) + 1);
        frame.parentElement.querySelector(".lk-pictures__line").style.setProperty("--lk-at", at.toFixed(3));
    }, { capture: true, passive: true });
    document.addEventListener("pointerover", (event) => {
        const frame = frameOf(event);
        if (!frame || event.pointerType !== "mouse" || frame.contains(event.relatedTarget)) return;
        fetchUpTo(frame, 1);
        show(frame, 1);
        frame.addEventListener("pointerleave", () => show(frame, 0), { once: true });
    });

    /* ---- the shop's own signs on a card open what they mean ----------------------------------------------------------------------------------------- */
    document.addEventListener("click", (event) => {
        const signs = event.target.closest("[data-lk-signs]");
        const sheet = document.getElementById("lk-signs-sheet");
        if (!sheet) return;
        if (event.target === sheet) return sheet.close();
        if (!signs) return;
        event.preventDefault();
        const meant = signs.dataset.lkSigns.split(" ");
        sheet.querySelectorAll("[data-lk-sign]").forEach((sign) => { sign.hidden = !meant.includes(sign.dataset.lkSign); });
        sheet.showModal();
    });

    /* ---- a colour picked on a card: its own picture, and the quick view opens with it --------------------------------------------------------------------------- */
    document.addEventListener("click", (event) => {
        const shade = event.target.closest("[data-lk-shade]");
        if (!shade) return;
        const card = shade.closest(".ml-card, .product-single-hover"), chosen = shade.getAttribute("aria-pressed") !== "true";
        card.querySelectorAll("[data-lk-shade]").forEach((other) => other.setAttribute("aria-pressed", String(chosen && other === shade)));
        card.querySelectorAll(".action-product-quick-view").forEach((button) => {
            chosen ? button.dataset.shade = shade.dataset.lkShade : delete button.dataset.shade;
        });
        const picture = card.querySelector(".ml-card__thumb img");
        show(picture.parentElement, 0);
        picture.dataset.first = picture.dataset.first || picture.src;
        const wanted = chosen && shade.dataset.picture || picture.dataset.first;
        if (picture.src === wanted) return;
        const loaded = new Image();
        loaded.onload = () => {
            if (shade.getAttribute("aria-pressed") !== String(chosen)) return;
            picture.removeAttribute("srcset");
            picture.src = wanted;
        };
        loaded.src = wanted;
    });

    /* ---- what comes into view ------------------------------------------------------------------------------------------------------------------------------ */
    if (can("reveal") && "IntersectionObserver" in window) {
        const seen = new IntersectionObserver((entries) => {
            entries.filter((entry) => entry.isIntersecting).forEach((entry, order) => {
                entry.target.style.setProperty("--lk-order", String(Math.min(order, 6)));
                entry.target.classList.add("is-in");
                seen.unobserve(entry.target);
            });
        }, { rootMargin: "0px 0px -6% 0px", threshold: .06 });
        const cards = document.querySelectorAll(".product-single-hover, .lk-bay, .lk-wall__plate, .lk-front, .ml-reveal");
        cards.forEach((card) => {
            if (card.closest("[data-lk-enter]") || card.parentElement.closest(".ml-rail, .ml-hero")) return;
            if (card.getBoundingClientRect().top > innerHeight) {
                card.classList.add("lk-rise");
                seen.observe(card);
            }
        });
    }

    /* ---- a section with an entrance of its own ----------------------------------------------------------------------------------------------------------------- */
    const PARTS = ".ml-sec-head, .ml-grid > *, .ml-rail > *, .ml-cats > *, .ml-mosaic > *, .ml-story > *, .ml-quotes > *, .ml-brandgrid > *, .ml-stories > *, .ml-faq__list > *, .lk-items > *";
    const enter = (section) => {
        const own = innerWidth < 768 && section.dataset.lkEnterMobile || innerWidth < 992 && section.dataset.lkEnterTablet || section.dataset.lkEnter;
        const box = section.firstElementChild;
        if (own === "none" || !box || typeof box.animate !== "function") return;
        const parts = section.dataset.lkTogether ? [] : [...box.querySelectorAll(PARTS)].filter((part) => !part.parentElement.closest(".ml-grid > *, .ml-rail > *"));
        // What holds no such part arrives as one, after the heading above it: nothing of a section is left standing while the rest moves.
        const whole = section.dataset.lkTogether ? [] : [...box.children].filter((child) => child.getClientRects().length && !parts.some((part) => child.contains(part)));
        const items = parts.length + whole.length ? [...parts, ...whole].sort((one, other) => (one.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1)) : [box];
        const style = getComputedStyle(section);
        const read = (name, otherwise) => style.getPropertyValue(name).trim() || otherwise;
        const power = parseFloat(read("--lk-in-power", "1"));
        const rtl = getComputedStyle(root).direction === "rtl" ? -1 : 1;
        const way = section.dataset.lkWay || "up";
        const shift = Math.round(34 * power) + "px";
        const from = {
            fade: {},
            rise: { translate: { up: "0 " + shift, down: "0 -" + shift, forward: `calc(${shift} * ${-rtl}) 0`, backward: `calc(${shift} * ${rtl}) 0` }[way] },
            zoom: { scale: String(1 - .09 * power) },
            blur: { filter: `blur(${Math.round(12 * power)}px)` },
            wipe: { opacity: 1, clipPath: { up: "inset(100% 0 0 0)", down: "inset(0 0 100% 0)", forward: rtl > 0 ? "inset(0 100% 0 0)" : "inset(0 0 0 100%)", backward: rtl > 0 ? "inset(0 0 0 100%)" : "inset(0 100% 0 0)" }[way] },
        }[own];
        if (!from) return;
        const to = { opacity: 1, translate: "0 0", scale: "1", filter: "blur(0)", clipPath: "inset(0)" };
        const start = Object.assign({ opacity: 0 }, from);
        const end = Object.fromEntries(Object.keys(start).map((property) => [property, to[property]]));
        const again = section.dataset.lkAgain === "every_time";
        const play = (item, order) => {
            item.classList.remove("lk-waits");
            const move = item.animate([start, end], {
                duration: parseFloat(read("--lk-in-time", "")) || time() || 1,
                delay: (parseFloat(read("--lk-in-delay", "0")) || 0) + Math.min(order, 8) * (parseFloat(read("--lk-stagger", "0")) || 0),
                easing: read("--lk-in-ease", "ease-out"),
                fill: "backwards",
            });
            move.id = "lk-enter";
        };
        if (section.dataset.lkWhen === "page_opens" || !("IntersectionObserver" in window)) return items.forEach(play);
        const watch = new IntersectionObserver((entries) => {
            entries.filter((entry) => entry.isIntersecting && entry.target.classList.contains("lk-waits")).forEach((entry, order) => {
                play(entry.target, order);
                if (!again) watch.unobserve(entry.target);
            });
            if (again) entries.filter((entry) => !entry.isIntersecting).forEach((entry) => entry.target.classList.add("lk-waits"));
        }, { threshold: .05 });
        items.forEach((item) => {
            item.classList.add("lk-waits");
            watch.observe(item);
        });
    };
    if (!still() && !matchMedia("(prefers-reduced-motion: reduce)").matches) document.querySelectorAll("[data-lk-enter]").forEach(enter);

    /* ---- a film plays while it is looked at, without sound, and never for a visitor who asked for less movement ------------------------------------------------ */
    document.querySelectorAll("[data-lk-film]").forEach((film) => {
        const video = film.querySelector("video"), button = film.querySelector(".lk-film__play");
        if (!video || !button) return;
        let stopped = video.dataset.autoplay !== "1" || still() || matchMedia("(prefers-reduced-motion: reduce)").matches;
        const say = () => {
            film.classList.toggle("is-playing", !video.paused);
            button.setAttribute("aria-label", video.paused ? button.dataset.play : button.dataset.pause);
        };
        ["play", "pause", "ended"].forEach((name) => video.addEventListener(name, say));
        video.addEventListener("timeupdate", () => button.style.setProperty("--lk-at", video.duration ? video.currentTime / video.duration : 0));
        button.addEventListener("click", () => {
            stopped = !video.paused;
            stopped ? video.pause() : video.play().catch(say);
        });
        if ("IntersectionObserver" in window) new IntersectionObserver(([entry]) => {
            entry.isIntersecting && !stopped ? video.play().catch(say) : video.pause();
        }, { threshold: .25 }).observe(film);
    });

    /* ---- several texts in one place --------------------------------------------------------------------------------------------------------------------------------- */
    /* ---- a short offer that floats: it comes once, and whoever closes it is left alone until its days are over. The editor always shows it. ---- */
    document.querySelectorAll("[data-lk-floating]").forEach((strip) => {
        const key = `lk-floating-${strip.dataset.lkFloating}`, edited = new URLSearchParams(location.search).has("preview_theme_version") || window.top !== window;
        let closedUntil = 0;
        try {
            closedUntil = Number(localStorage.getItem(key)) || 0;
        } catch (unavailable) { /* it is shown again on the next page */ }
        if (!edited && closedUntil > Date.now()) return;
        setTimeout(() => { strip.hidden = false; }, edited ? 0 : Number(strip.dataset.after) * 1000);
        strip.querySelector(".lk-floating__close").addEventListener("click", () => {
            strip.hidden = true;
            remember(key, String(Date.now() + Number(strip.dataset.closedFor) * 864e5));
        });
    });

    /* Arabic is typed with and without its small marks, and with one alef for another; French without its accents. */
    const plain = (words) => words.toLowerCase().replace(/œ/g, "oe").normalize("NFKD").replace(/[\u0300-\u036f\u0640\u064b-\u0655\u0670]/g, "").replace(/\u0649/g, "\u064a").replace(/\u0629/g, "\u0647").trim();
    document.querySelectorAll("[data-lk-brands]").forEach((directory) => {
        const field = directory.querySelector("input[type=search]");
        if (!field) return;
        field.addEventListener("input", () => {
            const wanted = plain(field.value);
            let found = 0;
            directory.querySelectorAll(".lk-brands__letter").forEach((letter) => {
                const names = [...letter.querySelectorAll("li")];
                names.forEach((name) => { name.hidden = !plain(name.dataset.name).includes(wanted); });
                const left = names.filter((name) => !name.hidden).length;
                letter.hidden = left === 0;
                found += left;
            });
            directory.querySelector(".lk-brands__none").hidden = found > 0;
        });
    });

    document.querySelectorAll("[data-lk-asked]").forEach((asked) => {
        const by = asked.querySelector(".lk-asked__by"), field = by.querySelector("input"), subjects = [...by.querySelectorAll("button")];
        const none = asked.querySelector(".lk-asked__none"), questions = [...asked.querySelectorAll("details")].map((one) => ({ one, says: plain(one.textContent) }));
        const find = () => {
            const chosen = subjects.find((button) => button.getAttribute("aria-pressed") === "true"), subject = chosen ? chosen.dataset.subject : "", wanted = field ? plain(field.value) : "";
            questions.forEach(({ one, says }) => { one.hidden = (subject !== "" && one.dataset.subject !== subject) || !says.includes(wanted); });
            none.textContent = questions.every(({ one }) => one.hidden) ? asked.dataset.none : "";
        };
        subjects.forEach((button) => button.addEventListener("click", () => {
            subjects.forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
            find();
        }));
        if (field) field.addEventListener("input", find);
        by.hidden = false;
    });

    document.querySelectorAll("[data-lk-fold]").forEach((words) => {
        const way = words.nextElementSibling, button = way.querySelector("button"), more = button.textContent;
        const isOpen = () => button.getAttribute("aria-expanded") === "true";
        const open = (isWanted) => {
            words.classList.toggle("is-folded", !isWanted);
            button.setAttribute("aria-expanded", String(isWanted));
            button.textContent = isWanted ? button.dataset.less : more;
        };
        const measure = () => {
            if (isOpen()) return;
            words.classList.add("is-folded");
            way.hidden = words.scrollHeight <= words.clientHeight + 4 && words.scrollWidth <= words.clientWidth + 4;
            words.classList.toggle("is-folded", !way.hidden);
        };
        button.addEventListener("click", () => {
            open(!isOpen());
            if (!isOpen()) words.scrollIntoView({ block: "nearest" });
        });
        words.addEventListener("focusin", () => { if (!way.hidden) open(true); });
        window.addEventListener("resize", measure);
        measure();
    });

    document.querySelectorAll("[data-lk-tabs]").forEach((group) => {
        const tabs = [...group.querySelectorAll('[role="tab"]')];
        const choose = (tab, focus) => {
            tabs.forEach((other) => {
                other.setAttribute("aria-selected", String(other === tab));
                other.tabIndex = other === tab ? 0 : -1;
                document.getElementById(other.getAttribute("aria-controls")).hidden = other !== tab;
            });
            if (focus) tab.focus();
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener("click", () => choose(tab));
            tab.addEventListener("keydown", (event) => {
                const rtl = getComputedStyle(group).direction === "rtl" ? -1 : 1;
                const step = { ArrowRight: rtl, ArrowLeft: -rtl, ArrowDown: 1, ArrowUp: -1 }[event.key];
                if (!step) return;
                event.preventDefault();
                choose(tabs[(index + step + tabs.length) % tabs.length], true);
            });
        });
    });

    document.querySelectorAll(".ml-card__thumb img, .ml-cat-tile img").forEach((image) => {
        if (image.complete) return;
        const frame = image.closest("a, .ml-card__media");
        if (!frame) return;
        frame.classList.add("lk-waiting");
        const arrived = () => frame.classList.remove("lk-waiting");
        image.addEventListener("load", arrived, { once: true });
        image.addEventListener("error", arrived, { once: true });
    });

    /* ---- the empty field to search in shows what may be asked, one phrase after the other, and stands still while somebody is in it -------------------------- */
    const calm = matchMedia("(prefers-reduced-motion: reduce)");
    document.querySelectorAll("[data-lk-examples]").forEach((field) => {
        const phrases = JSON.parse(field.dataset.lkExamples);
        let at = 0;
        if (phrases.length > 1) setInterval(() => {
            if (still() || calm.matches || document.hidden || field.value || field.matches(":focus, :hover") || !field.offsetWidth) return;
            at = (at + 1) % phrases.length;
            field.classList.add("lk-changes");
            setTimeout(() => {
                field.placeholder = phrases[at];
                field.classList.remove("lk-changes");
            }, 220);
        }, 3600);
    });

    /* ---- from a card to its page ------------------------------------------------------------------------------------------------------------------------------ */
    addEventListener("pageswap", (event) => {
        if (!event.viewTransition || !event.activation || !event.activation.entry) return;
        if (still() || !moves.has("page")) return event.viewTransition.skipTransition();
        if (!moves.has("product_image") || root.dataset.lkMotion === "subtle" || document.querySelector(".quickviewSlider2")) return;
        const picture = pressedCard && pressedCard.href === event.activation.entry.url ? pressedCard.querySelector("img") : null;
        const image = picture || window.lkCard(event.activation.entry.url);
        if (image) image.style.viewTransitionName = "lk-product";
    });
    let pressedCard = null;
    document.addEventListener("click", (event) => { pressedCard = event.target.closest("a[href]"); }, true);
    addEventListener("pageshow", (event) => {
        if (event.persisted) {
            document.querySelectorAll('[style*="view-transition-name"]').forEach((image) => { image.style.viewTransitionName = ""; });
            cartCount();
        }
    });

    /* ---- a row that opens a page by a click opens it from the keyboard too ------------------------------------------------------------------------------------- */
    document.querySelectorAll(".get-view-by-onclick").forEach((row) => {
        if (row.matches("a, button") || row.querySelector("a, button")) return;
        row.tabIndex = 0;
        row.setAttribute("role", "link");
        if (row.matches("li")) row.parentElement.setAttribute("role", "none");
        row.addEventListener("keydown", (event) => { if (event.key === "Enter") row.click(); });
    });

    /* ---- a page nobody is looking at does not move, and an order that was placed is marked once ------------------------------------------------------------------ */
    document.addEventListener("visibilitychange", () => root.classList.toggle("lk-hidden", document.hidden));
    if (can("celebration") && document.querySelector("[data-lk-celebrate]")) {
        for (let drop = 0; drop < 26; drop++) {
            const spark = document.createElement("span");
            spark.className = "lk-spark";
            spark.style.cssText = `left:${Math.random() * 100}vw;animation-delay:${Math.random() * .8}s;--lk-drift:${Math.random() * 120 - 60}px;background:${["#C9A77E", "#D9A3AD", "#C7D3C2"][drop % 3]}`;
            spark.addEventListener("animationend", () => spark.remove());
            body.appendChild(spark);
        }
    }

    /* ---- a composed page: its rows, its clocks and what goes on by itself -------------------------------------------------------------------------------- */
    const forth = (row, step) => row.scrollBy({ left: step * Math.max(240, row.clientWidth * .8) * (getComputedStyle(row).direction === "rtl" ? -1 : 1), behavior: still() ? "auto" : "smooth" });
    const sections = (part) => {
        // What goes on by itself in a section stands still once somebody stopped it there.
        each(part, "[data-lk-pause]", "pause", (button) => button.addEventListener("click", () => {
            const held = button.closest(".tbs").classList.toggle("is-held");
            button.setAttribute("aria-label", held ? button.dataset.goOn : button.dataset.stop);
        }));
        each(part, "[data-ml-rail]", "arrow", (button) => button.addEventListener("click", () => {
            const row = document.getElementById(button.dataset.mlRail);
            if (row) forth(row, Number(button.dataset.dir));
        }));
        // Arrows stand only beside a row that is longer than its place, and come and go with the width of the window.
        each(part, ".ml-rail-btns", "arrows", (arrows) => {
            const button = arrows.querySelector("[data-ml-rail]"), row = button && document.getElementById(button.dataset.mlRail);
            if (row) new ResizeObserver(() => { arrows.hidden = row.scrollWidth <= row.clientWidth + 4; }).observe(row);
        });
        // One point for each width of the row, where the merchant asked for them.
        each(part, "[data-ml-rail-dots]", "points", (host) => {
            const row = document.getElementById(host.dataset.mlRailDots);
            if (!row) return;
            const tell = () => { const at = Math.round(Math.abs(row.scrollLeft) / Math.max(1, row.clientWidth)); [...host.children].forEach((point, place) => point.classList.toggle("is-active", place === at)); };
            new ResizeObserver(() => {
                const wanted = Math.ceil((row.scrollWidth - 4) / Math.max(1, row.clientWidth));
                if (host.children.length !== (wanted > 1 ? wanted : 0)) host.replaceChildren(...Array.from({ length: wanted > 1 ? wanted : 0 }, (nothing, place) => {
                    const point = Object.assign(document.createElement("button"), { type: "button" });
                    point.setAttribute("aria-label", String(place + 1));
                    point.addEventListener("click", () => row.scrollTo({ left: place * row.clientWidth * (getComputedStyle(row).direction === "rtl" ? -1 : 1), behavior: still() ? "auto" : "smooth" }));
                    return point;
                }));
                tell();
            }).observe(row);
            row.addEventListener("scroll", () => requestAnimationFrame(tell), { passive: true });
        });
        // A row that goes on by itself waits while a finger or a pointer is on it, while nobody sees it and while the page is not looked at.
        each(part, "[data-ml-rail-auto]", "goes", (row) => {
            let seen = false, touched = false;
            new IntersectionObserver(([entry]) => { seen = entry.isIntersecting; }, { threshold: .4 }).observe(row);
            [["pointerenter", true], ["pointerleave", false], ["focusin", true], ["focusout", false], ["touchstart", true], ["touchend", false]].forEach(([name, does]) => row.addEventListener(name, () => { touched = does; }, { passive: true }));
            setInterval(() => {
                if (!seen || touched || document.hidden || still() || row.closest(".tbs.is-held")) return;
                Math.abs(row.scrollLeft) + row.clientWidth >= row.scrollWidth - 8 ? row.scrollTo({ left: 0, behavior: "smooth" }) : forth(row, 1);
            }, Math.max(2000, Number(row.dataset.mlRailAuto) || 4000));
        });
        // A clock counts down to the moment the server wrote and stops there.
        each(part, "[data-ml-countdown]", "clock", (clock) => {
            const end = Number(clock.dataset.mlCountdown) * 1000, units = [["days", 86400, Infinity], ["hours", 3600, 24], ["minutes", 60, 60], ["seconds", 1, 60]].map(([name, size, most]) => [clock.querySelector(`[data-unit="${name}"]`), size, most]);
            if (!end) return;
            const tell = () => {
                const left = Math.max(0, Math.floor((end - Date.now()) / 1000));
                units.forEach(([element, size, most]) => { const text = String(Math.floor(left / size) % most).padStart(2, "0"); if (element && element.textContent !== text) element.textContent = text; });
                if (left) setTimeout(tell, 1000 - Date.now() % 1000);
            };
            tell();
        });
    };
    document.addEventListener("lk:start", ({ detail }) => sections(detail));

    /* A phone folds what the foot lists; the same phone turned on its side has room for it again and nothing to open it with. */
    const narrow = matchMedia("(max-width: 767.98px)"), foldTheFoot = () => document.querySelectorAll(".lk-foot__way:not(.is-talk)").forEach((way) => { way.open = !narrow.matches; });
    foldTheFoot();
    narrow.addEventListener("change", foldTheFoot);
    const words = document.querySelector(".lk-nav .navbar-nav");
    if (words && matchMedia("(min-width: 992px)").matches) words.dataset.lkPill = "follows";
    start(document);
})(document.documentElement, document.body);
