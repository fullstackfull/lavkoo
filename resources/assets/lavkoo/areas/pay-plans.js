/* What may be paid later under a price. Each <lk-later> asks the server what its own form has chosen and draws the answer; an answer for a choice that was left is thrown away.
   It wakes by being put into the page and sleeps by being taken out, so a part that is drawn again never has two. Pressing a provider starts nothing: it shows its plan and is
   remembered in this window of the browser as `lk.payLater`. */
(function () {
    "use strict";

    if (!window.customElements || customElements.get("lk-later")) return;

    const REMEMBERED = "lk.payLater", LIVES = 60000, PROVIDER_WAITS = 8000, LONGEST_TIMER = 3600000;
    const NOT_ASKED = ["_token", "id", "price", "product_variation_code"];
    const answers = new Map(), scripts = {};
    let widgets = 0;

    const remembered = () => { try { return sessionStorage.getItem(REMEMBERED); } catch { return null; } };
    const remember = (key) => { try { sessionStorage.setItem(REMEMBERED, key); } catch { /* a browser that keeps nothing forgets it with the page */ } };

    /* A product is read and its answer is kept for a minute. The basket is asked by POST, because its prices are refreshed on the way, and it is never kept: its address says nothing of what is in it. */
    const answerOf = async (address, signal, isSent) => {
        const kept = isSent ? null : answers.get(address);
        if (kept && kept.until > Date.now()) return kept.said;
        const headers = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
        if (isSent) headers["X-CSRF-TOKEN"] = document.querySelector('meta[name="_token"]')?.content || "";
        const answer = await fetch(address, { method: isSent ? "POST" : "GET", signal, credentials: "same-origin", headers });
        if (!answer.ok) throw new Error(answer.status);
        const said = await answer.json();
        if (!isSent) answers.set(address, { said, until: Math.min(Date.now() + LIVES, Date.parse(said.valid_until) || Infinity) });
        return said;
    };

    const within = (promise, time) => Promise.race([promise, new Promise((_, late) => setTimeout(() => late(new Error("late")), time))]);
    const fetched = (src) => scripts[src] = scripts[src] || new Promise((there, gone) => {
        document.head.append(Object.assign(document.createElement("script"), { src, async: true, onload: there, onerror: () => { delete scripts[src]; gone(new Error("gone")); } }));
    });

    /* The three ways a provider's own widget stands on a page (App\Enums\Bnpl\WidgetMount). */
    const mounts = {
        async constructor(place, widget) {
            await fetched(widget.script);
            place.id = place.id || `lk-later-widget-${++widgets}`;
            new window[widget.name]({ selector: `#${place.id}`, ...widget.inputs });
        },
        async element(place, widget) {
            if (widget.config_name) window[widget.config_name] = widget.config;
            const element = document.createElement(widget.name);
            Object.entries(widget.inputs).forEach(([name, value]) => element.setAttribute(name, value));
            place.replaceChildren(element);
            await fetched(widget.script);
        },
        script(place, widget) {
            return new Promise((there, gone) => {
                const script = Object.assign(document.createElement("script"), { src: widget.script, async: true, onload: there, onerror: () => gone(new Error("gone")) });
                Object.entries(widget.inputs).forEach(([name, value]) => script.setAttribute(`data-${name}`, value));
                place.replaceChildren(script);
            });
        },
    };

    const made = (html) => { const shell = document.createElement("template"); shell.innerHTML = html.trim(); return shell.content.firstElementChild; };

    customElements.define("lk-later", class extends HTMLElement {
        connectedCallback() {
            this.form = this.closest("form");
            this.isSent = this.hasAttribute("data-sent");
            this.names = this.querySelector("[data-later-names]");
            this.plans = this.querySelector("[data-later-plans]");
            this.rows = this.querySelector("[data-later-rows]");
            this.more = this.querySelector("[data-later-more]");
            this.leaving = new AbortController();
            const signal = this.leaving.signal;
            this.addEventListener("click", (event) => this.pressed(event), { signal });
            (this.form || document).addEventListener("lk:price", () => this.ask(), { signal });
            document.addEventListener("visibilitychange", () => { if (!document.hidden && this.until && this.until <= Date.now()) this.ask(true); }, { signal });
            // The picture and the button to buy come first.
            (window.requestIdleCallback || setTimeout)(() => this.isConnected && this.ask(), { timeout: 1500 });
        }

        disconnectedCallback() {
            this.leaving.abort();
            this.asking?.abort();
            clearTimeout(this.again);
        }

        address() {
            const address = new URL(this.dataset.ask, location.href), chosen = address.searchParams;
            if (this.form) new FormData(this.form).forEach((value, name) => { if (typeof value === "string" && !NOT_ASKED.includes(name)) chosen.set(name, value); });
            chosen.sort();
            return address.href;
        }

        async ask(isAnew = false) {
            const address = this.address();
            if (address === this.asked && !isAnew) return;
            this.asked = address;
            this.asking?.abort();
            this.asking = new AbortController();
            const { signal } = this.asking;
            clearTimeout(this.again);
            this.classList.add("is-asking");
            this.setAttribute("aria-busy", "true");
            try {
                const said = await answerOf(address, signal, this.isSent);
                if (signal.aborted) return;
                this.draw(said);
                said.waiting.forEach((key) => this.askOne(address, key, signal));
            } catch {
                if (!signal.aborted) { this.asked = null; this.close(); }
            } finally {
                if (!signal.aborted) { this.classList.remove("is-asking"); this.removeAttribute("aria-busy"); }
            }
        }

        /* A provider that has to be asked is asked by itself, so a slow one holds up nobody. */
        async askOne(address, key, signal) {
            let one = null;
            try {
                one = (await within(answerOf(`${address}&provider=${encodeURIComponent(key)}`, signal, this.isSent), PROVIDER_WAITS)).providers[0];
            } catch { /* it is left out */ }
            if (signal.aborted) return;
            if (one) this.providers.set(key, one);
            this.awaited.delete(key);
            this.lay();
        }

        draw(said) {
            this.order = said.order;
            this.providers = new Map(said.providers.map((one) => [one.key, one]));
            this.awaited = new Set(said.waiting);
            const until = Math.min(Date.now() + LONGEST_TIMER, Date.parse(said.valid_until) || Infinity);
            this.until = until;
            this.again = setTimeout(() => { if (!document.hidden) this.ask(true); }, Math.max(until - Date.now(), 1000));
            this.lay();
        }

        lay() {
            const there = this.order.map((key) => this.providers.get(key)).filter(Boolean);
            if (!there.length) return this.awaited.size ? undefined : this.close();
            this.hidden = false;
            this.names.replaceChildren(...there.map((one) => made(one.tab)));
            this.plans.replaceChildren(...there.map((one) => made(one.plan)));
            this.rows.replaceChildren(...there.map((one) => made(one.row)));
            this.names.hidden = there.length < 2;
            this.classList.toggle("has-several", there.length > 1);
            this.more.hidden = false;
            this.more.textContent = there.length > 1 ? this.more.dataset.several : this.more.dataset.one;
            const wanted = [this.chosen, remembered(), this.shown, there[0].key].find((key) => this.providers.has(key));
            this.show(wanted);
        }

        show(key) {
            this.shown = key;
            this.names.querySelectorAll("[data-later-key]").forEach((name) => name.setAttribute("aria-pressed", String(name.dataset.laterKey === key)));
            this.rows.querySelectorAll("[data-later-key]").forEach((row) => row.classList.toggle("is-chosen", row.dataset.laterKey === key));
            this.plans.querySelectorAll("[data-later-key]").forEach((plan) => { plan.hidden = plan.dataset.laterKey !== key; });
            const one = this.providers.get(key), place = this.plans.querySelector(`[data-later-key="${CSS.escape(key)}"] [data-later-widget]`);
            if (one.widget && place && !place.childNodes.length) this.mount(one, place);
        }

        /* Only the provider that is looked at loads anything of its own. One that does not come leaves the others where they are. */
        mount(one, place) {
            within(mounts[one.widget.mount](place, one.widget), PROVIDER_WAITS).catch(() => {
                if (this.providers.get(one.key) !== one) return;
                this.providers.delete(one.key);
                this.lay();
            });
        }

        pressed(event) {
            const name = event.target.closest("[data-later-names] [data-later-key]");
            if (name) {
                this.chosen = name.dataset.laterKey;
                remember(this.chosen);
                this.show(this.chosen);
            }
            if (event.target.closest("[data-later-more]")) {
                const sheet = this.querySelector("dialog");
                window.lk?.open ? window.lk.open(sheet.id) : sheet.showModal();
            }
        }

        close() {
            this.hidden = true;
            [this.names, this.plans, this.rows].forEach((part) => part.replaceChildren());
        }
    });
})();
