// Campaigns, collections, groups and tests: a form that changes what already stands is the same form that makes a new one, and the page beside it follows.
(() => {
    'use strict';

    const { isStill, onStart, whenChanged } = window.lavkooPanels;
    const tell = (field) => ['input', 'change'].forEach((name) => field.dispatchEvent(new Event(name, { bubbles: true })));
    const write = (field, value) => { field.value = value ?? ''; tell(field); };

    // ---- a small list of what else can be done, laid where the button is that opened it
    const more = (list) => {
        const button = document.querySelector(`[popovertarget="${CSS.escape(list.id)}"]`);
        list.addEventListener('toggle', ({ newState }) => {
            if (newState !== 'open' || !button) return;
            const [at, size] = [button.getBoundingClientRect(), list.getBoundingClientRect()];
            const isBelow = at.bottom + size.height + 12 < innerHeight;
            const left = getComputedStyle(button).direction === 'rtl' ? at.left : at.right - size.width;
            list.style.top = `${isBelow ? at.bottom + 6 : at.top - size.height - 6}px`;
            list.style.left = `${Math.max(12, Math.min(innerWidth - size.width - 12, left))}px`;
        });
        list.addEventListener('click', ({ target }) => { if (target.closest('button')) list.hidePopover?.(); });
        document.querySelector('.v2-main')?.addEventListener('scroll', () => { if (list.matches(':popover-open')) list.hidePopover(); }, { passive: true });
    };

    // ---- what makes a new one is opened to change one that stands
    const maker = () => document.querySelector('[data-k-maker]');
    const openMaker = () => {
        const host = maker();
        if (!host.classList.contains('is-open')) { document.querySelector('[data-k-make]').click(); return; }
        (host.closest('.content') || host).scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
        host.scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
    };

    // ---- a campaign: the four places of the page become the one field the server reads
    const saidIn = (section) => ({ ...(section?.settings || {}), ...Object.fromEntries(Object.entries(section?.blocks?.[0]?.settings || {}).filter(([, value]) => value !== null && value !== '')) });
    const campaign = (form) => {
        const json = document.getElementById('cp-overrides-json');
        const id = document.getElementById('cp-editing-id');
        const submit = document.getElementById('cp-submit');
        const cancel = document.getElementById('cp-cancel-edit');
        const title = document.getElementById('cp-form-title');
        const front = document.querySelector('[data-k-front]');
        const kept = new Map();
        const places = [...form.querySelectorAll('#cp-form #cp-overrides .cp-override')].map((place) => ({
            place,
            slot: place.dataset.kPlace,
            type: place.querySelector('[data-k-type]'),
            fields: [...place.querySelectorAll('[data-setting-key]')],
            shown: front?.querySelector(`[data-k-front-place="${CSS.escape(place.dataset.kPlace)}"]`),
        }));
        const isAsked = (field, type) => {
            const line = field.closest('[data-k-for]');
            const isOfTheType = line.dataset.kFor.split(' ').includes(type);
            if (field.dataset.settingKey !== 'collection_id' || !isOfTheType) return isOfTheType;
            return field.closest('.cp-override').querySelector('[data-setting-key="source"]').value === 'collection';
        };
        const lookLike = ({ slot, type, fields, shown }) => {
            if (!shown) return;
            const value = (key) => { const field = fields.find((one) => one.dataset.settingKey === key); return field && isAsked(field, type.value) ? field.value.trim() : ''; };
            const picture = shown.querySelector('img');
            const image = value('image');
            if (picture.getAttribute('src') !== image) image ? picture.setAttribute('src', image) : picture.removeAttribute('src');
            picture.hidden = !image;
            shown.className = `k-front__place is-${slot} ${type.value ? 'is-dressed' : ''} ${image ? 'has-picture' : ''}`;
            shown.dataset.kKind = type.value;
            [['b', value('title') || (type.value ? type.selectedOptions[0].textContent : '')], ['small', value('subtitle')], ['em', value('button_text')]].forEach(([part, text]) => { shown.querySelector(part).textContent = text; });
        };
        const gather = () => {
            json.value = JSON.stringify(places.filter(({ type }) => type.value).map(({ slot, type, fields }) => {
                const settings = { ...(kept.get(slot)?.type === type.value ? kept.get(slot).settings : {}) };
                fields.filter((field) => isAsked(field, type.value)).forEach((field) => { if (field.value === '') delete settings[field.dataset.settingKey]; else settings[field.dataset.settingKey] = field.value; });
                return { slot, section: { type: type.value, settings } };
            }));
        };
        const follow = () => {
            places.forEach((one) => {
                one.place.classList.toggle('is-dressed', one.type.value !== '');
                one.fields.forEach((field) => { field.closest('[data-k-for]').hidden = !isAsked(field, one.type.value); });
                lookLike(one);
            });
            gather();
        };
        const begin = (isNew) => {
            form.reset();
            kept.clear();
            form.action = isNew ? submit.dataset.store : submit.dataset.update;
            id.value = '';
            id.disabled = isNew;
            submit.textContent = isNew ? submit.dataset.createLabel : submit.dataset.updateLabel;
            title.textContent = isNew ? title.dataset.kNew : title.dataset.kChange;
            cancel.hidden = isNew;
            form.querySelectorAll('.k-day input').forEach(tell);
        };
        const change = (stored) => {
            begin(false);
            id.value = stored.id;
            const named = (name) => form.querySelector(`[name="${name}"]`);
            write(named('name'), stored.name);
            write(named('page'), stored.page || 'home');
            write(named('priority'), stored.priority || 30);
            write(named('starts_at'), stored.starts_at);
            write(named('ends_at'), stored.ends_at);
            const markets = document.getElementById('cp-markets');
            if (markets) { [...markets.options].forEach((option) => { option.selected = (stored.storefront_countries || []).includes(option.value); }); tell(markets); }
            (stored.overrides || []).forEach(({ slot, section }) => {
                const place = places.find((one) => one.slot === slot);
                if (!place) return;
                const settings = saidIn(section);
                kept.set(slot, { type: section?.type, settings });
                place.type.value = section?.type || '';
                place.fields.forEach((field) => { if (settings[field.dataset.settingKey] !== undefined && settings[field.dataset.settingKey] !== null) field.value = settings[field.dataset.settingKey]; });
            });
            tell(form.querySelector('[data-k-type]'));
            openMaker();
        };
        whenChanged(form, follow);
        form.addEventListener('submit', gather);
        cancel.addEventListener('click', () => begin(true));
        document.querySelectorAll('.cp-edit').forEach((button) => button.addEventListener('click', () => change(JSON.parse(button.dataset.campaign))));
        document.querySelectorAll('[data-k-new-campaign]').forEach((button) => button.addEventListener('click', ({ isTrusted }) => { if (isTrusted && !id.disabled) begin(true); }));
    };

    // ---- the coupons of a campaign: a ticket that is chosen goes into the pocket at the head of the page
    const pocketOf = (form) => {
        const pocket = form.querySelector('[data-k-pocket]');
        const count = form.querySelector('[data-k-pocket-count]');
        form.addEventListener('change', ({ target }) => {
            if (target.name !== 'coupons[]') return;
            const { kOff, kCode } = target.closest('label').dataset;
            const ticket = pocket.querySelector(`[data-k-in="${target.value}"]`);
            if (target.checked && !ticket) {
                const line = document.createElement('li');
                line.dataset.kIn = target.value;
                line.classList.toggle('is-long', [...kOff].length > 7);
                const [off, code] = [document.createElement('b'), document.createElement('span')];
                [off.dir, code.dir, off.textContent, code.textContent] = ['auto', 'ltr', kOff, kCode];
                line.append(off, code);
                pocket.append(line);
            } else if (!target.checked) ticket?.remove();
            count.querySelector('b').textContent = pocket.children.length;
        });
    };
    const findIn = (field) => {
        const lines = [...document.querySelectorAll(field.dataset.kFindIn)].map((line) => [line, line.textContent.toLowerCase()]);
        const none = document.querySelector('[data-k-find-none]');
        field.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        field.addEventListener('input', () => {
            const words = field.value.toLowerCase().trim().split(/\s+/);
            lines.forEach(([line, text]) => { line.hidden = !words.every((word) => text.includes(word)); });
            none.hidden = lines.some(([line]) => !line.hidden);
        });
    };

    // ---- a picture that is no longer where it was leaves its place, not a torn sign
    const missing = (picture) => { const leave = () => { picture.hidden = true; }; picture.addEventListener('error', leave); if (picture.complete && picture.getAttribute('src') && picture.naturalWidth === 0) leave(); };

    onStart('.k-hung__picture > img, .k-front:not(.k-front--made) img, .k-hanging__place > img', missing);
    onStart('.k-more[popover]', more);
    onStart('[data-k-campaign]', campaign);
    onStart('[data-k-coupons-of-a-campaign]', pocketOf);
    onStart('[data-k-find-in]', findIn);
})();
