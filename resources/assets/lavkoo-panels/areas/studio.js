// The studio: the shop in its frames, the letterbox of a design file, and addresses that can be taken along.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;

    // The shop is drawn at its true width and made small as one piece. It is asked for when the panel itself stands, and one frame waits for the other.
    onStart('[data-k-shopframe]', (frame) => {
        const wide = Number(getComputedStyle(frame).getPropertyValue('--k-wide'));
        new ResizeObserver(() => frame.clientWidth && frame.style.setProperty('--k-small', frame.clientWidth / wide)).observe(frame);
    });
    let turn = document.readyState === 'complete' ? Promise.resolve() : new Promise((go) => window.addEventListener('load', go, { once: true }));
    const show = (frame, address) => {
        const shop = frame.querySelector('iframe');
        frame.classList.add('is-coming');
        turn = turn.then(() => new Promise((go) => {
            const stands = () => { clearTimeout(late); frame.classList.remove('is-coming'); go(); };
            const late = setTimeout(stands, 12000);
            shop.addEventListener('load', stands, { once: true });
            shop.src = address;
        }));
    };
    onStart('[data-k-shopframe] > iframe[data-src]', (shop) => show(shop.parentElement, shop.dataset.src));

    // Another version steps into the same frames.
    onStart('[data-k-atelier]', (stage) => {
        const choices = [...stage.querySelectorAll('[data-k-shop-web]')];
        choices.forEach((choice) => choice.addEventListener('click', () => {
            if (choice.getAttribute('aria-pressed') === 'true') return;
            choices.forEach((other) => other.setAttribute('aria-pressed', String(other === choice)));
            const addresses = { web: choice.dataset.kShopWeb, app: choice.dataset.kShopApp };
            stage.querySelectorAll('[data-k-shopframe]').forEach((frame) => show(frame, addresses[frame.dataset.kShopframe]));
            stage.querySelector('[data-k-shop-open]').href = addresses.web;
        }));
    });

    onStart('[data-k-letterbox]', (box) => {
        const field = box.querySelector('input'), name = box.querySelector('[data-k-letterbox-name]'), asks = name.textContent;
        field.addEventListener('change', () => {
            box.classList.toggle('is-filled', field.files.length > 0);
            name.textContent = field.files[0]?.name ?? asks;
        });
        ['dragenter', 'dragleave', 'drop'].forEach((kind) => field.addEventListener(kind, () => box.classList.toggle('is-over', kind === 'dragenter')));
    });

    onStart('[data-k-copy]', (button) => button.addEventListener('click', async () => {
        const field = button.parentElement.querySelector('input');
        field?.select();
        try { await navigator.clipboard.writeText(button.dataset.kCopy); } catch { document.execCommand('copy'); }
        button.classList.add('is-taken');
        setTimeout(() => button.classList.remove('is-taken'), 1600);
    }));

    // The catalogue of sections: by family and by what is written.
    onStart('[data-k-catalogue]', (page) => {
        const search = page.querySelector(page.dataset.search), families = [...page.querySelectorAll(page.dataset.families)], cards = [...page.querySelectorAll(page.dataset.cards)], none = page.querySelector('[data-k-catalogue-none]');
        const sift = () => {
            const family = families.find((one) => one.getAttribute('aria-pressed') === 'true').dataset.family, term = search.value.trim().toLowerCase();
            cards.forEach((card) => { card.hidden = !((!family || card.dataset.family === family) && (card.dataset.search + ' ' + card.textContent).toLowerCase().includes(term)); });
            page.querySelectorAll('[data-k-family]').forEach((group) => { group.hidden = !cards.some((card) => !card.hidden && group.contains(card)); });
            none.hidden = cards.some((card) => !card.hidden);
        };
        search.addEventListener('input', sift);
        families.forEach((one) => one.addEventListener('click', () => { families.forEach((other) => other.setAttribute('aria-pressed', String(other === one))); sift(); }));
    });

    // The sign over the door: the logo written in the fields hangs in the small app beside them.
    onStart('[data-k-sign]', (form) => {
        const shown = form.querySelector('[data-k-sign-shown]'), fields = [...form.querySelectorAll('[data-k-sign-from]')], of = (name) => fields.find((field) => field.dataset.kSignFrom === name).value.trim();
        const opens = (address) => new Promise((done) => { const picture = new Image(); picture.onload = () => done(true); picture.onerror = () => done(false); picture.src = address; });
        const hang = async () => {
            form.querySelectorAll('.js-pick-theme-asset').forEach((one) => one.setAttribute('aria-pressed', String(document.getElementById(one.dataset.target).value === one.dataset.url)));
            for (const field of fields) field.closest('.k-sign__field').querySelector('[data-k-sign-broken]').hidden = !field.value.trim() || await opens(field.value.trim());
            const wanted = of('mobile_logo') || of('logo'), next = wanted && await opens(wanted) ? wanted : shown.dataset.kSignOurs;
            if (shown.getAttribute('src') === next) return;
            shown.src = next; shown.classList.remove('is-new'); requestAnimationFrame(() => shown.classList.add('is-new'));
        };
        form.addEventListener('change', hang);
        hang();
    });

    // The cabinet of parts: one drawer stands open, and the address says which.
    onStart('[data-k-parts]', (cabinet) => {
        const drawers = [...cabinet.querySelectorAll('.k-parts__drawers > a')], families = [...cabinet.querySelectorAll('.k-parts__family')];
        const open = () => {
            const wanted = drawers.find((drawer) => drawer.hash === location.hash) || drawers[0];
            drawers.forEach((drawer) => { if (drawer === wanted) drawer.setAttribute('aria-current', 'true'); else drawer.removeAttribute('aria-current'); });
            families.forEach((family) => { family.hidden = '#' + family.id !== wanted.hash; });
        };
        drawers.forEach((drawer) => drawer.addEventListener('click', (event) => { event.preventDefault(); history.replaceState(null, '', drawer.hash); open(); window.scrollTo({ top: 0 }); }));
        window.addEventListener('hashchange', open);
        open();
    });
})();
