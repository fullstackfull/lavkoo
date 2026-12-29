// The back room: how many wrong tries a door takes and how long it stays shut, drawn as it is typed; addresses and examples that can be taken along.
(() => {
    'use strict';

    const { onStart, create } = window.lavkooPanels;

    onStart('[data-k-wrong-tries]', (form) => {
        const words = form.dataset;
        const spanOf = (seconds) => {
            const whole = Math.round(Number(seconds) || 0);
            const parts = [[Math.floor(whole / 3600), words.kH], [Math.floor((whole % 3600) / 60), words.kMin], [whole % 60, words.kS]];
            return whole === 0 ? words.kNone : parts.filter(([many]) => many).map(([many, unit]) => `${many} ${unit}`).join(' ');
        };
        const show = () => form.querySelectorAll('[data-k-tries]').forEach((road) => {
            const answer = (name) => (name ? form.elements[name]?.value : '');
            const many = Math.max(0, Math.floor(Number(answer(road.dataset.kTries)) || 0));
            const dots = road.querySelector('[data-k-tries-dots]');
            if (dots.childElementCount !== Math.min(many, 12)) dots.replaceChildren(...Array.from({ length: Math.min(many, 12) }, () => create('i')));
            road.querySelector('[data-k-tries-said]').replaceChildren(...(many ? [create('small', '', words.kWrong), create('b', '', String(many))] : [create('b', '', words.kFirst)]));
            road.querySelector('[data-k-tries-shut]').textContent = spanOf(answer(road.dataset.kShut));
            const again = road.querySelector('[data-k-tries-again]');
            if (again) again.textContent = spanOf(answer(road.dataset.kAgain));
        });
        form.addEventListener('input', show);
        form.addEventListener('reset', () => setTimeout(show));
        show();
    });

    // The tables that can be emptied: found by name, counted while they are chosen, and named once more in the question.
    onStart('[data-k-emptying]', (form) => {
        const boxes = [...form.querySelectorAll('[name="tables[]"]')];
        const search = form.querySelector('[data-k-emptying-find]');
        const showsAll = form.querySelector('[data-k-emptying-all]');
        const count = (number) => Number(number).toLocaleString('en');
        const find = () => {
            const asked = search.value.trim().toLowerCase();
            form.querySelectorAll('[data-k-shelf]').forEach((shelf) => {
                const lines = [...shelf.querySelectorAll('[data-k-table]')];
                lines.forEach((line) => {
                    const isChosen = line.querySelector('input').checked;
                    const isAsked = asked === '' ? showsAll.checked || line.dataset.kInIt !== '0' : line.dataset.kTable.toLowerCase().includes(asked);
                    line.hidden = !isChosen && !isAsked;
                });
                shelf.hidden = lines.every((line) => line.hidden);
                if (asked !== '') shelf.open = !shelf.hidden;
            });
            form.querySelector('[data-k-emptying-none]').hidden = [...form.querySelectorAll('[data-k-shelf]')].some((shelf) => !shelf.hidden);
        };
        const say = () => {
            const chosen = boxes.filter((box) => box.checked).map((box) => box.closest('[data-k-table]'));
            const rows = chosen.reduce((sum, line) => sum + Number(line.dataset.kInIt), 0);
            const said = form.querySelector('[data-k-emptying-said]');
            const list = form.querySelector('[data-k-emptying-list]');
            said.textContent = chosen.length ? `${form.dataset.kTables}: ${count(chosen.length)}، ${form.dataset.kRows}: ${count(rows)}`.replace('،', document.documentElement.dir === 'rtl' ? '،' : ',') : said.dataset.kNone;
            form.classList.toggle('is-choosing', chosen.length > 0);
            const go = form.querySelector('[data-k-emptying-go]');
            if (go) go.disabled = chosen.length === 0;
            list.replaceChildren(...(chosen.length ? chosen.map((line) => {
                const item = create('li');
                item.append(create('b', '', (line.querySelector('span b') || line.querySelector('code')).textContent), create('span', '', count(line.dataset.kInIt)));
                return item;
            }) : [create('li', '', list.dataset.kNone)]));
            form.querySelectorAll('[data-k-shelf]').forEach((shelf) => {
                const many = shelf.querySelectorAll('input:checked').length;
                const mark = shelf.querySelector('[data-k-shelf-chosen]');
                mark.hidden = many === 0;
                mark.textContent = many;
            });
        };
        search.addEventListener('input', find);
        showsAll.addEventListener('change', find);
        search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        form.addEventListener('change', say);
        form.addEventListener('reset', () => setTimeout(() => { say(); find(); }));
        find();
        say();
    });

    // ---- the search: how much of a line is seen, said under the field it is written in
    const sayLength = (mark, words, length, least, most) => {
        const isLong = length > most;
        mark.style.setProperty('--k-part', Math.min(100, Math.round((length / most) * 100)));
        mark.dataset.kIs = length === 0 ? 'empty' : (isLong ? 'long' : (length < least ? 'short' : 'fits'));
        mark.replaceChildren(create('i'), create('b', 'k-num', `${length} / ${most}`), create('span', '', length === 0 ? '' : (isLong ? words.kLong : (length < least ? words.kShort : words.kFits))));
    };
    onStart('[data-k-lengths]', (sheet) => {
        const form = sheet.closest('form');
        const show = () => sheet.querySelectorAll('[data-k-length]').forEach((mark) => sayLength(mark, sheet.dataset, [...form.elements[mark.dataset.kLength].value.trim()].length, Number(mark.dataset.kLeast), Number(mark.dataset.kMost)));
        form.addEventListener('input', show);
        form.addEventListener('reset', () => setTimeout(show));
        show();
    });

    // A pattern with gaps: a word is touched into the place one was writing in, and the server fills the gaps in for the example.
    onStart('[data-k-patterns]', (form) => {
        const fields = { title: form.elements.title_template, description: form.elements.description_template };
        const shown = { title: document.getElementById('preview-title'), description: document.getElementById('preview-desc') };
        const marks = { title: document.getElementById('title-advice'), description: document.getElementById('desc-advice') };
        const empty = { title: shown.title.textContent, description: shown.description.textContent };
        const words = form.querySelector('[data-k-short]').dataset;
        const asked = {};
        let last = fields.title;
        const ask = async (type) => {
            const turn = asked[type] = (asked[type] || 0) + 1;
            const query = new URLSearchParams({ template: fields[type].value, type });
            const answer = await fetch(`${form.dataset.kPreview}?${query}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then((response) => response.json(), () => null);
            if (!answer || turn !== asked[type]) return;
            shown[type].textContent = answer.rendered || empty[type];
            const least = { title: 30, description: 70 }[type];
            sayLength(marks[type], words, answer.rendered ? answer.advice.length : 0, least, Number(marks[type].dataset.kMost));
        };
        Object.entries(fields).forEach(([type, field]) => {
            let waits;
            field.addEventListener('focus', () => { last = field; });
            field.addEventListener('input', () => { clearTimeout(waits); waits = setTimeout(() => ask(type), 220); });
            ask(type);
        });
        form.querySelectorAll('.insert-var').forEach((word) => word.addEventListener('click', () => {
            last.setRangeText(word.dataset.var, last.selectionStart, last.selectionEnd, 'end');
            last.dispatchEvent(new Event('input', { bubbles: true }));
            last.focus();
        }));
        document.querySelectorAll('[data-k-pattern]').forEach((button) => button.addEventListener('click', () => {
            const kept = JSON.parse(button.dataset.kPattern);
            ['entity_type', 'language_code', 'title_template', 'description_template'].forEach((name) => {
                form.elements[name].value = kept[name] ?? '';
                ['input', 'change'].forEach((event) => form.elements[name].dispatchEvent(new Event(event, { bubbles: true })));
            });
            form.elements.is_active.checked = Boolean(kept.is_active);
            form.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            fields.title.focus({ preventScroll: true });
        }));
    });

    // A road from an old address to a new one: one window draws a new one and changes one that is there.
    onStart('[data-k-road-form]', (form) => {
        const door = window.bootstrap?.Modal.getOrCreateInstance(form.closest('.modal'));
        const adds = form.getAttribute('action');
        const name = document.getElementById('redirect-form-title');
        const fill = (road) => {
            form.setAttribute('action', road?.action || adds);
            name.textContent = road ? form.dataset.kChange : form.dataset.kAdd;
            const answers = { from_path: road?.from ?? '', to_path: road?.to ?? '', status_code: road?.status ?? '301', match_type: road?.match ?? 'exact', note: road?.note ?? '' };
            form.elements.is_active.checked = !road || road.active === '1';
            Object.entries(answers).forEach(([field, answer]) => {
                form.elements[field].value = answer;
                ['input', 'change'].forEach((event) => form.elements[field].dispatchEvent(new Event(event, { bubbles: true })));
            });
            door?.show();
        };
        document.querySelectorAll('[data-k-road-new]').forEach((button) => button.addEventListener('click', () => fill()));
        document.querySelectorAll('.redirect-edit').forEach((button) => button.addEventListener('click', () => fill(button.dataset)));
        if (form.closest('[data-k-open-now]')) door?.show();
    });

    // The rules for the robots, read aloud while they are written.
    onStart('[data-k-robots]', (form) => {
        const words = form.dataset;
        const list = form.querySelector('[data-k-robots-said]');
        const none = form.querySelector('[data-k-robots-none]');
        const read = () => {
            const said = [];
            let whose = [];
            let isNaming = false;
            const block = () => { const one = { whose, rules: [] }; said.push(one); return one; };
            let open = null;
            form.elements.robot_text.value.split(/\r?\n/).map((line) => line.replace(/#.*$/, '').trim()).filter(Boolean).forEach((line) => {
                const [, name, answer] = line.match(/^([a-z-]+)\s*:\s*(.*)$/i) || [];
                const asks = (name || '').toLowerCase();
                if (asks === 'user-agent') {
                    if (!isNaming) { whose = []; open = null; }
                    whose.push(answer === '*' ? words.kEverybody : answer);
                    isNaming = true;
                    return;
                }
                if (asks === 'sitemap') { said.push({ map: answer }); return; }
                isNaming = false;
                if (!['allow', 'disallow'].includes(asks)) { if (!['crawl-delay', 'host'].includes(asks)) said.push({ strange: line }); return; }
                open ??= block();
                if (answer === '') open.rules.push([asks === 'disallow' ? words.kEverywhere : words.kNowhere, '', asks === 'disallow']);
                else if (answer === '/') open.rules.push([asks === 'disallow' ? words.kNowhere : words.kEverywhere, '', asks !== 'disallow']);
                else open.rules.push([asks === 'disallow' ? words.kShut : words.kOpen, answer, asks !== 'disallow']);
            });
            const place = (address) => { const bdi = create('bdi', '', address); bdi.dir = 'ltr'; return bdi; };
            list.replaceChildren(...said.map((one) => {
                const item = create('li', one.strange ? 'is-strange' : (one.map === undefined ? '' : 'is-map'));
                if (one.strange) item.append(create('b', '', words.kNotUnderstood), place(one.strange));
                else if (one.map !== undefined) item.append(create('b', '', words.kMap), place(one.map));
                else {
                    item.append(create('b', '', one.whose.join(' + ') || words.kEverybody));
                    one.rules.forEach(([says, where, isOpen]) => { const rule = create('span', isOpen ? 'is-open' : 'is-shut', says); if (where) rule.append(' ', place(where)); item.append(rule); });
                }
                return item;
            }));
            none.hidden = said.length > 0;
        };
        form.addEventListener('input', read);
        form.addEventListener('reset', () => setTimeout(read));
        read();
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-k-copy]');
        if (!button) return;
        const isTaken = await navigator.clipboard?.writeText(button.dataset.kCopy).then(() => true, () => false);
        if (isTaken) window.toastMagic?.success(button.dataset.kCopied);
    });

    // A picture a part did not bring leaves the drawing behind it, not a torn corner.
    const leave = (picture) => picture.remove();
    document.addEventListener('error', ({ target }) => { if (target.matches?.('img[data-k-if-there]')) leave(target); }, true);
    onStart('img[data-k-if-there]', (picture) => { if (picture.complete && !picture.naturalWidth && picture.loading !== 'lazy') leave(picture); });

    // ---- the manual of the API: code gets its colours, a language is chosen, an endpoint is tried
    const COLOURS = [
        ['note', /\/\/[^\n]*|\/\*[\s\S]*?\*\/|(?<![\w'"$])#[^\n]*/],
        ['key', /"(?:[^"\\\n]|\\.)*"(?=\s*:)/],
        ['text', /"(?:[^"\\]|\\.)*"|'(?:[^'\\]|\\.)*'|`(?:[^`\\]|\\.)*`/],
        ['name', /\$\w+|(?<=\s)--?[A-Za-z][\w-]*/],
        ['number', /\b\d+(?:\.\d+)?\b/],
        ['word', /\b(?:await|async|const|let|var|val|final|import|from|use|new|return|if|else|for|foreach|echo|exit|try|catch|throw|func|fun|class|true|false|null|nil|curl|POST|GET|PUT|PATCH|DELETE|Bearer)\b/],
        ['does', /\b[A-Za-z_]\w*(?=\()/],
    ];
    const HEADER = [['key', /^[\w-]+(?=: )/m], ['word', /\bBearer\b/], ['name', /<[^>]+>|\{[^}]+\}/]];
    const paint = (code) => {
        const colours = code.dataset.kCode === 'http' ? HEADER : COLOURS;
        const every = new RegExp(colours.map(([name, form]) => `(?<${name}>${form.source})`).join('|'), 'gm');
        const text = code.textContent, pieces = [];
        let done = 0;
        for (const found of text.matchAll(every)) {
            const [colour] = Object.entries(found.groups).find(([, value]) => value !== undefined);
            const piece = create('span', '', found[0]);
            piece.dataset.kInk = colour;
            pieces.push(text.slice(done, found.index), piece);
            done = found.index + found[0].length;
        }
        code.replaceChildren(...pieces, text.slice(done));
    };
    onStart('[data-k-code]', paint);

    onStart('[data-k-tongues]', (well) => {
        const tongues = [...well.querySelectorAll('[role="tab"]')];
        const speak = (tongue) => tongues.forEach((one) => {
            one.setAttribute('aria-selected', String(one === tongue));
            one.tabIndex = one === tongue ? 0 : -1;
            document.getElementById(one.getAttribute('aria-controls')).hidden = one !== tongue;
        });
        const remember = (tongue) => { speak(tongue); try { localStorage.setItem('k-tongue', tongue.id); } catch { /* a browser that keeps nothing starts with the first one */ } };
        well.addEventListener('click', (event) => { const tongue = event.target.closest('[role="tab"]'); if (tongue) remember(tongue); });
        well.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            if (!step || event.target.getAttribute('role') !== 'tab') return;
            const next = tongues[(tongues.indexOf(event.target) + step + tongues.length) % tongues.length];
            remember(next);
            next.focus();
        });
        let last = null;
        try { last = localStorage.getItem('k-tongue'); } catch { /* the first one */ }
        const known = tongues.find((tongue) => tongue.id === last);
        if (known) speak(known);
    });

    // A list of filters asks by itself; what is left empty does not stand in the address.
    onStart('form[data-k-sends-itself]', (form) => {
        form.addEventListener('change', (event) => { if (event.target.matches('select')) form.requestSubmit(); });
        form.addEventListener('formdata', ({ formData }) => { [...formData].forEach(([name, value]) => { if (value === '') formData.delete(name); }); });
    });

    // The contents are longer than a low window: the page one stands on is brought into sight in them, without moving the page itself.
    onStart('.k-manual__contents nav a[aria-current]', (link) => {
        const list = link.closest('nav');
        const below = link.getBoundingClientRect().bottom - list.getBoundingClientRect().bottom;
        if (below > -40) { list.scrollTop += below + list.clientHeight / 3; }
    });

    onStart('.k-manual__here', (button) => button.addEventListener('click', () => {
        const isOpen = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', String(isOpen));
    }));

    // Every refusal shown here was decided by the server and is decided there again when the request is sent.
    onStart('[data-console]', (form) => {
        const verdicts = JSON.parse(form.dataset.verdicts || '{}');
        const part = (name) => form.querySelector(`[data-console-${name}]`);
        const method = part('method'), refusal = part('refusal'), confirm = part('confirm-field'), result = part('result');
        const asked = (name) => Object.fromEntries([...form.querySelectorAll(`[data-console-${name}]`)].filter((field) => field.value !== '').map((field) => [field.getAttribute(`data-console-${name}`), field.value]));
        const show = () => {
            const verdict = verdicts[method.value] || { allowed: false };
            part('form').hidden = !verdict.allowed;
            refusal.hidden = Boolean(verdict.allowed);
            refusal.querySelector('p').textContent = verdict.message || form.dataset.kRefused;
            refusal.querySelector('a').hidden = !verdict.remedy;
            confirm.hidden = !verdict.needs_confirmation;
            part('confirm').placeholder = method.value;
            part('tier').textContent = verdict.tier === 'write' ? form.dataset.kWrites : '';
        };
        const say = (status, took, text) => {
            result.hidden = false;
            part('status').textContent = status;
            part('status').className = `k-num ${Number(status) >= 200 && Number(status) < 400 ? 'is-good' : 'is-bad'}`;
            part('duration').textContent = took;
            part('duration').parentElement.hidden = took === '';
            part('body').textContent = text;
            paint(part('body'));
        };
        method.addEventListener('change', show);
        show();
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const send = part('send'), token = part('token');
            send.disabled = true;
            try {
                const response = await fetch(form.dataset.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                    body: JSON.stringify({ method: method.value, path: asked('path'), payload: asked('field'), token: token.value, confirm: part('confirm').value }),
                });
                const answer = await response.json();
                if (answer.ok) say(answer.response.status, answer.response.duration_ms, answer.response.json !== null ? JSON.stringify(answer.response.json, null, 2) : (answer.response.text || ''));
                else say(response.status, '', answer.message || form.dataset.kRefused);
            } catch {
                say('', '', form.dataset.kBroken);
            }
            token.value = '';
            send.disabled = false;
        });
    });

    // Asked before a row goes: the window names it and takes its address along.
    onStart('[data-k-surely]', (link) => link.addEventListener('click', (event) => {
        const ask = document.getElementById('surely');
        if (!ask || !window.bootstrap) return;
        event.preventDefault();
        ask.querySelector('[data-k-surely-what]').textContent = link.dataset.kSurely;
        ask.querySelector('[data-k-surely-go]').href = link.href;
        window.bootstrap.Modal.getOrCreateInstance(ask).show();
    }));
})();
