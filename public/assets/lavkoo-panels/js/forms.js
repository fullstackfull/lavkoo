// What a form does while somebody writes in it: the picture beside it follows, the bar that saves says what was changed, a text shows how much room is left,
// and the chapters of a long page stand on their string. Pages say what they want in data-k-*; nothing here sends or keeps anything.
(() => {
    'use strict';

    const panels = window.lavkooPanels;
    const { create, dayWords, HOUR, isRtl, isStill, onStart } = panels;
    const LINE = '.k-line, .k-field, .form-group';

    // ---- fields. A field is asked for by its id or its name; of several with one name the one that is chosen, or the first that can be seen, answers.
    const isTick = (field) => field.type === 'checkbox' || field.type === 'radio';
    const fieldsOf = (name, near = document) => {
        const scope = near.closest?.('[data-k-bench]') || document;
        const byId = document.getElementById(name);
        if (byId?.matches('input, select, textarea')) return [byId];
        const named = CSS.escape(name);
        const all = [...scope.querySelectorAll(`:is(input, select, textarea):is([name="${named}"], [name="${named}[]"])`)];
        const seen = all.filter((field) => field.type !== 'hidden');
        return seen.length ? seen : all;
    };
    // The field of a telephone number gives its name to a hidden one that the library of the country codes keeps in step with it.
    const isAsked = (field) => field.name !== '' || field.hasAttribute('data-intl-initialized');
    const answering = (fields) => {
        if (fields[0]?.type === 'radio') return fields.find((field) => field.checked);
        return fields.find((field) => field.offsetParent) || fields[0];
    };
    const valueOf = (name, near) => {
        const field = answering(fieldsOf(name, near));
        if (!field) return '';
        if (field.type === 'checkbox') return field.checked ? field.value || '1' : '';
        return field.value ?? '';
    };
    const DAY = { day: 'numeric', month: 'long', year: 'numeric' };
    const asDay = (value) => { const day = new Date(/^\d{4}-\d\d-\d\d$/.test(value) ? `${value}T00:00` : value); return Number.isNaN(day.getTime()) ? value : value.length === 10 ? day.toLocaleDateString(dayWords(), DAY) : day.toLocaleString(dayWords(), { ...DAY, hour: 'numeric', minute: '2-digit' }); };
    const saidBy = (name, near, as) => {
        const field = answering(fieldsOf(name, near));
        if (!field) return '';
        if (field.tagName === 'SELECT') return [...field.selectedOptions].filter((option) => option.value !== '').map((option) => option.dataset.kSays ?? option.textContent.trim()).join(isRtl() ? '، ' : ', ');
        if (isTick(field)) return field.checked ? field.dataset.kSays ?? document.querySelector(`label[for="${CSS.escape(field.id)}"]`)?.textContent.trim() ?? field.value : '';
        const value = String(field.value ?? '').trim();
        return as === 'day' && value ? asDay(value) : value;
    };

    // ---- everybody who has to know that something in a form changed. Libraries of the page tell only jQuery, and some buttons write into a field without a word.
    const followers = new WeakMap();
    const whenChanged = (scope, act) => {
        let waiting = 0;
        const soon = () => { cancelAnimationFrame(waiting); waiting = requestAnimationFrame(() => act()); };
        const known = followers.get(scope);
        if (known) { known.push(soon); act(); return; }
        const all = [soon];
        followers.set(scope, all);
        const tell = () => all.forEach((follower) => follower());
        ['input', 'change'].forEach((name) => scope.addEventListener(name, tell));
        scope.addEventListener('click', () => setTimeout(tell, 90));
        scope.addEventListener('reset', () => setTimeout(tell, 90));
        window.jQuery?.(scope).on('change.lavkoo select2:select.lavkoo select2:unselect.lavkoo', tell);
        act();
    };

    // ---- the picture beside the form
    const holds = (condition, near) => condition.split(' ').every((one) => {
        const [, not, name, wanted] = one.match(/^(!?)([^=]+)(?:=(.*))?$/);
        const value = valueOf(name, near);
        const isSo = wanted === undefined ? value !== '' && value !== '0' : wanted.split('|').includes(value);
        return isSo !== (not === '!');
    });
    // A code is spelled in letters of its own; only those that are new fall into their place.
    const spell = (part, said) => {
        const stood = [...part.children].map((letter) => letter.textContent);
        part.replaceChildren(...[...said].map((letter, place) => create('i', stood[place] === letter ? '' : 'is-new', letter)));
        part.querySelectorAll('.is-new').forEach((letter, place) => letter.style.setProperty('--k-place', place));
    };
    const PICTURES = new WeakMap();
    const showPicture = (picture) => {
        const file = answering(fieldsOf(picture.dataset.kMirrorPicture, picture))?.files?.[0];
        if (PICTURES.get(picture) === file) return;
        PICTURES.set(picture, file);
        picture.dataset.kStood ??= picture.getAttribute('src') || '';
        if (file) {
            const address = URL.createObjectURL(file);
            picture.addEventListener('load', () => URL.revokeObjectURL(address), { once: true });
            picture.src = address;
        } else if (picture.dataset.kStood) picture.src = picture.dataset.kStood;
        picture.hidden = !file && !picture.dataset.kStood;
    };
    // The word beside a typed number follows it: 5 أيام, 14 يومًا, 1 day (the forms stand on the word, `countedWord()` in PHP chooses the same way).
    const formFor = (forms, count) => {
        const [one, few, many] = forms;
        const lastTwo = Math.trunc(Math.abs(count)) % 100;
        const isOne = count === 1 || (document.documentElement.lang === 'fr' && Math.abs(count) < 2);
        if (many === undefined) return few === undefined || isOne ? one : few;
        return !Number.isInteger(count) || lastTwo < 3 ? one : lastTwo <= 10 ? few : many;
    };
    const countWords = (scope) => scope.querySelectorAll('[data-k-counted]').forEach((word) => {
        const said = formFor(word.dataset.kForms.split('|'), Number(valueOf(word.dataset.kCounted, word)) || 0);
        if (word.textContent !== said) word.textContent = said;
    });
    const mirror = (bench) => {
        const show = () => {
            // Everything is read before anything is written, so that a long form is laid out once for a key and not once for a field.
            [...bench.querySelectorAll('[data-k-mirror]')].map((part) => [part, saidBy(part.dataset.kMirror, part, part.dataset.kMirrorAs)]).forEach(([part, said]) => {
                if (part.textContent === said) return;
                part.dataset.kMirrorAs === 'letters' ? spell(part, said) : part.textContent = said;
            });
            bench.querySelectorAll('[data-k-when]').forEach((part) => { part.hidden = !holds(part.dataset.kWhen, part); });
            bench.querySelectorAll('[data-k-mirror-picture]').forEach(showPicture);
            bench.querySelectorAll('[data-k-follows]').forEach((part) => part.dataset.kFollows.split(' ').forEach((name) => part.setAttribute(`data-is-${name.replace(/[^a-z0-9]+/gi, '-')}`, valueOf(name, part))));
            bench.dispatchEvent(new CustomEvent('k-bench:shown'));
        };
        whenChanged(bench, show);
    };

    // ---- a choice of pictures or of words speaks for a select, which keeps the answer and whoever listens to it
    const choose = (group) => {
        const select = document.getElementById(group.dataset.kChoose);
        if (!select) return;
        const speaks = select.closest('.select-wrapper') || select;
        speaks.classList.add('k-is-spoken-for');
        speaks.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        const answers = [...group.querySelectorAll('input[type="radio"]')];
        answers.forEach((answer) => answer.addEventListener('change', () => {
            if (!answer.checked || select.value === answer.value) return;
            select.value = answer.value;
            ['input', 'change', 'click'].forEach((name) => select.dispatchEvent(new Event(name, { bubbles: true })));
        }));
        // A list that a reset or another script has changed moves the pill as well: it listens to the group, and is not told by `checked`.
        const show = () => {
            const was = answers.find((answer) => answer.checked);
            answers.forEach((answer) => { answer.checked = answer.value === select.value; answer.disabled = select.disabled; });
            if (was !== answers.find((answer) => answer.checked)) group.dispatchEvent(new Event('change'));
        };
        whenChanged(select, show);
        select.form?.addEventListener('reset', () => setTimeout(show, 90));
        group.dispatchEvent(new Event('change', { bubbles: true }));
    };

    // ---- a list of which several may be chosen, touched one by one. The list of the form keeps the answer.
    const chips = (part) => {
        const select = part.querySelector('select[multiple]');
        const row = create('div', 'k-markets__chips');
        const buttons = [...select.options].map((option) => {
            const chip = create('button', 'k-markets__chip', option.dataset.kSays || option.textContent.trim());
            chip.type = 'button';
            if (option.dataset.kPicture) chip.prepend(Object.assign(create('img', 'k-flag'), { src: option.dataset.kPicture, alt: '', width: 20, height: 20 }));
            chip.addEventListener('click', () => {
                option.selected = !option.selected;
                ['input', 'change'].forEach((name) => select.dispatchEvent(new Event(name, { bubbles: true })));
            });
            return [chip, option];
        });
        row.append(...buttons.map(([chip]) => chip));
        select.before(row);
        select.classList.add('k-is-spoken-for');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        const show = () => buttons.forEach(([chip, option]) => chip.setAttribute('aria-pressed', String(option.selected)));
        whenChanged(select, show);
        select.form?.addEventListener('reset', () => setTimeout(show, 90));
    };

    // ---- what makes a new one, folded at the head of the list
    const maker = (host) => {
        const doors = [...document.querySelectorAll('[data-k-make]')];
        const turn = (isOpen, isAsked) => {
            host.classList.toggle('is-open', isOpen);
            host.classList.remove('is-settled');
            host.inert = !isOpen;
            doors.forEach((door) => { door.setAttribute('aria-expanded', String(isOpen)); door.setAttribute('aria-controls', host.id); });
            const settle = () => { if (host.classList.contains('is-open')) host.classList.add('is-settled'); };
            setTimeout(settle, isStill() || !isAsked ? 0 : 440);
            if (!isAsked) return;
            history.replaceState(history.state, '', isOpen ? '#new' : location.pathname + location.search);
            if (isOpen) {
                panels.start(host);
                (host.closest('.content') || host).scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
                [...host.querySelectorAll('input, select, textarea')].find((field) => field.offsetParent && !['hidden', 'file'].includes(field.type) && !field.disabled && field.tabIndex >= 0)?.focus({ preventScroll: true });
            }
        };
        doors.forEach((door) => door.addEventListener('click', (event) => { event.preventDefault(); turn(!host.classList.contains('is-open'), true); }));
        turn(host.classList.contains('is-open') || location.hash === '#new', false);
    };

    // ---- what was changed, by name
    const nameOf = (field) => {
        if (field.dataset.kName) return field.dataset.kName;
        const line = field.closest(LINE);
        const label = line?.querySelector('.k-line__name, .k-field__label, .form-label, label') || (field.id && document.querySelector(`label[for="${CSS.escape(field.id)}"]`));
        if (!label) return '';
        const copy = label.cloneNode(true);
        copy.querySelectorAll('.k-line__must, .k-field__required, .text-danger, .tooltip-icon, .k-help, .visually-hidden').forEach((extra) => extra.remove());
        return copy.textContent.replace(/[*:]/g, '').replace(/\s+/g, ' ').trim();
    };
    const stateOf = (field) => (isTick(field) ? String(field.checked) : field.type === 'file' ? String(field.files.length) : field.multiple ? [...field.selectedOptions].map((option) => option.value).join('|') : field.value);
    const NAMED_AT_MOST = 4;
    const save = (bar) => {
        const form = bar.closest('form') || document.getElementById(bar.dataset.kSave);
        const said = bar.querySelector('.k-save__said span');
        if (!form || !said) return;
        const quiet = said.textContent;
        const stood = new Map();
        // A hidden field a picker writes into says so with data-k-counts.
        const fields = () => [...form.elements].filter((field) => isAsked(field) && field.name !== '_token' && field.name !== '_method' && (field.hasAttribute('data-k-counts') || !['hidden', 'submit', 'button', 'reset', 'fieldset'].includes(field.type)));
        const isBelow = ({ min, value }) => Boolean(min) && Number(value) < Number(min);
        // data-k-needs names a group of which one field has to be filled. A choice of pictures is seen for its select, so a field counts as asked for when its line can be seen.
        const missing = () => [...new Set(fields().filter((field) => {
            const line = field.closest(LINE);
            const isNeeded = field.required || line?.querySelector(':scope > .k-field__label .k-field__required, :scope > .k-field__named .k-field__required, .k-line__must');
            if (!isNeeded || field.disabled || isTick(field) || (line || field).offsetParent === null) return false;
            return String((field.tagName === 'SELECT' && field.selectedOptions[0]?.disabled ? '' : field.value) ?? '').trim() === '' || isBelow(field);
        }).map(nameOf).concat([...form.querySelectorAll('[data-k-needs]')].filter((group) => group.offsetParent !== null && ![...group.querySelectorAll('input')].some((field) => field.value !== '')).map((group) => group.dataset.kNeeds)))].filter(Boolean);
        const compare = () => {
            const changed = new Set();
            const lines = new Set();
            fields().forEach((field) => {
                if (!stood.has(field)) stood.set(field, stateOf(field));
                if (stood.get(field) === stateOf(field)) return;
                const line = field.closest(LINE);
                if (line) lines.add(line);
                changed.add(nameOf(field));
            });
            form.querySelectorAll('.has-changed').forEach((line) => line.classList.toggle('has-changed', lines.has(line)));
            lines.forEach((line) => line.classList.add('has-changed'));
            bar.classList.toggle('has-changes', changed.size > 0);
            const isNew = bar.dataset.kMissing !== undefined;
            const names = isNew ? missing() : [...changed].filter(Boolean);
            bar.classList.toggle('is-ready', isNew && !names.length);
            if (isNew ? !names.length : !changed.size) { said.textContent = isNew ? bar.dataset.kReady : quiet; return; }
            said.replaceChildren(`${isNew ? bar.dataset.kMissing : bar.dataset.kSaid} `, create('b', '', names.slice(0, NAMED_AT_MOST).join(isRtl() ? '، ' : ', ')), ...(names.length > NAMED_AT_MOST ? [' ', create('bdi', '', `+${names.length - NAMED_AT_MOST}`)] : []));
        };
        // The libraries of the page fill their fields after it has loaded; what they put there was not changed by anybody.
        const begin = () => setTimeout(() => { fields().forEach((field) => stood.set(field, stateOf(field))); whenChanged(form, compare); }, 400);
        document.readyState === 'complete' ? begin() : window.addEventListener('load', begin, { once: true });
        // A list that arrived later from the server and shows what was stored tells it with `k-form:filled`.
        form.addEventListener('k-form:filled', ({ target }) => { stood.set(target, stateOf(target)); compare(); });
    };

    // ---- how much of a text is used
    const room = (sign) => {
        const field = sign.closest(LINE)?.querySelector('[data-maxlength], [maxlength]');
        const most = Number(field?.dataset.maxlength || field?.maxLength);
        if (!field || !(most > 0)) return;
        const figure = sign.querySelector('.text-body-light');
        whenChanged(field, () => {
            if (figure) figure.textContent = `${field.value.length}/${most}`;
            sign.style.setProperty('--k-used', Math.min(100, Math.round((field.value.length / most) * 100)));
            sign.classList.toggle('is-full', field.value.length >= most);
        });
    };

    // ---- the languages of a text: how much of it is written in each
    const sheetsOf = (tab) => {
        const named = tab.dataset.bsTarget || tab.dataset.target || tab.dataset.targetSelector || (tab.getAttribute('href') || '').match(/^#.+/)?.[0];
        const language = CSS.escape(tab.id.split('-')[0]);
        return [...document.querySelectorAll(named || `#${language}-form, .${language}-form, #${language}-sub-title-form, #${language}-description-form`)];
    };
    const langs = (strip) => {
        const tabs = [...strip.querySelectorAll('.nav-link')];
        const show = () => tabs.forEach((tab) => {
            const asked = sheetsOf(tab).flatMap((sheet) => [...sheet.querySelectorAll('input, textarea')]).filter((field) => !isTick(field) && !['file', 'hidden', 'button', 'submit'].includes(field.type));
            const written = asked.filter((field) => field.value.replace(/<[^>]*>|&nbsp;/g, '').trim() !== '');
            tab.style.setProperty('--k-filled', asked.length ? Math.round((written.length / asked.length) * 100) : 0);
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', String(tab.classList.contains('active')));
        });
        tabs.forEach((tab) => {
            if (!tab.matches('a[href], button')) tab.tabIndex = 0;
            tab.addEventListener('click', () => setTimeout(() => { show(); tab.scrollIntoView({ block: 'nearest', inline: 'center', behavior: isStill() ? 'auto' : 'smooth' }); }, 0));
            tab.addEventListener('keydown', (event) => { if (!tab.matches('a[href], button') && ['Enter', ' '].includes(event.key)) { event.preventDefault(); tab.click(); } });
        });
        whenChanged(strip.closest('form, .offcanvas, .modal') || document.querySelector('.v2-main') || document.body, show);
    };

    // ---- a line that is longer than its place is drawn aside: its ends fade as long as something stands behind them, and what is chosen stands in its middle
    const drawnAside = (strip, host = strip) => {
        const open = strip.querySelector('[aria-current]:not([aria-current="false"])');
        const centre = () => { if (open) strip.scrollLeft += open.getBoundingClientRect().left + open.offsetWidth / 2 - strip.getBoundingClientRect().left - strip.clientWidth / 2; };
        const fade = () => {
            const box = strip.getBoundingClientRect();
            const parts = [...strip.querySelectorAll('a, button, form')].map((part) => part.getBoundingClientRect()).filter((part) => part.width);
            strip.classList.toggle('has-more-before', parts.some((part) => part.left < box.left - 2));
            strip.classList.toggle('has-more-after', parts.some((part) => part.right > box.right + 2));
            host.classList.toggle('is-long', strip.scrollWidth > strip.clientWidth + 2);
        };
        const lay = () => { host.classList.add('is-long'); fade(); };
        lay();
        strip.style.scrollBehavior = 'auto';
        centre();
        strip.style.scrollBehavior = '';
        document.fonts?.ready.then(() => { lay(); centre(); });
        strip.addEventListener('scroll', fade, { passive: true });
        new ResizeObserver(lay).observe(strip);
    };

    // ---- the pages beside this one
    const way = (host) => {
        const strip = host.querySelector('.k-way__strip');
        const all = host.querySelector('.k-way__all');
        host.querySelector('.k-way__list')?.replaceChildren(...[...strip.querySelectorAll('a')].map((link) => link.cloneNode(true)));
        drawnAside(strip, host);
        document.addEventListener('click', (event) => { if (all?.open && !all.contains(event.target)) all.open = false; });
        all?.addEventListener('keydown', (event) => { if (event.key === 'Escape') { all.open = false; all.querySelector('summary').focus(); } });
    };

    // ---- the chapters of a long page. A page of the new kind names its own; an older one is read by its headings, and a chapter that is hidden for this kind of product is not offered.
    const HEADINGS = ':scope .card :is(h2, h3, h4)';
    const chaptersOf = (page) => {
        const named = [...page.querySelectorAll('[data-k-part]')].filter((part) => part.offsetParent !== null);
        if (named.length) return new Map(named.map((part) => [part, part.dataset.kPart]));
        const titled = new Map();
        page.querySelectorAll(HEADINGS).forEach((heading) => {
            const card = heading.closest('.card');
            if (!titled.has(card) && card.offsetParent !== null && !heading.closest('.modal, .offcanvas')) titled.set(card, heading.textContent.trim());
        });
        // A card that only gathers others under a name gives its place on the string to them.
        const within = (holder) => {
            const held = [...titled.keys()].filter((card) => card !== holder && (holder === null || holder.contains(card)));
            return held.filter((card) => !held.some((other) => other !== card && other.contains(card)))
                .flatMap((card) => { const inner = within(card); return inner.length > 1 ? inner : [card]; });
        };
        return new Map(within(null).map((card) => [card, titled.get(card)]));
    };
    // a picture counts where the page says so: chosen now, or laid down before
    const countsAsPicture = (field) => field.type === 'file' && field.hasAttribute('data-k-counts');
    const isFilled = (field) => (countsAsPicture(field) ? field.files.length > 0 || !!field.closest('.k-drop')?.querySelector('.upload-file-img')?.getAttribute('src') : String(field.value ?? '').trim() !== '');
    const filled = (part) => {
        const fields = [...part.querySelectorAll('input, select, textarea')].filter((field) => !isTick(field) && (countsAsPicture(field) || !['hidden', 'file', 'button', 'submit'].includes(field.type)) && !field.disabled && !field.closest('.modal, .offcanvas, .select2-container') && isAsked(field));
        return fields.length ? Math.round((fields.filter(isFilled).length / fields.length) * 100) : 100;
    };
    const contents = (string) => {
        const page = document.getElementById(string.dataset.kContents);
        const list = string.querySelector('.k-contents__list');
        if (!page || !list) return;
        const beads = new Map();
        const read = new IntersectionObserver((entries) => entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            beads.forEach((link, part) => link.toggleAttribute('aria-current', part === entry.target));
            const link = beads.get(entry.target);
            if (link && string.scrollWidth > string.clientWidth) string.scrollBy({ left: link.getBoundingClientRect().left - string.getBoundingClientRect().left - 60, behavior: isStill() ? 'auto' : 'smooth' });
        }), { root: document.querySelector('.v2-main'), rootMargin: '-15% 0px -70% 0px' });
        const thread = () => {
            const chapters = chaptersOf(page);
            const names = [...chapters.values()].join('|');
            if (string.dataset.names !== names) {
                string.dataset.names = names;
                beads.forEach((link, part) => read.unobserve(part));
                beads.clear();
                list.replaceChildren(...[...chapters].map(([part, name], index) => {
                    part.id ||= `k-part-${index + 1}`;
                    const link = create('a', '', name);
                    link.href = `#${part.id}`;
                    link.addEventListener('click', (event) => {
                        event.preventDefault();
                        part.scrollIntoView({ block: 'start', behavior: isStill() ? 'auto' : 'smooth' });
                        part.querySelector('input:not([type=hidden]), select, textarea')?.focus({ preventScroll: true });
                    });
                    beads.set(part, link);
                    const item = create('li');
                    item.append(link);
                    return item;
                }));
                string.hidden = chapters.size < 3;
                beads.forEach((link, part) => read.observe(part));
            }
            [...beads].map(([part, link]) => [link, filled(part)]).forEach(([link, share]) => link.style.setProperty('--k-filled', share));
        };
        whenChanged(page, () => { thread(); clearTimeout(string.kLater); string.kLater = setTimeout(thread, 450); });
    };

    // ---- on a narrow page the stage beside the form is one line above it, and unfolds
    const fold = (button) => button.addEventListener('click', () => {
        const isOpen = button.closest('.k-look').classList.toggle('is-open');
        button.setAttribute('aria-expanded', String(isOpen));
        panels.start(button.closest('.k-look'));
    });

    // ---- a day as its reader writes it. The browser writes a day in the language it was installed in (mm/dd/yyyy), so the day stands in words over its field, and the field
    // only opens the calendar and takes what is typed. A script of the page may change the field without a word: what is written over it follows every change.
    const DAYS = [DAY, { ...DAY, month: 'short' }, { day: 'numeric', month: 'numeric', year: 'numeric' }];
    const WORDS = JSON.parse(document.getElementById('k-panel-words')?.textContent || '{}');
    const followsItsDay = (field, tell) => {
        const own = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
        Object.defineProperty(field, 'value', { ...own, set(value) { own.set.call(field, value); tell(); } });
        ['input', 'change'].forEach((name) => field.addEventListener(name, tell));
        field.form?.addEventListener('reset', () => setTimeout(tell));
        field.addEventListener('click', () => !field.readOnly && field.showPicker?.());
        tell();
    };

    // `x-k.day`: the written day is the thing itself.
    const day = (part) => {
        const field = part.querySelector('input'), said = part.querySelector('.k-day__said'), nothing = said.textContent;
        followsItsDay(field, () => {
            said.textContent = field.value ? asDay(field.value) : nothing;
            part.classList.toggle('is-open', !field.value);
        });
    };

    // A field for a day in any other form keeps its own dress; the longest way of writing the day that finds room is taken.
    const dayOver = (field) => {
        if (field.closest('.k-day, .k-dayface')) return;
        const holder = create('span', 'k-dayface'), face = create('span', ''), hasHour = field.type === 'datetime-local';
        const nothing = field.dataset.kDay ?? WORDS[hasHour ? 'choose_a_day_and_an_hour' : 'choose_a_day'] ?? '';
        const tell = () => {
            const at = field.value && new Date(hasHour ? field.value : `${field.value}T00:00`);
            holder.classList.toggle('is-empty', !at);
            face.textContent = at ? '' : nothing;
            if (at) DAYS.some((way) => { face.textContent = at.toLocaleString(dayWords(), hasHour ? { ...way, ...HOUR } : way); return face.scrollWidth <= face.clientWidth; });
        };
        face.setAttribute('aria-hidden', 'true');
        field.before(holder);
        holder.append(field, face);
        field.addEventListener('blur', () => holder.classList.remove('is-typing'));
        field.addEventListener('keydown', ({ key }) => { if (/^[0-9]$|^Arrow|^Backspace$|^Delete$/.test(key)) holder.classList.add('is-typing'); });
        followsItsDay(field, tell);
        new ResizeObserver(tell).observe(holder);
    };

    // A form that asks before it is sent: the question stands in the window of the house, and its button says the same as the one that was pressed.
    const asksFirst = (form) => {
        let isAgreed = false;
        form.addEventListener('submit', (event) => {
            if (isAgreed || (!window.Swal && window.confirm(form.dataset.kAsks))) { isAgreed = false; return; }
            event.preventDefault();
            event.stopImmediatePropagation();
            if (!window.Swal) return;
            const pressed = event.submitter || form.querySelector('[type="submit"]');
            const does = pressed.dataset.kTip || pressed.textContent.trim();
            window.Swal.fire({ title: pressed.getAttribute('aria-label') || does, text: form.dataset.kAsks, icon: 'warning', showCancelButton: true, reverseButtons: true, confirmButtonText: does, cancelButtonText: WORDS.cancel }).then(({ value }) => {
                if (!value) return;
                isAgreed = true;
                form.requestSubmit(pressed);
            });
        }, true);
    };

    // A choice that reads the page anew keeps what was typed beside it: in this tab alone and never in the address, a password and a file not at all.
    const keepTyped = (choice) => {
        const place = `k-typed:${location.pathname}`, NEVER = ['password', 'file', 'hidden', 'submit', 'button', 'reset'];
        const fields = () => [...choice.form.elements].filter((field) => field.name && field !== choice && !NEVER.includes(field.type));
        const isKept = (field, state) => stateOf(field) === state;
        const give = (field, state) => {
            if (isTick(field)) field.checked = state === 'true';
            else if (field.multiple) [...field.options].forEach((option) => { option.selected = state.split('|').includes(option.value); });
            else field.value = state;
        };
        const giveBack = () => {
            const typed = JSON.parse(sessionStorage.getItem(place) || '[]');
            sessionStorage.removeItem(place);
            // One answer may open or empty another, so whoever lost its own in the first round gets it back in the second.
            [1, 2].forEach(() => fields().forEach((field, at) => {
                const [name, state] = typed[at] ?? [];
                if (name !== field.name || isKept(field, state)) return;
                give(field, state);
                ['input', 'change'].forEach((what) => field.dispatchEvent(new Event(what, { bubbles: true })));
            }));
        };
        choice.addEventListener('change', () => sessionStorage.setItem(place, JSON.stringify(fields().map((field) => [field.name, stateOf(field)]))));
        if (document.readyState === 'complete') giveBack(); else window.addEventListener('load', giveBack);
    };

    // ---- what the browser finds wrong. Its own bubble speaks the language it was installed in and wears its own dress, so the words stand under the field, and the first one is brought before the eyes.
    // A field is also asked while somebody still writes; only what a press on the button found is told.
    let pressedAt = -Infinity, isFirst = true;
    const whatIsWrong = ({ validity, type, tagName, min, max, minLength, title, validationMessage }) => {
        if (validity.valueMissing) return WORDS[tagName === 'SELECT' || ['radio', 'checkbox', 'file', 'date'].includes(type) ? 'choose_this_first' : 'write_this_first'];
        if (validity.typeMismatch) return WORDS[type === 'url' ? 'write_the_whole_link' : 'write_an_email_like'];
        if (validity.rangeUnderflow) return `${WORDS.the_least_here_is}: ${type === 'number' ? min : asDay(min)}`;
        if (validity.rangeOverflow) return `${WORDS.the_most_here_is}: ${type === 'number' ? max : asDay(max)}`;
        if (validity.tooShort) return `${WORDS.the_fewest_letters_here}: ${minLength}`;
        return validity.customError ? validationMessage : title || WORDS.this_does_not_fit_here;
    };
    const quiet = (field) => { field.removeAttribute('aria-invalid'); const line = field.closest(LINE); line?.classList.remove('k-field--invalid'); line?.querySelector(':scope > [data-k-found]')?.remove(); };
    // The words stand under the field and take the place of what stood there before; without a line to stand on nothing is said.
    const tell = (field, words = whatIsWrong(field)) => {
        quiet(field);
        field.setAttribute('aria-invalid', 'true');
        const line = field.closest(LINE);
        if (!line) return false;
        const said = create('span', 'k-field__error', words);
        said.dataset.kFound = '';
        said.setAttribute('role', 'alert');
        line.append(said);
        line.classList.add('k-field--invalid');
        return true;
    };
    addEventListener('click', ({ target }) => { if (target.closest?.('button:not([type="button"], [type="reset"]), [type="submit"]')) [pressedAt, isFirst] = [performance.now(), true]; }, true);
    addEventListener('keydown', ({ key, target }) => { if (key === 'Enter' && target.matches?.('input')) [pressedAt, isFirst] = [performance.now(), true]; }, true);
    addEventListener('invalid', (event) => {
        const field = event.target, line = field.closest(LINE);
        if (!line || !WORDS.write_this_first || performance.now() - pressedAt > 900) return;
        event.preventDefault();
        tell(field);
        if (!isFirst) return;
        isFirst = false;
        const folded = field.closest('details:not([open])');
        if (folded) folded.open = true;
        requestAnimationFrame(() => { line.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' }); field.focus({ preventScroll: true }); });
    }, true);
    ['input', 'change'].forEach((kind) => addEventListener(kind, ({ target }) => { if (target.getAttribute?.('aria-invalid') && target.validity?.valid) quiet(target); }, true));

    Object.assign(panels, { mirror, whenChanged, valueOf, saidBy, tell, quiet, whatIsWrong });

    onStart('form[data-k-asks]', asksFirst);
    onStart('[data-k-choose]', choose);
    onStart('[data-k-markets]', chips);
    onStart('[data-k-bench]', mirror);
    onStart('form:has([data-k-counted])', (form) => whenChanged(form, () => countWords(form)));
    onStart('[data-k-save]', save);
    onStart('.k-day', day);
    onStart('input[type="date"], input[type="datetime-local"]', dayOver);
    onStart('.k-view__quick', (strip) => drawnAside(strip));
    onStart('.k-look__fold', fold);
    onStart('.k-room', room);
    onStart('[data-k-way]', way);
    onStart('[data-k-langs]', langs);
    onStart('[data-k-contents]', contents);
    onStart('[data-k-maker]', maker);
    onStart('select[data-k-keeps-typed]', keepTyped);
})();
