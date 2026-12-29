// The till: the receipt grows line by line, held sales hang from the rail, and a scanned code opens its product. pos-script.js asks the server and writes what it
// answers; here only what was written is moved, and what a cashier would press by hand is pressed for them.
(() => {
    'use strict';

    const panels = window.lavkooPanels;
    const { isStill, create, turn, onStart } = panels;
    const EASE = 'cubic-bezier(.22, 1, .36, 1)';

    // The counter of a shop and that of the platform are one till: only the names of their addresses differ, and the way their windows are told to close.
    const addressOf = (name) => (document.getElementById(`route-vendor-${name}`) || document.getElementById(`route-admin-${name}`)).dataset.url;
    const putAway = (dialog) => window.jQuery(dialog).modal('hide');

    /** Tells `act` when a part of the page was written anew by the answer of the server. */
    const whenWritten = (part, act) => part && new MutationObserver(act).observe(part, { childList: true });

    // ---- the receipt: a new good is written with a small movement, a changed one turns its figure, and what was chosen for paying stays chosen
    const receipt = (till) => {
        const [sheet, bill] = [till.querySelector('[data-k-bill]'), document.getElementById('cart-summary')];
        const chosen = {};
        // A good that is put on the receipt leaves the hand: its window closes, and the search waits for the next one.
        const inTheHand = document.getElementById('quick-view');
        let isPutDown = false;
        inTheHand.addEventListener('click', ({ target }) => { if (target.closest('.quick-view-modal-add-cart-button')) isPutDown = true; });
        const linesOf = () => new Map([...bill.querySelectorAll('[data-k-line]')].map((line) => [line.dataset.kLine, { line, times: line.dataset.kTimes }]));
        let written = linesOf();
        const keepTheChoice = () => ['fulfillment', 'type'].forEach((name) => {
            const answer = chosen[name] && bill.querySelector(`input[name="${name}"][value="${chosen[name]}"]`);
            if (!answer || answer.checked || answer.closest('label').hidden) return;
            answer.checked = true;
            window.jQuery(answer).trigger('change');
        });
        const edge = () => {
            const { kMany = '0', kSum = '' } = bill.querySelector('form')?.dataset || {};
            const [many, sum] = [till.querySelector('[data-k-edge-many]'), till.querySelector('[data-k-edge-sum]')];
            if (many.textContent.trim() !== kMany) turn(many, kMany);
            if (sum.textContent.trim() !== kSum) turn(sum, kSum);
        };
        // Every niche says how many of it the receipt already holds.
        const taken = () => {
            const held = {};
            bill.querySelectorAll('.action-pos-update-quantity').forEach(({ dataset, value }) => { held[dataset.productKey] = (held[dataset.productKey] || 0) + Number(value); });
            till.querySelectorAll('.product-add-count').forEach((mark) => {
                const many = held[mark.id.split('-').pop()];
                mark.textContent = many || '';
                mark.classList.toggle('d-none', !many);
            });
        };
        const move = () => {
            const now = linesOf();
            now.forEach(({ line, times }, name) => {
                const before = written.get(name);
                if (before && before.times === times) return;
                if (!before) line.scrollIntoView({ block: 'nearest' });
                if (isStill()) return;
                if (before) line.querySelector('.k-bill__price').animate([{ opacity: 0, translate: '0 45%' }, { opacity: 1, translate: '0 0' }], { duration: 280, easing: EASE });
                else line.animate([{ opacity: 0, transform: 'translateY(-14px)' }, { opacity: 1, transform: 'none' }], { duration: 420, easing: EASE });
            });
            written = now;
        };
        bill.addEventListener('change', ({ target }) => { if (['fulfillment', 'type'].includes(target.name)) chosen[target.name] = target.value; });
        bill.addEventListener('input', ({ target }) => target.matches('.pos-paid-amount-element') && money(bill));
        whenWritten(bill, () => {
            panels.start(bill);
            keepTheChoice();
            money(bill);
            edge();
            taken();
            move();
            if (isPutDown) putAway(inTheHand);
            isPutDown = false;
        });
        money(bill);
        taken();

        // On a phone the edge pulls the receipt up; what is under the edge is out of reach until then.
        const [pull, roll] = [till.querySelector('[data-k-pull]'), till.querySelector('.k-till__roll')];
        const isPhone = matchMedia('(max-width: 767px)');
        const lift = (up) => {
            sheet.classList.toggle('is-up', up);
            pull.setAttribute('aria-expanded', String(up));
            roll.inert = isPhone.matches && !up;
        };
        pull.addEventListener('click', () => lift(!sheet.classList.contains('is-up')));
        document.addEventListener('keydown', ({ key }) => { if (key === 'Escape' && sheet.classList.contains('is-up') && !document.querySelector('.modal.show, .offcanvas.show, .offcanvas-sidebar.active')) lift(false); });
        document.addEventListener('pointerdown', ({ target }) => { if (isPhone.matches && sheet.classList.contains('is-up') && till.contains(target) && !sheet.contains(target)) lift(false); });
        isPhone.addEventListener('change', () => lift(false));
        lift(false);
    };

    // ---- the notes a customer is likely to hand over for this sum, so that the change is there with one press
    const money = (bill) => {
        const [field, notes] = [bill.querySelector('.pos-paid-amount-element'), bill.querySelector('[data-k-notes]')];
        if (!field || !notes) return;
        const sum = Number(field.min), given = Number(field.value);
        field.closest('.k-cash__cash').classList.toggle('is-short', given < sum);
        if (!notes.childElementCount && sum > 0 && !field.disabled) {
            const tens = 10 ** (String(Math.floor(sum)).length - 1);
            const likely = [...new Set([tens / 2, tens, tens * 5, tens * 10].map((note) => Math.ceil(sum / note) * note))].filter((note) => note > sum && note >= 1).slice(0, 2);
            [sum, ...likely].forEach((note) => {
                const button = create('button', 'k-num', new Intl.NumberFormat('en', note === sum ? { minimumFractionDigits: (field.min.split('.')[1] || '').length } : {}).format(note));
                button.type = 'button';
                button.dataset.kNote = note;
                button.addEventListener('click', () => {
                    field.value = note === sum ? field.min : note;
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                });
                notes.append(button);
            });
            notes.hidden = !likely.length;
        }
        [...notes.children].forEach((button) => button.setAttribute('aria-pressed', String(Number(button.dataset.kNote) === given)));
    };

    // ---- the held sales hang from the rail: a small copy of every ticket the server wrote, resumed with one press
    const rail = (host) => {
        const tickets = document.getElementById('hold-orders-modal-content');
        const search = document.querySelector('.view_all_hold_orders_search');
        const hang = () => {
            if (search?.value) return;      // the window shows a part of them only
            const held = [...tickets.querySelectorAll('[data-k-held]')];
            const hanging = new Set([...host.children].map((ticket) => ticket.dataset.kOf));
            const all = held.map(({ dataset: { kHeld, kWho, kMany, kSum } }) => {
                const ticket = create('button', 'k-hang');
                ticket.type = 'button';
                ticket.dataset.kOf = kHeld;
                ticket.title = `${host.dataset.kResume}: ${kWho}`;
                const said = create('span');
                said.append(create('span', 'k-num', `× ${kMany}`), '  ', create('span', 'k-num', kSum));
                ticket.append(create('b', '', kWho), said);
                ticket.addEventListener('click', () => { window.location.href = addressOf('pos-change-cart-editable').replace(':value', kHeld); });
                return ticket;
            });
            host.replaceChildren(...all);
            if (!isStill()) all.filter((ticket) => !hanging.has(ticket.dataset.kOf)).forEach((ticket, index) => ticket.animate([{ opacity: 0, transform: 'rotate(-9deg)' }, { opacity: 1, transform: 'rotate(4deg)', offset: .5 }, { transform: 'none' }], { duration: 620, delay: index * 60, easing: 'ease-out', fill: 'backwards' }));
        };
        whenWritten(tickets, () => { panels.start(tickets); hang(); });
        if (Number(host.dataset.kMany) > 0) window.viewAllHoldOrders?.('keyup');
    };

    // ---- giving up a held sale is pressed twice: the first press asks
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('.action-cancel-customer-order[data-k-asks]');
        if (!button || button.classList.contains('is-asked')) return;
        event.preventDefault();
        event.stopPropagation();
        const label = button.querySelector('span'), words = label.textContent;
        button.classList.add('is-asked');
        label.textContent = button.dataset.kAsks;
        setTimeout(() => { button.classList.remove('is-asked'); label.textContent = words; }, 4000);
    }, true);

    // ---- the search: a code that a scanner writes ends with Enter. When it is the code of exactly one product, its window opens; anything else is searched on the shelf.
    const scan = (field) => {
        const [form, box] = [field.closest('form'), document.getElementById('pos-search-box')];
        const cross = form.querySelector('.search-cross');
        const found = () => (box.offsetParent ? [...box.querySelectorAll('.k-found')] : []);
        const choose = (row) => { found().forEach((other) => other.classList.toggle('is-on', other === row)); row?.scrollIntoView({ block: 'nearest' }); };
        const away = () => { box.replaceChildren(); field.value = ''; cross.classList.add('d-none'); };
        field.addEventListener('input', () => cross.classList.toggle('d-none', !field.value));
        field.addEventListener('keydown', async (event) => {
            const rows = found(), on = rows.findIndex((row) => row.classList.contains('is-on'));
            if (['ArrowDown', 'ArrowUp'].includes(event.key) && rows.length) {
                event.preventDefault();
                return choose(rows[(on + (event.key === 'ArrowDown' ? 1 : on < 0 ? 0 : -1) + rows.length) % rows.length]);
            }
            if (event.key === 'Escape' && field.value) return away();
            if (event.key !== 'Enter' || !field.value.trim()) return;
            event.preventDefault();
            if (on >= 0) return rows[on].click();
            const code = field.value.trim();
            const address = new URL(addressOf('products-search-product'), window.location.href);
            address.searchParams.set('name', code);
            const answer = await panels.ask(address.href).catch(() => null);
            const rowsOf = new DOMParser().parseFromString(answer?.result || '', 'text/html').querySelectorAll('.k-found');
            const same = [...rowsOf].filter((row) => row.dataset.code.toLowerCase() === code.toLowerCase());
            if (same.length !== 1) return form.requestSubmit();
            away();
            window.quickView(same[0].dataset.id);
        });
        window.jQuery('#quick-view').on('hidden.bs.modal', () => field.focus({ preventScroll: true }));
        if (matchMedia('(pointer: fine)').matches) field.focus({ preventScroll: true });
    };

    // ---- a product in the hand: the figure turns when another colour or size is chosen, and the picture of the colour comes forward
    const inHand = (host) => whenWritten(host, () => {
        panels.start(host);
        const price = host.querySelector('.discounted-unit-price');
        if (!price) return;
        new MutationObserver(() => {
            if (!isStill()) price.animate([{ opacity: 0, translate: '0 40%' }, { opacity: 1, translate: '0 0' }], { duration: 300, easing: EASE });
        }).observe(price, { childList: true });
        host.querySelectorAll('.action-color-change').forEach((colour) => colour.addEventListener('change', () => {
            const at = [...host.querySelectorAll('.quickviewSlider2 .swiper-slide')].findIndex((slide) => slide.dataset.color && `#${slide.dataset.color}`.replace('##', '#').toLowerCase() === colour.value.toLowerCase());
            if (at >= 0) host.querySelector('.quickviewSlider2').swiper?.slideTo(at);
        }));
    });

    // ---- a window with one field: the field waits, and Enter presses its button
    const sends = (field) => {
        field.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            document.querySelector(field.dataset.kSends)?.click();
        });
        window.jQuery(field.closest('.modal')).on('shown.bs.modal', () => field.select());
    };

    // ---- the receipt is emptied: only this one, the held sales keep hanging
    const empties = (button) => button.addEventListener('click', async () => {
        button.disabled = true;
        const body = new FormData();
        const answer = await panels.ask(addressOf('pos-empty-cart'), { body }).catch(() => null);
        if (!answer?.view) return window.location.reload();
        window.jQuery('#cart-summary').html(answer.view);
        window.basicFunctionalityForCartSummary();
        window.posUpdateQuantityFunctionality();
        window.removeFromCart();
        window.renderCustomerAmountForPay();
        button.disabled = false;
        putAway(button.closest('.modal'));
        window.toastMagic?.info(document.getElementById('message-item-has-been-removed-from-cart').dataset.text);
    });

    // ---- the arch that is open stands where it is seen
    const arches = (string) => {
        const open = string.querySelector('[aria-current]');
        if (open) string.scrollLeft += open.getBoundingClientRect().left - string.getBoundingClientRect().left - (string.clientWidth - open.offsetWidth) / 2;
    };

    onStart('[data-k-till]', receipt);
    onStart('[data-k-rail]', rail);
    onStart('#search', scan);
    onStart('#quick-view-modal', inHand);
    onStart('[data-k-sends]', sends);
    // ---- the paper of a sale goes to the printer alone
    onStart('[data-k-prints]', (button) => button.addEventListener('click', () => window.jQuery(button.dataset.kPrints).printThis()));
    onStart('[data-k-empties]', empties);
    onStart('[data-k-arches]', arches);
})();
