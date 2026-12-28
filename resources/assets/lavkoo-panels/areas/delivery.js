// How goods reach a customer: the road that turns with who carries it, and a way of sending that grows while it is written.
(() => {
    'use strict';

    const { create, isStill, onStart, valueOf, whenChanged } = window.lavkooPanels;

    // A choice that asks first is made in the window and says nothing: whoever draws it is told when the window has gone.
    onStart('[data-k-carry]', (stage) => {
        const tell = () => stage.isConnected && stage.dispatchEvent(new Event('change', { bubbles: false }));
        document.addEventListener('hidden.bs.modal', () => setTimeout(tell, 60));
        document.addEventListener('click', (event) => { if (event.target.closest?.('.custom-modal-view')) setTimeout(tell, 60); });
        stage.querySelectorAll('form').forEach((form) => stage.addEventListener('change', (event) => { if (event.target === stage) form.dispatchEvent(new Event('change')); }));
    });

    // The days of a duration as DaysOnTheRoad reads them: the first and the last number, in the unit that is written beside them.
    const UNITS = [[/hour|\bhrs?\b|ساع/i, 1 / 24], [/week|[أا]سبوع|[أا]سابيع/i, 7], [/month|شهر|[أا]شهر|شهور/i, 30]];
    const daysOf = (said) => {
        const numbers = (said.replace(/[٠-٩]/g, (figure) => '٠١٢٣٤٥٦٧٨٩'.indexOf(figure)).match(/\d+(?:[.,]\d+)?/g) || []).map((number) => Number(number.replace(',', '.')));
        const unit = UNITS.find(([name]) => name.test(said))?.[1] ?? 1;
        return numbers.length ? [Math.min(...numbers) * unit, Math.max(...numbers) * unit] : null;
    };
    const DRAWN_AT_MOST = 14;
    onStart('[data-k-along]', (road) => {
        const form = road.closest('form');
        const place = road.querySelector('[data-k-along-days]');
        whenChanged(form, () => {
            const days = daysOf(valueOf('duration', road));
            const [earliest, latest] = days || [0, 0];
            const stops = Math.min(DRAWN_AT_MOST, Math.ceil(latest));
            road.classList.toggle('is-under-way', stops > 0);
            if (place.children.length !== stops) place.replaceChildren(...Array.from({ length: stops }, (_, day) => create('i', '', stops <= 7 || day % 7 === 6 ? String(day + 1) : '')));
            [...place.children].forEach((stop, day) => stop.classList.toggle('is-perhaps', stops > 1 && day + 1 > Math.ceil(earliest) * (stops / Math.max(stops, Math.ceil(latest)))));
            const unit = form.querySelector('[data-k-unit-of-market]');
            const market = form.elements.storefront_country?.selectedOptions?.[0];
            if (unit && market?.dataset.kCurrency) unit.textContent = market.dataset.kCurrency;
        });
    });

    const choose = (select, value) => {
        select.value = value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    // The border that is touched in the grid stands in the pass beside it, already turned the other way: what is left is to say yes.
    onStart('[data-k-borders]', (borders) => {
        const { source_country: from, destination_country: into, open } = borders.querySelector('form').elements;
        const places = [...borders.querySelectorAll('[data-k-from]')];
        const since = borders.querySelector('[data-k-porter-since]');
        const stand = () => {
            const here = places.find((place) => place.dataset.kFrom === from.value && place.dataset.kInto === into.value);
            places.forEach((place) => place.setAttribute('aria-pressed', String(place === here)));
            [['[data-k-porter-from]', from], ['[data-k-porter-into]', into]].forEach(([side, select]) => borders.querySelectorAll(`${side} > *`).forEach((flag) => flag.classList.toggle('is-here', flag.dataset.is === select.value)));
            since.textContent = here?.dataset.kSince || '';
            return here;
        };
        const turn = () => { const here = stand(); if (here) open.checked = here.dataset.kOpen !== '1'; };
        places.forEach((place) => place.addEventListener('click', () => {
            choose(from, place.dataset.kFrom);
            choose(into, place.dataset.kInto);
            if (window.innerWidth < 1281) borders.querySelector('form').scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
        }));
        [from, into].forEach((select) => select.addEventListener('change', turn));
        const here = stand();
        if (here) open.checked = here.dataset.kOpen === '1';
    });

    // The figures of a route are typed in the money of the market the parcel arrives in.
    onStart('[data-k-route-price]', (form) => {
        const into = form.elements.destination;
        const say = () => form.querySelectorAll('[data-k-unit-of-route]').forEach((unit) => { unit.textContent = into.selectedOptions[0]?.dataset.kCurrency || ''; });
        into.addEventListener('change', say);
        say();
    });

    // A stamp that is touched is read into the desk beside the passport.
    onStart('[data-k-passport]', (passport) => {
        const desk = passport.querySelector('form');
        const country = desk.elements.destination_country;
        const stamps = [...passport.querySelectorAll('[data-k-stamp]')];
        const read = () => {
            const here = stamps.find((stamp) => stamp.dataset.kStamp === country.value);
            const may = JSON.parse(here?.dataset.kMay || '{}');
            stamps.forEach((stamp) => stamp.setAttribute('aria-pressed', String(stamp === here)));
            ['may_ship', 'may_export', 'may_import'].forEach((name) => { desk.elements[name].checked = Boolean(may[name]); });
            desk.elements.clearance_reference.value = may.clearance_reference || '';
        };
        stamps.forEach((stamp) => stamp.addEventListener('click', () => {
            choose(country, stamp.dataset.kStamp);
            if (window.innerWidth < 1281) desk.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
        }));
        country.addEventListener('change', read);
        read();
    });

    // The holiday of the shop: the script of the page writes the two days without a word, so they are read out again after every answer.
    onStart('[data-k-holiday]', (form) => {
        const days = ['vacation_start_date', 'vacation_end_date'].map((name) => form.elements[name]);
        const tell = () => setTimeout(() => days.forEach((day) => day.dispatchEvent(new Event('input', { bubbles: true }))), 60);
        form.querySelectorAll('[name="vacation_duration_type"]').forEach((answer) => answer.addEventListener('change', tell));
        days.forEach((day) => day.addEventListener('change', tell));
        form.addEventListener('reset', tell);
    });

    // The line of the basket: its two marks stand where the two amounts are, on a line a little longer than the larger one.
    onStart('[data-k-fill]', (form) => {
        const line = form.querySelector('.k-fill__line');
        whenChanged(form, () => {
            const least = Number(valueOf('minimum_order_amount', form)) || 0, free = form.elements.free_delivery_over_amount ? Number(valueOf('free_delivery_over_amount', form)) || 0 : null;
            const whole = Math.max(least, free ?? least, 1) * 1.45;
            line.style.setProperty('--k-least', least / whole);
            line.style.setProperty('--k-free', free === null ? 1 : Math.max(free, least) / whole);
        });
    });

    // All settings: a word finds the doors, and the rooms that hold none of them go dark.
    onStart('[data-k-house]', (house) => {
        const input = house.querySelector('#k-settings-search');
        const items = [...house.querySelectorAll('[data-k-settings-item]')];
        const rooms = [...house.querySelectorAll('[data-k-settings-group]')];
        const counter = house.querySelector('#k-settings-count');
        const plain = (text) => text.toLowerCase().replace(/[\u064b-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي');
        const kept = items.map((item) => plain(item.dataset.keywords));
        const find = () => {
            const words = plain(input.value.trim()).split(/\s+/).filter(Boolean);
            items.forEach((item, place) => { item.hidden = !words.every((word) => kept[place].includes(word)); });
            rooms.forEach((room) => {
                const found = room.querySelectorAll('[data-k-settings-item]:not([hidden])').length;
                const picture = house.querySelector(`.k-house__rooms a[href="#${room.id}"]`);
                room.hidden = found === 0;
                room.querySelector('[data-k-group-count]').textContent = found;
                picture.classList.toggle('is-dark', words.length > 0 && found === 0);
                picture.classList.toggle('is-lit', words.length > 0 && found > 0);
            });
            const shown = items.filter((item) => !item.hidden).length;
            house.querySelector('#k-settings-empty').hidden = shown !== 0;
            counter.textContent = words.length ? `${house.dataset.kHouse}: ${shown}` : counter.dataset.kAll;
        };
        const again = () => { input.value = ''; find(); input.focus(); };
        input.addEventListener('input', find);
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && input.value) { event.stopPropagation(); again(); }
            if (event.key === 'Enter') items.find((item) => !item.hidden && input.value.trim())?.click();
        });
        house.querySelector('[data-k-house-again]').addEventListener('click', again);
        document.addEventListener('keydown', (event) => {
            if (event.key !== '/' || event.target.matches('input, textarea, select')) return;
            event.preventDefault();
            input.focus();
        });
        find();
    });

    // A rule: where its number stands between what it may be, and where the usual one stands. A wide line is drawn by its orders, so that 48 of 720 is not lost at its start.
    onStart('[data-k-rule]', (rule) => {
        const input = rule.querySelector('input'), scale = rule.querySelector('.k-rule__scale'), back = rule.querySelector('[data-k-usual-again]');
        const [from, to, usual] = [rule.dataset.kFrom, rule.dataset.kTo, rule.dataset.kUsual].map(Number);
        const bent = (value) => (to - from > 100 ? Math.log1p(value - from) : value - from);
        const place = (value) => Math.min(1, Math.max(0, bent(Math.min(to, Math.max(from, value))) / (bent(to) || 1)));
        const show = () => {
            scale.style.setProperty('--k-at', place(Number(input.value) || from));
            scale.style.setProperty('--k-usual', place(usual));
            rule.classList.toggle('is-usual', Number(input.value) === usual);
        };
        input.addEventListener('input', show);
        input.form.addEventListener('reset', () => setTimeout(show));
        back.addEventListener('click', () => { input.value = usual; input.dispatchEvent(new Event('input', { bubbles: true })); input.dispatchEvent(new Event('change', { bubbles: true })); });
        show();
    });

    // On a phone the chapters of the rules are a strip, and the one that is open is brought into it.
    onStart('[data-k-rules-of]', (strip) => { const open = strip.querySelector('[aria-current]'); if (open && strip.scrollWidth > strip.clientWidth) strip.scrollBy({ left: open.getBoundingClientRect().left - strip.getBoundingClientRect().left - (strip.clientWidth - open.offsetWidth) / 2 }); });

    // The post of the gate stands at the score that is let through.
    onStart('[data-k-porter]', (form) => {
        const road = form.querySelector('.k-porter__road');
        whenChanged(form, () => road.style.setProperty('--k-post', Math.min(1, Math.max(0, Number(valueOf('recaptcha_minimum_score', form)) || 0))));
    });

    const figure = (value) => String(Math.round(value * 100) / 100);

    // The slip of one tax: a hundred, and what the rate that is being typed makes of it.
    onStart('[data-k-slip]', (slip) => {
        const form = slip.closest('form'), tax = slip.querySelector('[data-k-slip-tax]'), sum = slip.querySelector('[data-k-slip-sum]');
        whenChanged(form, () => { const rate = Number(valueOf(slip.dataset.kSlip, form)) || 0; tax.textContent = figure(rate); sum.textContent = figure(100 + rate); });
    });

    // The example receipt of the setup: the line of the tax goes where the answers send it.
    onStart('[data-k-till-receipt]', (form) => {
        const slip = form.querySelector('[data-k-receipt]');
        const [goods, delivery, sum] = ['goods', 'delivery', 'sum'].map((name) => slip.querySelector(`[data-k-of="${name}"]`));
        const chosen = (select) => (select ? [...select.selectedOptions].filter((option) => option.dataset.kRate) : []);
        const whole = (options) => options.reduce((total, option) => total + Number(option.dataset.kRate), 0);
        let stood = '';
        whenChanged(form, () => {
            const isHeld = form.elements.include_product_price.checked, kind = form.elements.tax_type.value;
            const ofOrder = chosen(form.querySelector('#order-taxes')), more = form.querySelector('[id^="additional_charge_"]');
            const isMore = !isHeld && form.querySelector('[name^="additional_status"]')?.checked && chosen(more).length > 0;
            const tax = !isHeld && kind === 'order_wise' ? 200 * whole(ofOrder) / 100 : 0, onDelivery = isMore ? 20 * whole(chosen(more)) / 100 : 0;
            goods.classList.toggle('is-held', isHeld || kind !== 'order_wise');
            goods.querySelector('span').textContent = isHeld ? slip.dataset.kHeld : kind === 'product_wise' ? slip.dataset.kOwn : kind === 'category_wise' ? slip.dataset.kShelf : ofOrder.map((option) => option.textContent.trim().replace(/\s+/g, ' ')).join(' + ');
            goods.querySelector('b').textContent = figure(tax);
            goods.hidden = !isHeld && kind === 'order_wise' && ofOrder.length === 0;
            delivery.hidden = !isMore;
            delivery.querySelector('b').textContent = figure(onDelivery);
            sum.textContent = `${figure(220 + tax + onDelivery)}${!isHeld && kind !== 'order_wise' ? ' +' : ''}`;
            const now = goods.textContent + sum.textContent;
            slip.classList.remove('is-new');
            if (stood && stood !== now) { void slip.offsetWidth; slip.classList.add('is-new'); }
            stood = now;
        });
    });
})();
