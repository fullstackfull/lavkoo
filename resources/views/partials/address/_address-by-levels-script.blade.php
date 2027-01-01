{{-- The script of _address-by-levels. Included by _unified-address-script, which calls `window.addressByLevels` for every block of that kind it finds. --}}
@once
    <style>
        .ua-levels .ua-wide { grid-column: 1 / -1; }
        .ua-levels input.form-control { min-height: 44px; font-size: max(16px, 1rem); }
        .ua-levels .ua-list { max-height: min(20rem, 50vh); overscroll-behavior: contain; }
        .ua-levels .ua-option { flex-wrap: wrap; gap: .1rem .75rem; overflow-wrap: anywhere; }
        .ua-levels .ua-option small { flex-basis: auto; }
        .ua-levels .ua-option .ua-path { flex-basis: 100%; }
        .ua-levels .ua-more, .ua-levels .ua-link { min-height: 44px; padding: .5rem .75rem; background: none; border: 0; color: inherit; font: inherit; font-weight: 600; text-decoration: underline; text-underline-offset: .25em; cursor: pointer; text-align: start; }
        .ua-levels .ua-more { display: block; width: 100%; }
        .ua-levels .ua-link { padding-inline: 0; }
        .ua-levels .ua-link:focus-visible, .ua-levels .ua-more:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
        .ua-levels .ua-state { grid-column: 1 / -1; color: var(--p-muted, var(--lk-muted-text)); }
        .ua-levels .ua-state[hidden] { display: none; }
        .ua-levels .ua-tell { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; }
        .ua-levels .ua-tell[hidden] { display: none; }
        .ua-levels .ua-tell input { flex: 1 1 12rem; }
        .ua-levels .ua-missing p:empty { display: none; }
    </style>
    <script>
        (function () {
            'use strict';

            var WAIT_BEFORE_ASKING_MS = 220;
            var WAIT_FOR_AN_ANSWER_MS = 15000;
            var PAGE = 30;
            var TOWN = 'city';
            var SHORTEST_QUICK_WORD = 2;

            function node(tag, className, text) {
                var made = document.createElement(tag);
                if (className) { made.className = className; }
                if (text) { made.textContent = text; }
                return made;
            }

            function show(element, visible) { if (element) { element.hidden = !visible; } }

            /** An answer that did not come is an error of its own: it is never read as an empty list. */
            function ask(url, parameters) {
                var controller = typeof AbortController === 'function' ? new AbortController() : null;
                var timer = controller ? setTimeout(function () { controller.abort(); }, WAIT_FOR_AN_ANSWER_MS) : null;
                var query = Object.keys(parameters).filter(function (name) { return parameters[name] !== null && parameters[name] !== undefined && parameters[name] !== ''; })
                    .map(function (name) { return name + '=' + encodeURIComponent(parameters[name]); }).join('&');
                return fetch(url + '?' + query, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', signal: controller ? controller.signal : undefined})
                    .then(function (response) { if (!response.ok) { throw new Error('status ' + response.status); } return response.json(); })
                    .finally(function () { clearTimeout(timer); });
            }

            /** A box that is searched as it is typed in and goes on page by page. */
            function Chooser(settings) {
                var input = settings.input;
                var words = settings.words;
                var list = node('ul', 'ua-list');
                var said = node('div', 'ua-sr-only');
                var id = 'ual-' + Math.random().toString(36).slice(2, 9);
                var chosen = null;
                var found = [];
                var next = null;
                var active = -1;
                var turn = 0;
                var timer = null;
                var loading = false;

                list.id = id;
                list.hidden = true;
                list.setAttribute('role', 'listbox');
                list.setAttribute('aria-label', input.labels && input.labels[0] ? input.labels[0].textContent.trim() : input.placeholder);
                said.setAttribute('role', 'status');
                input.parentNode.appendChild(list);
                input.parentNode.appendChild(said);
                [['role', 'combobox'], ['aria-autocomplete', 'list'], ['aria-controls', id], ['aria-expanded', 'false']].forEach(function (pair) { input.setAttribute(pair[0], pair[1]); });

                function name(place) { return (settings.locale === 'en' ? place.name_en : place.name_ar) || place.name; }

                function close() {
                    clearTimeout(timer);
                    turn++;
                    loading = false;
                    list.hidden = true;
                    active = -1;
                    said.textContent = '';
                    input.setAttribute('aria-expanded', 'false');
                    input.removeAttribute('aria-activedescendant');
                }

                function open() { list.hidden = false; input.setAttribute('aria-expanded', 'true'); }

                function tell(text, again) {
                    list.innerHTML = '';
                    var line = node('li', 'ua-status', text);
                    line.setAttribute('role', 'presentation');
                    list.appendChild(line);
                    if (again) { list.appendChild(button(words.again, again)); }
                    said.textContent = text;
                    open();
                }

                function button(text, press) {
                    var holder = node('li');
                    var made = node('button', 'ua-more', text);
                    holder.setAttribute('role', 'presentation');
                    made.type = 'button';
                    made.tabIndex = -1;
                    made.addEventListener('mousedown', function (event) { event.preventDefault(); });
                    made.addEventListener('click', press);
                    holder.appendChild(made);
                    return holder;
                }

                function option(place) {
                    var row = node('li', 'ua-option');
                    var other = settings.locale === 'en' ? place.name_ar : place.name_en;
                    var path = (place.path || []).map(function (above) { return above.name; }).join(' \u203a ');
                    row.id = id + '-' + found.indexOf(place);
                    row.setAttribute('role', 'option');
                    row.setAttribute('aria-selected', 'false');
                    row.appendChild(node('span', '', name(place)));
                    if (other && other !== name(place)) {
                        var second = node('small', '', other);
                        second.lang = settings.locale === 'en' ? 'ar' : 'en';
                        second.dir = 'auto';
                        row.appendChild(second);
                    }
                    if (path && settings.tellsThePath) { row.appendChild(node('small', 'ua-path', path)); }
                    row.addEventListener('mousedown', function (event) { event.preventDefault(); });
                    row.addEventListener('click', function () { choose(place); });
                    return row;
                }

                function draw(page, isFirst) {
                    if (isFirst) { found = []; list.innerHTML = ''; }
                    if (isFirst && !page.places.length) {
                        next = null;
                        tell(words[page.state] || words.not_found);
                        if (settings.onNone) { settings.onNone(page.state); }
                        return;
                    }
                    var known = {};
                    found.forEach(function (place) { known[place.id] = true; });
                    var more = list.querySelector('.ua-more');
                    if (more) { more.parentNode.remove(); }
                    page.places.filter(function (place) { return !known[place.id]; }).forEach(function (place) { found.push(place); list.appendChild(option(place)); });
                    next = page.next;
                    if (next) { list.appendChild(button(words.more, goOn)); }
                    said.textContent = words.results + ' ' + found.length;
                    open();
                }

                function load(after) {
                    var mine = ++turn;
                    var word = chosen && input.value === name(chosen) ? '' : input.value.trim();
                    loading = true;
                    settings.ask(word, after).then(function (page) {
                        if (mine !== turn) { return; }
                        loading = false;
                        draw(page, after === null);
                    }).catch(function () {
                        if (mine !== turn) { return; }
                        loading = false;
                        if (after === null) { tell(words.failed, function () { search(); input.focus(); }); return; }
                        var more = list.querySelector('.ua-more');
                        if (more) { more.textContent = words.failed + ' ' + words.again; }
                    });
                }

                function goOn() {
                    if (loading || !next) { return; }
                    var more = list.querySelector('.ua-more');
                    if (more) { more.textContent = words.loading; }
                    load(next);
                }

                function search() {
                    if (input.disabled || (settings.shortest && input.value.trim().length < settings.shortest)) { close(); return; }
                    tell(words.loading);
                    load(null);
                }

                function choose(place) {
                    chosen = place;
                    input.value = name(place);
                    close();
                    settings.onChoose(place);
                }

                function point(to) {
                    var rows = list.querySelectorAll('.ua-option');
                    if (!rows.length) { return; }
                    if (to >= rows.length && next) { goOn(); return; }
                    active = (to + rows.length) % rows.length;
                    rows.forEach(function (row, position) { row.setAttribute('aria-selected', position === active ? 'true' : 'false'); });
                    input.setAttribute('aria-activedescendant', rows[active].id);
                    rows[active].scrollIntoView({block: 'nearest'});
                }

                list.addEventListener('scroll', function () { if (list.scrollTop + list.clientHeight >= list.scrollHeight - 80) { goOn(); } });
                input.addEventListener('focus', function () { if (!input.hasAttribute('data-ua-quiet')) { search(); } });
                input.addEventListener('click', function () { if (list.hidden) { search(); } });
                input.addEventListener('input', function () {
                    if (chosen && input.value !== name(chosen)) { chosen = null; settings.onClear(); }
                    clearTimeout(timer);
                    turn++;
                    timer = setTimeout(search, WAIT_BEFORE_ASKING_MS);
                });
                input.addEventListener('keydown', function (event) {
                    if (event.key === 'ArrowDown') { event.preventDefault(); if (list.hidden) { search(); } else { point(active + 1); } }
                    else if (event.key === 'ArrowUp') { event.preventDefault(); point(active - 1); }
                    else if (event.key === 'Enter' && !list.hidden) { event.preventDefault(); if (found[active]) { choose(found[active]); } }
                    else if (event.key === 'Escape' && !list.hidden) { event.stopPropagation(); close(); }
                });
                input.addEventListener('blur', function () { close(); if (!chosen && !settings.keepsWhatIsTyped) { input.value = ''; } });

                return {
                    input: input,
                    chosen: function () { return chosen; },
                    put: function (place) { chosen = place; input.value = place ? name(place) : ''; },
                    empty: function () { chosen = null; input.value = ''; close(); },
                };
            }

            window.addressByLevels = function (root) {
                var part = function (name) { return root.querySelector('[data-ua-' + name + ']'); };
                var locale = root.getAttribute('data-locale');
                var words = JSON.parse(root.getAttribute('data-words'));
                var scope = root.closest('form') || root;
                var selector = root.getAttribute('data-ua-country-selector');
                var country = selector ? scope.querySelector(selector) : null;
                var region = part('region');
                var city = part('city-id');
                var placeId = part('place');
                var district = part('district');
                var national = part('national');
                var draftKey = root.getAttribute('data-draft');
                var levels = [];
                var form = null;
                var turn = 0;
                var isMissing = false;
                var writtenRows = Array.prototype.slice.call(scope.querySelectorAll('[data-ua-other]'));
                var cityRow = writtenRowOf('[name$="city"]');
                var postalRow = writtenRowOf('[name$="zip"], [name$="zip_code"]');

                /** Where one row holds both, each of the two is shown by the field it stands in. */
                function writtenRowOf(control) {
                    var row = writtenRows.filter(function (row) { return row.querySelector(control); })[0];
                    var holdsBoth = row && row.querySelector('[name$="city"]') && row.querySelector('[name$="zip"], [name$="zip_code"]');

                    return holdsBoth ? row.querySelector(control).closest('.form-group') || row : row;
                }

                function use(row, visible) {
                    if (!row) { return; }
                    row.hidden = !visible;
                    row.querySelectorAll('input, select, textarea').forEach(function (control) { control.disabled = !visible; });
                }

                function columns(place) {
                    region.value = place && place.region_id ? place.region_id : '';
                    city.value = place && place.city_id ? place.city_id : '';
                    placeId.value = place && place.id ? place.id : '';
                }

                /** The number of the town that is chosen, or nothing: a town of the directory has no city_id. */
                function town() {
                    var place = deepest();
                    return place && place.level === TOWN ? String(place.id || place.city_id) : '';
                }

                function deepest() {
                    return levels.reduce(function (place, level) { return level.chooser.chosen() || place; }, null);
                }

                /** A city written by hand belongs to the country and the place it was written for. */
                function forgetTheWrittenCity() { if (cityRow) { cityRow.querySelector('[name$="city"]').value = ''; } }

                function settle() {
                    columns(deepest());
                    if (town() !== '') { forgetTheWrittenCity(); }
                    levels.forEach(function (level, position) {
                        var above = position === 0 || levels[position - 1].chooser.chosen();
                        var box = level.chooser.input;
                        box.disabled = !above;
                        box.placeholder = above ? words.choose : words.above_first;
                        var isWritten = isMissing && position === levels.length - 1;
                        box.setCustomValidity(!box.disabled && !level.chooser.chosen() && !isWritten ? words.choose : '');
                        level.row.querySelector('.text-danger').hidden = isWritten;
                    });
                    use(cityRow, form !== null && (!form.has_places || (isMissing && !form.levels[form.levels.length - 1].required)));
                    keep();
                    root.dispatchEvent(new CustomEvent('unified-address:change', {bubbles: true, detail: {regionId: levels[0] && levels[0].chooser.chosen() ? 'chosen' : '', cityId: town()}}));
                }

                function chose(position, place) {
                    var before = town();
                    levels.slice(position + 1).forEach(function (level) {
                        var below = level.chooser.chosen();
                        if (below && !(below.path || []).some(function (above) { return above.id === place.id; })) { level.chooser.empty(); }
                    });
                    putAbove(place);
                    levels[position].chooser.put(place);
                    if (position === levels.length - 1) { setMissing(false); }
                    settle();
                    forgetTheDistrictOf(before);
                    if (position < levels.length - 1 && place.has_children === false) { setMissing(true); settle(); }
                }

                function putAbove(place) {
                    (place.path || []).forEach(function (above, at) {
                        // What lies between two levels of the form is told in the path and has no box of its own.
                        var index = form.levels.map(function (asked) { return asked.level; }).indexOf(above.level);
                        var held = levels[index] && levels[index].chooser.chosen();
                        if (held && held.id === null) { held.id = above.id; }
                        if (levels[index] && (!held || held.id !== above.id)) { levels[index].chooser.put({id: above.id, name: above.name, level: above.level, region_id: place.region_id, path: place.path.slice(0, at)}); }
                    });
                }

                function forgetTheDistrictOf(before) { if (before !== '' && before !== town()) { district.value = ''; } }

                function setMissing(on) {
                    isMissing = on;
                    show(part('missing-box'), on);
                    part('missing-open').setAttribute('aria-expanded', on ? 'true' : 'false');
                    if (form && form.levels.length) {
                        part('missing-words').textContent = form.levels[form.levels.length - 1].required ? words.missing_choose : words.missing_write;
                    }
                }

                function askFor(level) {
                    return function (word, after) {
                        var above = level === null ? null : levels.slice(0, level).reduce(function (place, one) { return one.chooser.chosen() || place; }, null);
                        return ask(root.getAttribute('data-places-url'), {country: country ? country.value : 'SA', parent_id: above ? above.id : null, q: word, level: level === null ? null : form.levels[level].level, after: after, limit: PAGE});
                    };
                }

                function build() {
                    root.querySelectorAll('[data-ua-level]').forEach(function (row) { row.remove(); });
                    var template = part('level-row');
                    levels = form.levels.map(function (asked, position) {
                        var row = template.content.firstElementChild.cloneNode(true);
                        var input = row.querySelector('input');
                        input.id = district.id.replace(/district$/, '') + asked.level + '-input';
                        row.querySelector('label').htmlFor = input.id;
                        row.querySelector('[data-ua-level-name]').textContent = asked.label;
                        if (position === form.levels.length - 1) { input.setAttribute('data-ua-input', ''); } else if (position === 0) { input.setAttribute('data-ua-region-input', ''); }
                        root.insertBefore(row, part('missing'));
                        return {row: row, chooser: Chooser({
                            input: input, words: words, locale: locale, ask: askFor(position),
                            onChoose: function (place) { chose(position, place); },
                            onClear: function () { var before = town(); levels.slice(position + 1).forEach(function (level) { level.chooser.empty(); }); settle(); forgetTheDistrictOf(before); },
                        })};
                    });
                    show(part('quick-row'), levels.length > 1);
                    show(part('missing'), levels.length > 0);
                    show(part('tell'), form.may_propose);
                    // A place of no customer, such as a warehouse, is its country and its levels alone.
                    if (root.hasAttribute('data-ua-place-only')) {
                        root.querySelectorAll('[data-ua-level] .text-danger').forEach(function (star) { star.textContent = ''; });
                        form.fields.district.state = form.fields.national_address.state = 'hidden';
                    }
                    show(part('district-row'), form.fields.district.state !== 'hidden');
                    part('district-name').textContent = form.fields.district.label;
                    district.disabled = form.fields.district.state === 'hidden';
                    show(root.querySelector('.ua-notice'), form.fields.national_address.state !== 'hidden');
                    show(part('national-row'), form.fields.national_address.state !== 'hidden');
                    national.disabled = form.fields.national_address.state === 'hidden';
                    national.required = form.fields.national_address.state === 'required';
                    use(postalRow, form.fields.postal_code.state !== 'hidden');
                }

                /** The saved address opens with its own place, by number, whether or not a page of a list would hold it. */
                function open(saved) {
                    var last = levels.length - 1;
                    if (!form.has_places || !saved || !(saved.region || saved.city)) { return; }
                    if (saved.region) { levels[0].chooser.put(saved.region); }
                    if (saved.city && (last > 0 || !saved.region)) { levels[last].chooser.put(saved.city); }
                    if (!saved.place) { return; }
                    ask(root.getAttribute('data-places-url') + '/' + saved.place, {country: country ? country.value : 'SA'}).then(function (answer) {
                        var at = saved.city ? last : 0;
                        if (!levels[at] || levels[at].chooser.chosen() !== (saved.city || saved.region)) { return; }
                        putAbove(answer.place);
                        levels[at].chooser.put(answer.place);
                        settle();
                        if (!answer.place.selectable) { levels[at].chooser.input.setCustomValidity(words.put_away); told(words.put_away); }
                    }).catch(function () { /* The place is shown as it was saved; the shop checks it again when the address is kept. */ });
                }

                function told(text, again) {
                    var state = part('state');
                    state.textContent = text || '';
                    if (again) { var press = node('button', 'ua-link', words.again); press.type = 'button'; press.addEventListener('click', again); state.appendChild(document.createTextNode(' ')); state.appendChild(press); }
                    show(state, !!text);
                }

                /** No country is chosen, where it may be left out. */
                function putAway() {
                    form = null;
                    levels = [];
                    told('');
                    root.querySelectorAll('[data-ua-level]').forEach(function (row) { row.remove(); });
                    ['quick-row', 'missing', 'district-row', 'national-row'].forEach(function (row) { show(part(row), false); });
                }

                function load(saved) {
                    var mine = ++turn;
                    if (country && country.value === '') { putAway(); return; }
                    told(words.loading);
                    ask(root.getAttribute('data-form-url'), {country: country ? country.value : 'SA'}).then(function (answer) {
                        if (mine !== turn) { return; }
                        form = answer;
                        told('');
                        setMissing(false);
                        build();
                        open(saved);
                        if (saved && saved.region && !saved.city) { setMissing(true); }
                        settle();
                    }).catch(function () {
                        if (mine === turn) { told(words.failed, function () { load(saved); }); }
                    });
                }

                function keep() {
                    if (!draftKey) { return; }
                    try {
                        sessionStorage.setItem(draftKey, JSON.stringify({country: country ? country.value : null, region: levels[0] && levels[0].chooser.chosen(), city: levels.length > 1 ? levels[levels.length - 1].chooser.chosen() : null}));
                    } catch (error) { /* A browser that keeps nothing goes without a draft. */ }
                }

                function draft() {
                    try { return (draftKey && JSON.parse(sessionStorage.getItem(draftKey))) || null; } catch (error) { return null; }
                }

                function saved() {
                    var of = function (kind, value, id) {
                        return !value && !root.getAttribute('data-' + kind + '-' + locale) ? null : {id: id, level: kind, name: root.getAttribute('data-' + kind + '-' + locale), name_ar: root.getAttribute('data-' + kind + '-ar'), name_en: root.getAttribute('data-' + kind + '-en'), region_id: region.value, city_id: kind === 'city' ? value : null, path: []};
                    };
                    var number = Number(root.getAttribute('data-place')) || null;
                    var itsTown = of(TOWN, city.value, number);
                    return {region: of('region', region.value, itsTown ? null : number), city: itsTown, place: number};
                }

                var quick = Chooser({
                    input: part('quick'), words: words, locale: locale, tellsThePath: true, shortest: SHORTEST_QUICK_WORD, keepsWhatIsTyped: true,
                    ask: askFor(null),
                    onChoose: function (place) { quick.empty(); chose(levels.length - 1, place); },
                    onClear: function () {},
                });

                part('missing-open').addEventListener('click', function () { setMissing(!isMissing); settle(); });
                part('missing-send').addEventListener('click', function () {
                    var above = levels.slice(0, -1).reduce(function (place, level) { return level.chooser.chosen() || place; }, null);
                    var answer = part('missing-answer');
                    var body = new FormData();
                    body.append('country', country ? country.value : 'SA');
                    body.append('name', part('missing-name').value.trim());
                    if (above) { body.append('parent_id', above.id); }
                    if (!body.get('name')) { part('missing-name').focus(); return; }
                    answer.textContent = words.loading;
                    fetch(root.getAttribute('data-missing-url'), {method: 'POST', body: body, credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': root.getAttribute('data-token')}})
                        .then(function (response) { if (!response.ok && response.status !== 422 && response.status !== 429) { throw new Error('status ' + response.status); } return response.json().then(function (told) { answer.textContent = told.message || words.failed; }); })
                        .catch(function () { answer.textContent = words.failed; });
                });
                national.addEventListener('input', function () {
                    var cleaned = national.value.replace(/[\u0660-\u0669]/g, function (digit) { return String(digit.charCodeAt(0) - 1632); }).replace(/[\u06F0-\u06F9]/g, function (digit) { return String(digit.charCodeAt(0) - 1776); }).replace(/[\s\p{Pd}\p{Cf}_.]+/gu, '').toUpperCase();
                    if (cleaned !== national.value) { national.value = cleaned; }
                    national.setCustomValidity('');
                });
                national.addEventListener('blur', function () { national.setCustomValidity(national.value === '' || new RegExp('^(?:' + national.pattern + ')$').test(national.value) ? '' : words.national); });
                if (postalRow) {
                    var hint = node('small', 'form-text ua-status');
                    var box = postalRow.querySelector('input');
                    hint.setAttribute('role', 'status');
                    hint.hidden = true;
                    if (box) {
                        box.insertAdjacentElement('afterend', hint);
                        box.addEventListener('change', function () {
                            var shape = form && form.fields.postal_code.pattern;
                            hint.textContent = words.postal;
                            hint.hidden = !shape || box.value.trim() === '' || new RegExp(shape).test(box.value.trim());
                        });
                    }
                }
                scope.addEventListener('submit', function () { try { sessionStorage.removeItem(draftKey); } catch (error) { /* As above. */ } });

                function countryChanged() { columns(null); forgetTheWrittenCity(); district.value = ''; load(null); }
                var asked = country ? country.value : null;
                var changed = function () { if (country.value !== asked) { asked = country.value; countryChanged(); } };
                if (country) {
                    country.addEventListener('change', changed);
                    if (window.jQuery) { window.jQuery(country).on('change', changed); }
                }

                var held = saved();
                var before = held.region || held.city ? null : draft();
                use(cityRow, false);
                if (before && before.region && country && before.country !== country.value && Array.prototype.some.call(country.options || [], function (option) { return option.value === before.country; })) {
                    country.value = before.country;
                    asked = country.value;
                    if (window.jQuery) { window.jQuery(country).trigger('change'); }
                }
                load(before && (!country || before.country === country.value) ? before : held);
            };
        })();
    </script>
@endonce
