"use strict";
(function () {
    var root = document.querySelector('.tb-app');
    // The marks of the panels, drawn once in the page (#ts-icons).
    function mark(name) { var drawn = document.getElementById('ts-icons'); return drawn ? drawn.content.querySelector('[data-mark="' + name + '"]').innerHTML : ''; }
    if (!root) return;

    var DATA = JSON.parse(document.getElementById('ts-data').textContent);
    var words = DATA.words.builder;

    var T = {
        searchToPick: words["search_to_pick"],
        noMatches: words["no_matches"],
        nothingPicked: words["nothing_picked_yet"],
        nothingPickedAll: words["nothing_picked_showing_all"],
        saving: words["saving"],
        saved: words["saved"],
        unsaved: words["unsaved_changes"],
        failed: words["could_not_save_try_again"],
        inherit: words["inherit"],
        visible: words["visible"],
        hidden: words["hidden"],
        showHide: words["show_hide"],
        remove: words["delete"],
        confirm: words["are_you_sure"],
        confirmDeleteSection: words["delete_this_section_and_everything_in_it"],
        confirmDeleteImage: words["delete_this_image_from_the_library"],
        deleteImage: words["delete_image"],
        blocks: words["what_the_section_shows"],
        addBlock: words["add_item"],
        backToSection: words["back_to_section"],
        noBlocks: words["nothing_here_yet_add_the_first_item"],
        settings: words["settings"],
        groups: {
            content: words["content"],
            source: words["what_it_shows"],
            layout: words["arrangement"],
            action: words["where_it_leads"],
        },
        previewExpires: words["this_link_works_for_the_next"],
        linkSearchTerm: words["what_to_search_for"],
        linkAddress: words["https_example_com_page"],
        previewMinutes: words["minutes"],
        deliverySchedule: words["schedule"],
        deliveryStarts: words["starts_at"],
        deliveryEnds: words["ends_at"],
        deliveryScheduleHint: words["leave_empty_to_run_always_times_are_the_stores_clock_not_the_visitors"],
        deliveryPlatforms: words["where_it_appears"],
        deliveryPlatformsHint: words["shows_in_every_place_you_tick_nothing_ticked_means_everywhere"],
        deliveryAudience: words["who_sees_it"],
        deliveryAudienceHint: words["nothing_ticked_means_everyone"],
        deliveryChannels: words["which_app"],
        deliveryChannelsHint: words["nothing_ticked_means_every_surface_use_this_only_to_keep_a_section_out_of_one_app"],
        channelWeb: words["web_storefront"],
        channelCustomerApp: words["customer_app"],
        channelVendorApp: words["vendor_app"],
        platformWeb: words["Website"],
        platformApp: words["Mobile_App"],
        platformDesktop: words["desktop"],
        platformTablet: words["tablet"],
        platformMobile: words["mobile"],
        audienceGuest: words["guests"],
        audienceCustomer: words["logged_in_customers"],
        upload: words["upload"],
        library: words["library"],
        clear: words["clear"],
        backToDefault: words["reset_to_default"],
        backToTheMiddle: words["back_to_the_middle"],
        uploading: words["Uploading"],
        emptyLibrary: words["no_images_uploaded_yet"],
        noLinkedBanner: words["no_linked_banner_use_the_image_below"],
        manageBanners: words["manage_banners_in_banner_setup"],
        readOnly: words["this_version_is_published_and_read_only_duplicate_it_to_a_draft_to_edit"]
    };

    var editable = root.dataset.editable === '1';
    var versionId = root.dataset.version;
    var page = root.dataset.page;
    var csrf = document.querySelector('meta[name="csrf-token"]');

    // code => display name for every live language except the default. A text field
    // renders one extra input per entry; empty list, no extra inputs, exactly as before.
    // key => name of every live customer segment; ticks join the audience token list.
    var SEGMENT_AUDIENCES = DATA.segments;

    var OPTION_NAMES = DATA.words.options;

    var LOCALE_OVERRIDES = (function () {
        try {
            var parsed = JSON.parse(root.dataset.localeOverrides || '{}');
            return Object.keys(parsed).map(function (code) {
                return {code: code, name: parsed[code]};
            });
        } catch (parseError) { return []; }
    })();

    /** The card that opens an area of a container, and how many of them one holds. ContainerAreas says both on the server. */
    var AREA = 'area';
    var MOST_AREAS = 4;

    var state = {
        sectionId: null,
        sectionType: null,
        blockId: null,
        blockType: null,
        tab: 'content',
        schema: {},
        settings: {},
        contentKeys: [],
        fieldGroups: {},
        styleKeys: [],
        accepts: [],
        blockLabels: {},
        blocks: [],
        dataNote: null,
        delivery: null,
        dirty: false
    };

    var structure = document.getElementById('tb-structure');
    var inspector = document.getElementById('tb-inspector');
    var inspectorTitle = document.getElementById('tb-inspector-title');
    var tabsBar = document.getElementById('tb-tabs');
    var actionsBar = document.getElementById('tb-actions');
    var statusEl = document.getElementById('tb-status');
    var frame = document.getElementById('tb-frame');
    var loader = document.getElementById('tb-loader');
    var stage = document.querySelector('.tb-stage');

    // The editor covers the whole viewport, so the page behind it must not scroll.
    document.body.style.overflow = 'hidden';

    // ---------- transport ----------------------------------------------------------
    var STAMP = 'X-Theme-Stamp';
    var stamp = root.dataset.stamp || '';
    var line = Promise.resolve();
    root.dataset.busy = '0';

    function headers() {
        return {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
        };
    }

    /* Signed out while the editor stood open. After signing in again in another window this one still holds the old key, and the page lends it the new one. */
    var SIGNED_OUT = [401, 419];
    function signedInAgain() {
        return fetch(location.href).then(function (answer) { return answer.text(); }).then(function (text) {
            var page = new DOMParser().parseFromString(text, 'text/html');
            var key = page.querySelector('.tb-app') ? page.querySelector('meta[name="csrf-token"]').getAttribute('content') : '';
            if (!key || key === csrf.getAttribute('content')) return false;
            csrf.setAttribute('content', key);
            document.querySelectorAll('input[name="_token"]').forEach(function (input) { input.value = key; });
            return true;
        }, function () { return false; });
    }

    function deliver(url, payload) {
        var said = headers();
        if (stamp) said[STAMP] = stamp;
        return fetch(url, {method: 'POST', headers: said, body: JSON.stringify(Object.assign({storefront: DATA.storefront}, payload))}).then(function (response) {
            if (SIGNED_OUT.includes(response.status)) return signedInAgain().then(function (isIn) {
                return isIn ? deliver(url, payload) : {ok: false, waits: true, body: {message: words["you_were_signed_out_sign_in_again_in_another_window_and_your_changes_are_sent"]}};
            });
            var now = response.headers.get(STAMP);
            return response.json()
                .catch(function () { return {}; })
                .then(function (body) {
                    if (response.status === 409 && body.conflict) return meetTheOther(now, url, payload);
                    if (now) stamp = now;
                    return {ok: response.ok, body: body};
                });
        }, function () {
            return {ok: false, waits: true, body: {message: words["no_connection_your_changes_are_kept_here_and_sent_when_it_is_back"]}};
        });
    }

    /* One request after the other: each carries the stamp the one before it was answered with. */
    function inTurn(work) {
        var done = line.then(work);
        root.dataset.busy = Number(root.dataset.busy) + 1;
        line = done.catch(function () {}).then(function () { root.dataset.busy = Number(root.dataset.busy) - 1; });
        return done;
    }

    function post(url, payload) {
        return inTurn(function () { return deliver(url, payload); });
    }

    /* Somebody else saved this draft since this window read it. Nothing was written: the person decides which one to go on from. */
    var asking = false;
    function meetTheOther(now, url, payload) {
        asking = true;
        return ask({
            title: words["this_draft_was_changed_elsewhere"],
            text: words["somebody_else_changed_this_draft_after_you_opened_it"],
            buttons: [
                {value: 'mine', label: words["save_mine_on_top_of_it"]},
                {value: 'theirs', label: words["load_the_newer_draft"], primary: true}
            ]
        }).then(function (answer) {
            if (answer.value !== 'mine') {
                state.dirty = false;
                location.reload();
                return new Promise(function () {});
            }
            asking = false;
            stamp = now;
            return deliver(url, payload);
        });
    }

    /** One small dialog for a question, a name or a choice. Resolves with the button pressed and what was typed. */
    function ask(question) {
        return new Promise(function (resolve) {
            var dialog = document.createElement('dialog');
            dialog.className = 'ts-ask';
            var title = document.createElement('h3');
            title.id = 'ts-ask-title';
            title.textContent = question.title;
            dialog.setAttribute('aria-labelledby', title.id);
            dialog.append(title);
            if (question.text) {
                var text = document.createElement('p');
                text.textContent = question.text;
                dialog.append(text);
            }
            var input = null;
            if (question.input) {
                input = document.createElement('input');
                input.className = 'tb-input';
                input.maxLength = 120;
                input.value = question.input.value || '';
                input.setAttribute('aria-label', question.input.label);
                input.placeholder = question.input.label;
                dialog.append(input);
            }
            var row = document.createElement('div');
            row.className = 'ts-ask__buttons';
            question.buttons.forEach(function (choice) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'tb-icon-btn' + (choice.primary ? ' tb-icon-btn--primary' : '');
                button.textContent = choice.label;
                button.addEventListener('click', function () { done(choice.value); });
                row.append(button);
            });
            dialog.append(row);
            function done(value) {
                var typed = input ? input.value.trim() : '';
                dialog.close();
                dialog.remove();
                resolve({value: value, text: typed});
            }
            dialog.addEventListener('cancel', function (event) { event.preventDefault(); done(null); });
            if (input) input.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') { event.preventDefault(); done(question.buttons[question.buttons.length - 1].value); }
            });
            root.append(dialog);
            dialog.showModal();
        });
    }

    /** An address the page gave may carry a question of its own already, such as the market. */
    function withQuery(address, asked) {
        var url = new URL(address, location.href);
        Object.keys(asked).forEach(function (name) { url.searchParams.set(name, asked[name]); });
        return url.toString();
    }

    function getJson(url) {
        return fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (r) { return r.json(); });
    }

    function notify(result) {
        if (!result.ok && result.body && result.body.message && window.toastMagic) {
            toastMagic.error(result.body.message);
        }
        return result;
    }

    function setStatus(text, tone) {
        statusEl.textContent = text || '';
        statusEl.className = 'tb-status' + (tone ? ' is-' + tone : '');
        root.classList.toggle('has-unsaved', tone === 'saving' || tone === 'error');
    }

    // ---------- live preview -------------------------------------------------------
    var refreshTimer = null;

    function refreshPreview() {
        if (!frame) return;
        clearTimeout(refreshTimer);
        refreshTimer = setTimeout(function () {
            if (loader) loader.classList.remove('is-hidden');
            // Same-origin, so the scroll position can be carried across the reload — the
            // difference between "the preview updated" and "the preview jumped to the top".
            try { frame.dataset.scroll = String(frame.contentWindow.scrollY || 0); } catch (e) { /* ignore */ }
            var base = frame.src.split('#')[0].replace(/([?&])tb=\d+/, '$1').replace(/[?&]$/, '');
            frame.src = base + (base.indexOf('?') === -1 ? '?' : '&') + 'tb=' + Date.now();
        }, 120);
    }

    function decorateFrame() {
        if (loader) loader.classList.add('is-hidden');
        var doc;
        try { doc = frame.contentDocument; } catch (e) { return; }
        if (!doc) return;

        try {
            var restore = parseInt(frame.dataset.scroll || '0', 10);
            if (restore > 0) {
                frame.contentWindow.scrollTo(0, restore);
            } else if (page === 'footer') {
                // Editing the footer: land the preview ON the footer instead of asking the
                // merchant to scroll a whole home page to find their change.
                frame.contentWindow.scrollTo(0, doc.body.scrollHeight);
            }
        } catch (e) { /* ignore */ }

        var style = doc.createElement('style');
        style.textContent = '[data-tb-section]{position:relative;transition:box-shadow .18s}'
            + '[data-tb-section]:hover{box-shadow:inset 0 0 0 2px rgba(61,139,122,.55)}'
            + '[data-tb-section].tb-selected{box-shadow:inset 0 0 0 2px #3d8b7a}';
        doc.head && doc.head.appendChild(style);

        doc.querySelectorAll('[data-tb-section]').forEach(function (node) {
            node.style.cursor = 'pointer';
            // Capture phase: a click on a link inside the section selects the section
            // instead of navigating the preview away from the page being edited.
            node.addEventListener('click', function (event) {
                if (event.target.closest('.ts-add')) return;
                event.preventDefault();
                event.stopPropagation();
                var item = structure.querySelector('.tb-item[data-id="' + node.getAttribute('data-tb-section') + '"]');
                if (item) selectSection(item, false, function (blocks) { return cardAt(node, event.target, blocks); });
            }, true);
        });

        markSelectedInFrame();

        if (frame.dataset.play) {
            var moving = doc.querySelector('[data-tb-section="' + frame.dataset.play + '"]');
            delete frame.dataset.play;
            if (moving) moving.scrollIntoView({block: 'center'});
        }
    }

    /** The card a click landed on: the piece of the section that stands among as many others as the section has cards on show. */
    function cardAt(section, target, blocks) {
        var named = target.closest('[data-tb-card]');
        if (named) return blocks.filter(function (block) { return String(block.id) === named.dataset.tbCard; })[0] || null;
        var shown = blocks.filter(function (block) { return block.is_visible; });
        for (var piece = target; piece && piece !== section; piece = piece.parentElement) {
            var beside = Array.prototype.filter.call(piece.parentElement.children, function (child) { return child.tagName === piece.tagName; });
            if (shown.length > 1 && beside.length === shown.length) return shown[beside.indexOf(piece)];
        }
        return null;
    }

    function markSelectedInFrame(scrollTo) {
        var doc;
        try { doc = frame && frame.contentDocument; } catch (e) { return; }
        if (!doc) return;
        doc.querySelectorAll('[data-tb-section]').forEach(function (node) { node.classList.remove('tb-selected'); });
        if (!state.sectionId) return;
        var target = doc.querySelector('[data-tb-section="' + state.sectionId + '"]');
        if (!target) return;
        target.classList.add('tb-selected');
        if (scrollTo) target.scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start'});
    }

    if (frame) {
        frame.addEventListener('load', decorateFrame);
        setTimeout(function () { if (loader) loader.classList.add('is-hidden'); }, 6000);
    }

    root.addEventListener('click', function (event) {
        var button = event.target.closest('.tb-gap-add');
        if (button) {
            button.disabled = true;
            post(root.dataset.urlAdd, {version_id: versionId, page: page, type: 'store_banner'})
                .then(function (added) {
                    var list = (added.body && added.body.section) || [];
                    var created = list[list.length - 1];
                    if (!created) throw new Error('add failed');
                    return post(root.dataset.urlUpdate, {
                        section_id: created.id,
                        settings: Object.assign({}, created.settings, {
                            banner_type: button.dataset.bannerType,
                            layout: button.dataset.layout
                        })
                    }).then(function () {
                        // Main Banner belongs at the very top; other slots keep their appended spot.
                        if (button.dataset.bannerType !== 'Main Banner') return null;
                        var ids = [created.id].concat(list
                            .filter(function (x) { return x.id !== created.id; })
                            .map(function (x) { return x.id; }));
                        return post(root.dataset.urlReorder, {version_id: versionId, page: page, order: ids});
                    });
                })
                .then(function () { return redrawRows(); })
                .catch(function () { button.disabled = false; });
        }
    });

    var refreshButton = document.getElementById('tb-refresh');
    if (refreshButton) refreshButton.addEventListener('click', refreshPreview);

    document.querySelectorAll('.tb-seg button[data-device]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.querySelectorAll('.tb-seg button[data-device]').forEach(function (other) { other.classList.remove('is-active'); });
            button.classList.add('is-active');
            if (stage) stage.dataset.device = button.dataset.device;
        });
    });

    // ---------- form controls ------------------------------------------------------
    function buildInput(field, key, value, optional) {
        var input;
        var resolved = (value === undefined || value === null) ? field.default : value;

        if (field.type === 'boolean' && optional) {
            // A breakpoint override needs a third state — inherit — which a checkbox cannot express.
            input = document.createElement('select');
            [['', T.inherit], ['1', T.visible], ['0', T.hidden]].forEach(function (option) {
                var node = document.createElement('option');
                node.value = option[0];
                node.textContent = option[1];
                if (value !== undefined && value !== null && String(value) !== ''
                    && option[0] === ((value === true || value === 'true' || value === 1 || value === '1') ? '1' : '0')) {
                    node.selected = true;
                }
                input.appendChild(node);
            });
        } else if (field.type === 'boolean') {
            input = document.createElement('input');
            input.type = 'checkbox';
            input.checked = (resolved === true || resolved === 'true' || resolved === 1 || resolved === '1');
        } else if (field.type === 'select' || field.type === 'source') {
            input = document.createElement('select');
            if (optional) input.appendChild(new Option(T.inherit, ''));
            (field.options || []).forEach(function (option) {
                var node = document.createElement('option');
                node.value = option;
                node.textContent = OPTION_NAMES[option] || option;
                if (String(option) === String(resolved)) node.selected = true;
                input.appendChild(node);
            });
        } else if (field.type === 'banner') {
            // Live picker over Promotion -> Banners rows: linking one makes the block render
            // that banner's image/link/text, so edits in Banner Setup show up here too.
            input = document.createElement('select');
            var none = document.createElement('option');
            none.value = '';
            none.textContent = T.noLinkedBanner;
            input.dataset.linked = resolved || '';
            input.appendChild(none);
            (field.choices || []).forEach(function (choice) {
                var node = document.createElement('option');
                node.value = choice.value;
                node.textContent = choice.label;
                if (String(choice.value) === String(resolved || '')) node.selected = true;
                input.appendChild(node);
            });
        } else if (field.type === 'textarea') {
            input = document.createElement('textarea');
            input.rows = 3;
            input.value = (resolved === null || resolved === undefined) ? '' : resolved;
        } else {
            input = document.createElement('input');
            input.type = {number: 'number', color: 'color', datetime: 'datetime-local'}[field.type] || 'text';
            if (field.type === 'number') ['min', 'max', 'step'].forEach(function (bound) { if (field[bound] !== undefined) input[bound] = field[bound]; });
            if (optional && field.type === 'number') input.placeholder = T.inherit;
            if (resolved !== null && resolved !== undefined) input.value = resolved;
            // A colour input reports #000000 when empty, so an untouched empty colour would
            // be saved as black. Mark it and drop it on collect unless it is actually picked.
            if (field.type === 'color' && (resolved === null || resolved === undefined || resolved === '')) {
                input.dataset.unset = '1';
            }
        }

        input.className = 'tb-input';
        input.dataset.key = key;
        input.disabled = !editable;
        input.addEventListener('input', onFieldChanged);
        input.addEventListener('change', onFieldChanged);

        function onFieldChanged() {
            if (painting) return;
            delete input.dataset.unset;
            scheduleAutosave();
        }

        if (field.type === 'number' && !optional && field.min !== undefined && field.max !== undefined) return withSlider(input, field);

        return input;
    }

    /** A number with both its bounds is dragged as well as typed. Past a bound, it says so and goes back to it. */
    function withSlider(input, field) {
        var holder = document.createElement('div');
        holder.className = 'tb-number';
        var range = document.createElement('input');
        range.type = 'range';
        range.className = 'ts-range';
        range.tabIndex = -1;
        range.setAttribute('aria-hidden', 'true');
        range.min = field.min; range.max = field.max; range.step = field.step || 1;
        range.disabled = !editable;
        function follow() {
            range.value = input.value === '' ? field.min : input.value;
            range.style.setProperty('--at', ((range.value - field.min) / (field.max - field.min)) * 100 + '%');
        }
        range.addEventListener('input', function () { input.value = range.value; input.dispatchEvent(new Event('input', {bubbles: true})); });
        input.addEventListener('input', follow);
        input.addEventListener('change', function () {
            if (input.value === '') return;
            var within = Math.min(Math.max(Number(input.value), field.min), field.max);
            if (within === Number(input.value)) return;
            input.value = within;
            follow();
            setStatus(words["allowed_values_are_between"] + ' ' + field.min + ' – ' + field.max, 'error');
        });
        follow();
        holder.append(range, input);
        return holder;
    }

    /** Words with a little shape: bold, italic, a heading, a list, a link. What is written here is read again and cleaned by the server. */
    function buildRichField(field, key, value, optional) {
        var holder = document.createElement('div');
        holder.className = 'tb-rich';
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.dataset.key = key;
        if (optional) hidden.dataset.optional = '1';
        hidden.value = value === undefined || value === null ? (optional ? '' : field.default || '') : value;
        var paper = document.createElement('div');
        paper.className = 'tb-rich__paper';
        paper.contentEditable = editable ? 'true' : 'false';
        paper.setAttribute('role', 'textbox');
        paper.setAttribute('aria-multiline', 'true');
        paper.setAttribute('aria-label', field.label || key);
        paper.dir = 'auto';
        paper.innerHTML = hidden.value;
        var bar = document.createElement('div');
        bar.className = 'tb-rich__bar';
        function keep() { hidden.value = paper.textContent.trim() === '' ? '' : paper.innerHTML; scheduleAutosave(); }
        [['bold', 'B', words["bold"]], ['italic', 'I', words["italic"]], ['h3', 'H', words["heading"]], ['insertUnorderedList', '•', words["list"]], ['createLink', '🔗', words["link"]], ['removeFormat', '×', words["clear_formatting"]]].forEach(function (tool) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = tool[1];
            button.title = tool[2];
            button.setAttribute('aria-label', tool[2]);
            button.disabled = !editable;
            button.addEventListener('mousedown', function (event) { event.preventDefault(); });
            button.addEventListener('click', function () {
                paper.focus();
                if (tool[0] === 'h3') document.execCommand('formatBlock', false, '<h3>');
                else if (tool[0] === 'createLink') {
                    var selection = getSelection();
                    var range = selection.rangeCount ? selection.getRangeAt(0).cloneRange() : null;
                    ask({title: words["link"], input: {label: T.linkAddress}, buttons: [{value: null, label: words["cancel"]}, {value: 'ok', label: words["link"], primary: true}]}).then(function (answer) {
                        paper.focus();
                        if (range) { selection.removeAllRanges(); selection.addRange(range); }
                        if (answer.value && /^(https?:|mailto:|tel:|\/)/i.test(answer.text)) document.execCommand('createLink', false, answer.text);
                        keep();
                    });
                } else document.execCommand(tool[0]);
                keep();
            });
            bar.append(button);
        });
        paper.addEventListener('input', keep);
        paper.addEventListener('paste', function (event) {
            event.preventDefault();
            document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
        });
        holder.append(hidden, bar, paper);
        return holder;
    }

    /** The markets a section is shown in. None ticked is all of them. */
    function buildMarketsField(field, key, value) {
        var holder = document.createElement('div');
        holder.className = 'tb-markets';
        holder.setAttribute('role', 'group');
        holder.setAttribute('aria-label', field.label || key);
        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.dataset.key = key;
        hidden.dataset.optional = '1';
        hidden.value = value || '';
        holder.append(hidden);
        field.options.forEach(function (market) {
            var label = document.createElement('label');
            var box = document.createElement('input');
            box.type = 'checkbox';
            box.value = market;
            box.checked = hidden.value.split(',').indexOf(market) !== -1;
            box.disabled = !editable;
            box.addEventListener('change', function () {
                hidden.value = Array.prototype.map.call(holder.querySelectorAll('input:checked'), function (ticked) { return ticked.value; }).join(',');
                scheduleAutosave();
            });
            label.append(box, document.createTextNode(DATA.markets[market] || market));
            holder.append(label);
        });
        return holder;
    }

    /** The picture of one field for the app, a phone, the dark palette or one market: closed until somebody needs it, and it says how many are set. */
    function buildVersions(field, key, settings) {
        var holder = document.createElement('details');
        holder.className = 'tb-versions';
        var names = [['mobile', words["for_a_phone"]], ['app', words["for_the_app"]], ['dark', words["for_dark_mode"]]]
            .concat(Object.keys(field.markets || {}).map(function (market) { return ['market_' + market, field.markets[market]]; }));
        var set = names.filter(function (name) { return settings[key + '_' + name[0]]; }).length;
        var title = document.createElement('summary');
        title.textContent = words["other_versions_of_this_picture"] + (set ? ' (' + set + ')' : '');
        holder.append(title);
        holder.open = set > 0;
        names.forEach(function (name) {
            var label = document.createElement('label');
            label.textContent = name[1];
            var picture = buildImageField(Object.assign({}, field, {default: null}), key + '_' + name[0], settings[key + '_' + name[0]]);
            picture.querySelector('[data-key]').dataset.optional = '1';
            var line = document.createElement('div');
            line.append(label, picture, guideFor(key + '_' + name[0], key));
            holder.append(line);
            nameTheField(label);
        });
        return holder;
    }

    /**
     * Resource picker: choose the actual records a section shows — this category, that
     * brand, these products, that flash deal — by name, with search.
     *
     * The value written to the settings is an id, or a comma-separated list of ids for a
     * multi-picker, where the order is the merchant's own pick order.
     */
    /**
     * Search one catalogue and offer what comes back.
     *
     * Shared by the resource picker and the destination picker: both ask the same endpoint
     * the same way, and a second copy of "how do we find a category" is how the two end up
     * searching differently.
     */
    function searchResources(resource, term, results, onPick) {
        if (!resource) { results.hidden = true; return; }

        // An answer that comes after the field was left, or after a newer question, would open the list over the fields below it.
        var field = results.previousElementSibling;
        var asked = results.dataset.asked = String(Number(results.dataset.asked || 0) + 1);
        var late = function () { return results.dataset.asked !== asked || document.activeElement !== field; };

        fetch(withQuery(root.dataset.urlResources, {resource: resource, channel: root.dataset.channel || '', q: term || ''}), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (response) { return response.json(); })
            .then(function (body) {
                if (late()) return;
                results.innerHTML = '';
                var options = (body && body.options) || [];
                if (!options.length) {
                    results.innerHTML = '<p class="tb-hint m-0">' + T.noMatches + '</p>';
                }
                options.forEach(function (option) {
                    var row = document.createElement('button');
                    row.type = 'button';
                    row.dataset.value = option.value;
                    row.textContent = option.label;
                    row.addEventListener('click', function () { onPick(option); });
                    results.appendChild(row);
                });
                results.hidden = false;
            })
            .catch(function () { results.hidden = true; });
    }

    /**
     * Where a link goes, chosen rather than typed.
     *
     * The stored value is still the storefront URL every renderer already reads — this only
     * changes who writes it. A merchant picks "this category" and the server composes the
     * address; the address bar, the trailing slash and the query parameter nobody can
     * remember stop being part of the job.
     */
    function buildLinkField(field, key, value, links) {
        var wrapper = document.createElement('div');
        wrapper.className = 'tb-link';

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.dataset.key = key;
        hidden.value = (value === null || value === undefined) ? '' : String(value);

        var kinds = (links && links.kinds) || [];
        var current = (links && links.current && links.current[key]) || {kind: 'none', reference: null, label: null};
        var state = {kind: current.kind, reference: current.reference, label: current.label};

        var kindSelect = document.createElement('select');
        kindSelect.className = 'tb-input';
        kindSelect.disabled = !editable;
        kinds.forEach(function (kind) {
            var option = document.createElement('option');
            option.value = kind.value;
            option.textContent = kind.label;
            if (kind.value === state.kind) option.selected = true;
            kindSelect.appendChild(option);
        });

        // The subject picker: one record, searched for by name.
        var subject = document.createElement('div');
        subject.className = 'tb-picker';
        var chosen = document.createElement('div');
        chosen.className = 'tb-picker__chips';
        var search = document.createElement('input');
        search.type = 'search';
        search.className = 'tb-input';
        search.placeholder = T.searchToPick;
        search.disabled = !editable;
        var results = document.createElement('div');
        results.className = 'tb-picker__results';
        results.hidden = true;
        subject.appendChild(chosen);
        subject.appendChild(search);
        subject.appendChild(results);

        var collectionSelect = document.createElement('select');
        collectionSelect.className = 'tb-input';
        collectionSelect.disabled = !editable;
        ((links && links.collections) || []).forEach(function (collection) {
            var option = document.createElement('option');
            option.value = collection.value;
            option.textContent = collection.label;
            if (state.kind === 'collection' && collection.value === state.reference) option.selected = true;
            collectionSelect.appendChild(option);
        });

        var freeText = document.createElement('input');
        freeText.type = 'text';
        freeText.className = 'tb-input';
        freeText.disabled = !editable;
        if (state.kind === 'search' || state.kind === 'url') {
            freeText.value = state.reference || '';
        }

        var preview = document.createElement('p');
        preview.className = 'tb-hint mb-0';

        function kindOf(value) {
            for (var i = 0; i < kinds.length; i++) {
                if (kinds[i].value === value) return kinds[i];
            }
            return null;
        }

        function paint() {
            var kind = kindOf(state.kind);
            var wantsSubject = !!(kind && kind.resource);

            subject.hidden = !wantsSubject;
            collectionSelect.hidden = state.kind !== 'collection';
            freeText.hidden = state.kind !== 'search' && state.kind !== 'url';
            freeText.placeholder = state.kind === 'search' ? T.linkSearchTerm : T.linkAddress;

            chosen.innerHTML = '';
            if (wantsSubject) {
                var chip = document.createElement('span');
                chip.className = state.reference ? 'tb-picker__chip' : 'tb-hint';
                chip.textContent = state.reference ? (state.label || ('#' + state.reference)) : T.nothingPicked;
                chosen.appendChild(chip);
            }

            var refused = state.kind === 'url' && state.reference && !hidden.value;
            preview.textContent = refused ? words["this_is_no_address_a_link_can_lead_to"] : hidden.value || '';
        }

        /** Ask the server for the address this choice means, and store that. */
        function compose() {
            post(root.dataset.urlLinkCompose, {kind: state.kind, reference: state.reference})
                .then(function (result) {
                    hidden.value = (result.ok && result.body && result.body.url) || '';
                    paint();
                    scheduleAutosave();
                });
        }

        kindSelect.addEventListener('change', function () {
            state.kind = kindSelect.value;
            // Each kind names its subject differently, so the previous one cannot carry over.
            state.reference = state.kind === 'collection' ? collectionSelect.value : null;
            state.label = null;
            if (state.kind === 'search' || state.kind === 'url') state.reference = freeText.value;
            paint();
            compose();
        });

        collectionSelect.addEventListener('change', function () {
            state.reference = collectionSelect.value;
            compose();
        });

        var textTimer = null;
        freeText.addEventListener('input', function () {
            state.reference = freeText.value;
            clearTimeout(textTimer);
            textTimer = setTimeout(compose, 300);
        });

        var searchTimer = null;
        function runSearch() {
            var kind = kindOf(state.kind);
            searchResources(kind && kind.resource, search.value, results, function (option) {
                state.reference = option.value;
                state.label = option.label;
                search.value = '';
                results.hidden = true;
                paint();
                compose();
            });
        }
        search.addEventListener('focus', runSearch);
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 220);
        });
        search.addEventListener('blur', function () {
            setTimeout(function () { if (document.activeElement !== search) results.hidden = true; }, 180);
        });

        wrapper.appendChild(hidden);
        wrapper.appendChild(kindSelect);
        wrapper.appendChild(subject);
        wrapper.appendChild(collectionSelect);
        wrapper.appendChild(freeText);
        wrapper.appendChild(preview);
        paint();

        return wrapper;
    }

    function buildResourceField(field, key, value, settings) {
        var wrapper = document.createElement('div');
        wrapper.className = 'tb-picker';

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.dataset.key = key;
        hidden.value = (value === null || value === undefined) ? '' : String(value);

        // Which catalogue to search: fixed by the field, or taken from a sibling field
        // (the product slider's "source" decides between categories and brands).
        function resourceName() {
            if (field.resource) return field.resource;
            return valueOf(inspector, field.resource_from);
        }

        var chips = document.createElement('div');
        chips.className = 'tb-picker__chips';

        var search = document.createElement('input');
        search.type = 'search';
        search.className = 'tb-input';
        search.placeholder = T.searchToPick;
        search.disabled = !editable;

        var results = document.createElement('div');
        results.className = 'tb-picker__results';
        results.hidden = true;

        function ids() {
            return hidden.value.split(',').filter(Boolean);
        }
        function writeIds(list) {
            hidden.value = list.join(',');
            hidden.dispatchEvent(new Event('change', {bubbles: true}));
            scheduleAutosave();
        }

        function paintChips(labels) {
            chips.innerHTML = '';
            ids().forEach(function (id) {
                var chip = document.createElement('span');
                chip.className = 'tb-picker__chip';
                chip.textContent = labels[id] || ('#' + id);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.innerHTML = '&times;';
                remove.disabled = !editable;
                remove.addEventListener('click', function () {
                    writeIds(ids().filter(function (other) { return other !== id; }));
                    refreshChips();
                });

                chip.appendChild(remove);
                chips.appendChild(chip);
            });
            if (!ids().length) {
                var empty = document.createElement('span');
                empty.className = 'tb-hint';
                // Shops and categories left empty are all shown; products have to be picked.
                empty.textContent = field.multiple && field.resource !== 'product' && !field.only_picked ? T.nothingPickedAll : T.nothingPicked;
                chips.appendChild(empty);
            }
        }

        // Names for what is already saved, so the inspector never shows bare ids.
        function refreshChips() {
            if (!ids().length) return paintChips({});
            fetch(withQuery(root.dataset.urlResourceLabels, {resource: resourceName(), ids: ids().join(',')}), {headers: {'X-Requested-With': 'XMLHttpRequest'}})
                .then(function (response) { return response.json(); })
                .then(function (body) {
                    var labels = {};
                    ((body && body.options) || []).forEach(function (option) { labels[String(option.value)] = option.label; });
                    paintChips(labels);
                })
                .catch(function () { paintChips({}); });
        }

        function pick(option) {
            var list = field.multiple ? ids() : [];
            if (list.indexOf(String(option.value)) === -1) list.push(String(option.value));
            writeIds(list);
            search.value = '';
            results.hidden = true;
            refreshChips();
        }

        var searchTimer = null;
        function runSearch() {
            searchResources(resourceName(), search.value, results, pick);
        }

        search.addEventListener('focus', runSearch);
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(runSearch, 220);
        });
        search.addEventListener('blur', function () {
            // Let a click on a result land before the list disappears.
            setTimeout(function () { if (document.activeElement !== search) results.hidden = true; }, 180);
        });

        wrapper.appendChild(hidden);
        wrapper.appendChild(chips);
        wrapper.appendChild(search);
        wrapper.appendChild(results);
        refreshChips();

        return wrapper;
    }

    /* What fits each picture of the open form: worked out by the server from the component and the settings the form holds now, so it follows every change of them. */
    var guides = {};
    var guidesOf = null;
    var guidesTimer = null;
    var guidesAsked = 0;

    /** The place of one guide; `base` is the picture whose guide it takes where the server has none of its own for it, as for the dark palette or one market. */
    function guideFor(key, base) {
        var place = document.createElement('div');
        place.className = 'tb-guide';
        place.dataset.guideOf = key;
        place.dataset.guideBase = base;
        return place;
    }

    function pictureOf(place) { return inspector.querySelector('[data-key="' + place.dataset.guideOf + '"]'); }

    function guideBeside(target) {
        var place = inspector.querySelector('[data-guide-of="' + target.dataset.key + '"]');
        return place && place.firstElementChild;
    }

    function judgePicture(place) {
        var guide = place.firstElementChild;
        var picture = pictureOf(place);
        if (guide && picture && window.mediaGuide) window.mediaGuide.address(guide, picture.value);
    }

    function writeGuides() {
        inspector.querySelectorAll('.tb-guide').forEach(function (place) {
            var html = guides[place.dataset.guideOf] || guides[place.dataset.guideBase] || '';
            if (place.written === html) return;
            var opened = place.querySelector('details');
            place.written = html;
            var wasOpen = opened && opened.open;
            place.innerHTML = html;
            if (wasOpen && place.querySelector('details')) place.querySelector('details').open = true;
            judgePicture(place);
        });
    }

    function askForGuides(wait) {
        clearTimeout(guidesTimer);
        if (!inspector.querySelector('.tb-guide')) return;
        var form = [state.sectionId, state.blockId].join('/');
        if (guidesOf !== form) { guides = {}; guidesOf = form; }
        writeGuides();
        guidesTimer = setTimeout(function () {
            var mine = ++guidesAsked;
            var held = Object.assign({}, state.blockId ? state.blockSettings : state.settings, collectSettings());
            var asked = {version_id: root.dataset.version, type: state.sectionType, section: state.blockId ? state.settings : held};
            if (state.blockId) Object.assign(asked, {block_type: state.blockType, block: held});
            fetch(DATA.urls.pictures, {method: 'POST', headers: headers(), body: JSON.stringify(asked)}).then(function (answer) { return answer.ok ? answer.json() : null; }).then(function (answer) {
                if (!answer || mine !== guidesAsked || guidesOf !== [state.sectionId, state.blockId].join('/')) return;
                guides = answer.guides;
                writeGuides();
            }, function () {});   // the form works without them, and the next change asks again
        }, wait === undefined ? 200 : wait);
    }

    /** The guide's preview is cut around the point that was chosen, as the screens cut it. */
    function showFocusInGuides() {
        var focus = inspector.querySelector('.tb-focal:not([data-on="section"]) [data-key]');
        inspector.style.setProperty('--mg-focus', focus && focus.value ? focus.value.split(',').map(function (part) { return part + '%'; }).join(' ') : '50% 50%');
    }

    /** Image field: preview + upload + library + clear, all writing to one hidden text input. */
    function buildImageField(field, key, value) {
        var wrapper = document.createElement('div');
        wrapper.className = 'tb-image';

        var preview = document.createElement('div');
        preview.className = 'tb-image__preview';

        var hidden = document.createElement('input');
        hidden.type = 'text';
        hidden.className = 'tb-input';
        hidden.dataset.key = key;
        hidden.placeholder = 'https://…';
        hidden.value = (value === null || value === undefined) ? (field.default || '') : value;
        hidden.disabled = !editable;
        hidden.addEventListener('input', function () { paint(); scheduleAutosave(); });

        var demo = document.createElement('p');
        demo.className = 'ts-demo ts-demo--field';
        demo.textContent = words["demonstration_picture"] + ': ' + words["replace_it_with_your_own_before_you_open"];

        function paint() {
            preview.innerHTML = '';
            demo.hidden = !hidden.value || !window.studioMedia || !window.studioMedia.isDemo(hidden.value);
            if (hidden.value) {
                var image = document.createElement('img');
                image.src = hidden.value;
                image.alt = '';
                preview.appendChild(image);
            } else {
                preview.innerHTML = mark('image');
            }
            hidden.dispatchEvent(new CustomEvent('tb:picture', {bubbles: true}));
        }

        var side = document.createElement('div');
        side.className = 'tb-image__side';
        side.appendChild(hidden);

        var actions = document.createElement('div');
        actions.className = 'tb-image__actions';

        [[T.upload, function () { pickFile(hidden, paint); }],
         [T.library, function () { openLibrary(hidden, paint); }],
         [T.clear, function () { hidden.value = ''; paint(); scheduleAutosave(); }]
        ].forEach(function (definition) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = definition[0];
            button.disabled = !editable;
            button.addEventListener('click', definition[1]);
            actions.appendChild(button);
        });

        side.appendChild(actions);
        side.appendChild(demo);
        wrapper.appendChild(preview);
        wrapper.appendChild(side);
        paint();

        return wrapper;
    }

    /** Film field: the film itself, small, with upload, library and clear beside the address it is stored as. */
    function buildFilmField(field, key, value) {
        var wrapper = document.createElement('div');
        wrapper.className = 'tb-image tb-film';
        var preview = document.createElement('div');
        preview.className = 'tb-image__preview';

        var address = document.createElement('input');
        address.type = 'text';
        address.className = 'tb-input';
        address.dir = 'ltr';
        address.dataset.key = key;
        address.placeholder = 'https://….mp4';
        address.value = value || field.default || '';
        address.disabled = !editable;
        address.addEventListener('input', function () { paint(); scheduleAutosave(); });

        function paint() {
            preview.replaceChildren();
            if (address.value) {
                var film = document.createElement('video');
                film.muted = true;
                film.preload = 'metadata';
                film.tabIndex = -1;
                film.setAttribute('aria-hidden', 'true');
                film.src = address.value;
                preview.append(film);
            } else {
                preview.innerHTML = mark('play');
            }
            address.dispatchEvent(new CustomEvent('tb:picture', {bubbles: true}));
        }

        var actions = document.createElement('div');
        actions.className = 'tb-image__actions';
        [[T.upload, function () { window.studioMedia.upload(wearPicture.bind(null, address, paint), 'film'); }],
         [T.library, function () { window.studioMedia.open(wearPicture.bind(null, address, paint), address.value, guideBeside(address), 'film'); }],
         [T.clear, function () { address.value = ''; paint(); scheduleAutosave(); }]
        ].forEach(function (definition) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = definition[0];
            button.disabled = !editable;
            button.addEventListener('click', definition[1]);
            actions.append(button);
        });

        var side = document.createElement('div');
        side.className = 'tb-image__side';
        side.append(address, actions);
        wrapper.append(preview, side);
        paint();

        return wrapper;
    }

    /** The part of a picture that stays in view when a screen crops it: a dot over the picture itself, dragged or moved with the arrow keys, kept as "x,y" in hundredths. */
    function buildFocalField(field, key, value) {
        var wrapper = document.createElement('div');
        wrapper.className = 'tb-focal';
        if (field.image_from) wrapper.dataset.on = field.image_from;

        var hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.dataset.key = key;
        hidden.dataset.optional = '1';
        hidden.value = value || '';

        var stage = document.createElement('div');
        stage.className = 'tb-focal__stage';
        stage.dir = 'ltr';
        var picture = document.createElement('img');
        picture.alt = '';
        picture.draggable = false;
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'tb-focal__dot';
        dot.disabled = !editable;
        dot.setAttribute('aria-label', field.label || key);
        stage.append(picture, dot);

        function point() {
            var parts = hidden.value.split(',').map(Number);
            return parts.length === 2 && parts.every(isFinite) ? parts : [50, 50];
        }

        function paint() {
            var at = point();
            dot.style.left = at[0] + '%';
            dot.style.top = at[1] + '%';
            dot.setAttribute('aria-description', at.join(', '));
            hidden.dispatchEvent(new CustomEvent('tb:focus', {bubbles: true}));
        }

        function move(x, y) {
            var within = function (number) { return Math.max(0, Math.min(100, Math.round(number))); };
            hidden.value = within(x) + ',' + within(y);
            paint();
            scheduleAutosave();
        }

        function follow(event) {
            var box = stage.getBoundingClientRect();
            move((event.clientX - box.left) / box.width * 100, (event.clientY - box.top) / box.height * 100);
        }

        stage.addEventListener('pointerdown', function (event) {
            if (!editable) return;
            event.preventDefault();
            stage.setPointerCapture(event.pointerId);
            dot.focus();
            follow(event);
        });
        stage.addEventListener('pointermove', function (event) {
            if (stage.hasPointerCapture(event.pointerId)) follow(event);
        });
        dot.addEventListener('keydown', function (event) {
            var step = {ArrowLeft: [-2, 0], ArrowRight: [2, 0], ArrowUp: [0, -2], ArrowDown: [0, 2]}[event.key];
            if (!step) return;
            event.preventDefault();
            var at = point();
            move(at[0] + step[0], at[1] + step[1]);
        });

        var middle = document.createElement('button');
        middle.type = 'button';
        middle.className = 'tb-focal__reset';
        middle.textContent = T.backToTheMiddle;
        middle.disabled = !editable;
        middle.addEventListener('click', function () { hidden.value = ''; paint(); scheduleAutosave(); });

        wrapper.append(hidden, stage, middle);
        paint();

        // The picture it is laid over is the one chosen in the same form, whenever it changes there.
        wrapper.showPicture = function (address) {
            picture.hidden = !address;
            if (address && picture.getAttribute('src') !== address) picture.src = address;
        };
        wrapper.showPicture('');

        return wrapper;
    }

    /** What the section draws now: the picture of its first card, or of the banner it is linked to. */
    function pictureInThePreview() {
        try {
            var drawn = frame.contentDocument.querySelector('[data-tb-section="' + state.sectionId + '"] img');
            return drawn ? drawn.currentSrc || drawn.src : '';
        } catch (foreign) {
            return '';
        }
    }

    function showFocalPictures(host, schema) {
        host.querySelectorAll('.tb-focal').forEach(function (wrapper) {
            var field = schema[wrapper.querySelector('[data-key]').dataset.key] || {};
            var source = field.image_key && host.querySelector('[data-key="' + field.image_key + '"]');
            var ofTheSection = field.image_from === 'section' && (state.settings.image || '');
            wrapper.showPicture((source && source.value) || ofTheSection || pictureInThePreview());
        });
    }

    var namedFields = 0;
    function nameTheField(label) {
        var field = label.parentElement.querySelector('input:not([type="hidden"]), select, textarea');
        if (!field || field.type === 'range') field = label.parentElement.querySelector('.tb-number input[type="number"]');
        if (!field) return;
        field.id = field.id || 'tb-field-' + (++namedFields);
        label.htmlFor = field.id;
    }

    function renderFields(host, schema, settings, keys, links) {
        keys.forEach(function (key) {
            var field = schema[key];
            if (!field) return;

            var wrapper = document.createElement('div');
            wrapper.className = 'tb-field';
            wrapper.dataset.field = key;

            var label = document.createElement('label');
            label.textContent = (field.label || key).replace(/_/g, ' ');
            wrapper.appendChild(label);

            if (field.type === 'image') {
                wrapper.append(buildImageField(field, key, settings[key]), guideFor(key, key));
            } else if (field.type === 'video') {
                wrapper.append(buildFilmField(field, key, settings[key]), guideFor(key, key));
            } else if (field.type === 'focal') {
                wrapper.appendChild(buildFocalField(field, key, settings[key]));
            } else if (field.type === 'resource') {
                wrapper.appendChild(buildResourceField(field, key, settings[key], settings));
            } else if (field.type === 'link') {
                wrapper.appendChild(buildLinkField(field, key, settings[key], links));
            } else if (field.type === 'richtext') {
                wrapper.appendChild(buildRichField(field, key, settings[key]));
            } else if (field.type === 'markets') {
                wrapper.appendChild(buildMarketsField(field, key, settings[key]));
            } else {
                wrapper.appendChild(buildInput(field, key, settings[key]));
            }
            markOwn(wrapper, field, key, settings);

            // A field that only makes sense for one choice of another field (pick products
            // only when the source is "manual") hides itself until that choice is made.
            if (field.depends_on) {
                wrapper.dataset.dependsOn = JSON.stringify(field.depends_on);
            }

            [field.hint, field.website_only && words["website_only"] + ': ' + field.website_only].filter(Boolean).forEach(function (note) {
                var fieldHint = document.createElement('p');
                fieldHint.className = 'tb-hint mb-0';
                fieldHint.textContent = note;
                wrapper.appendChild(fieldHint);
            });

            if (field.type === 'banner' && field.manage_url) {
                var manage = document.createElement('a');
                manage.href = field.manage_url;
                manage.target = '_blank';
                manage.rel = 'noopener';
                manage.className = 'tb-hint';
                manage.textContent = T.manageBanners;
                wrapper.appendChild(manage);
            }

            if (field.versions) wrapper.appendChild(buildVersions(field, key, settings));

            if (field.responsive) {
                var group = document.createElement('div');
                group.className = 'tb-sub';
                [['tablet', words["tablet"]], ['mobile', words["mobile"]], ['app', words["in_the_app"]]].slice(0, state.component && !state.component.app ? 2 : 3).forEach(function (breakpoint) {
                    var column = document.createElement('div');
                    var subLabel = document.createElement('label');
                    subLabel.textContent = breakpoint[1];
                    column.appendChild(subLabel);

                    var responsiveKey = key + '_' + breakpoint[0];
                    // No default on an override: blank means "inherit the base value".
                    var responsiveField = Object.assign({}, field, {default: null});
                    var input = buildInput(responsiveField, responsiveKey, settings[responsiveKey], true);
                    input.dataset.optional = '1';
                    column.appendChild(input);
                    nameTheField(subLabel);
                    group.appendChild(column);
                });
                wrapper.appendChild(group);
            }

            // Per-language text, the way per-breakpoint values already work: one optional
            // input per extra live language, blank meaning "use the base text". Only for
            // fields that carry language at all — a phone number is the same in every one.
            if ((field.type === 'text' || field.type === 'textarea' || field.type === 'richtext')
                    && !field.plain && LOCALE_OVERRIDES.length) {
                var localeGroup = document.createElement('div');
                localeGroup.className = 'tb-sub';
                LOCALE_OVERRIDES.forEach(function (language) {
                    var column = document.createElement('div');
                    var subLabel = document.createElement('label');
                    subLabel.textContent = language.name;
                    column.appendChild(subLabel);

                    var localeKey = key + '_' + language.code;
                    var localeField = Object.assign({}, field, {default: null});
                    var input = field.type === 'richtext'
                        ? buildRichField(localeField, localeKey, settings[localeKey], true)
                        : buildInput(localeField, localeKey, settings[localeKey], true);
                    input.dataset.optional = '1';
                    column.appendChild(input);
                    nameTheField(subLabel);
                    localeGroup.appendChild(column);
                });
                wrapper.appendChild(localeGroup);
            }

            nameTheField(label);
            host.appendChild(wrapper);
        });

        applyDependencies(host);
        showFocalPictures(host, schema);
        host.focalSchema = schema;
        if (!host.dataset.dependencyBound) {
            host.dataset.dependencyBound = '1';
            host.addEventListener('change', function () { applyDependencies(host); });
            host.addEventListener('tb:picture', function (event) {
                showFocalPictures(host, host.focalSchema || {});
                applyDependencies(host);
                var place = host.querySelector('[data-guide-of="' + event.target.dataset.key + '"]');
                if (place) judgePicture(place);
                askForGuides();
            });
            ['input', 'change'].forEach(function (name) { host.addEventListener(name, function () { askForGuides(); }); });
            host.addEventListener('tb:focus', showFocusInGuides);
        }
        showFocusInGuides();
        askForGuides(0);
    }

    /** What a setting holds now: in this form if it is drawn here, else as it was read. */
    function valueOf(host, key) {
        var element = host.querySelector('[data-key="' + key + '"]');
        if (element) return element.type === 'checkbox' ? element.checked : element.value;
        var held = (state.blockId ? state.blockSettings : state.settings)[key];
        return held === null || held === undefined ? '' : held;
    }

    /** Says that a setting is this section's own and not what the component starts with, and takes it back to that. */
    function markOwn(wrapper, field, key, settings) {
        var beside = Object.keys(settings).some(function (name) {
            return name.indexOf(key + '_') === 0 && !state.schema[name] && !(state.blockSchema || {})[name] && settings[name] !== null && settings[name] !== '';
        });
        var value = settings[key];
        var standard = field.default === undefined ? null : field.default;
        var same = String(value === undefined || value === null ? '' : value) === String(standard === null ? '' : standard);
        wrapper.classList.toggle('is-own', !same || beside);
        if (!editable || (same && !beside)) return;
        var back = document.createElement('button');
        back.type = 'button';
        back.className = 'ts-back';
        back.textContent = '↺';
        back.title = T.backToDefault;
        back.setAttribute('aria-label', T.backToDefault + ': ' + (field.label || key));
        back.addEventListener('click', function () {
            keepForm();
            var held = state.blockId ? state.blockSettings : state.settings;
            Object.keys(held).forEach(function (name) {
                if (name !== key && name.indexOf(key + '_') === 0 && !state.schema[name] && !(state.blockSchema || {})[name]) held[name] = null;
            });
            held[key] = standard;
            renderInspector();
            scheduleAutosave(true);
        });
        wrapper.insertBefore(back, wrapper.children[1]);
    }

    /** Show a dependent field only while its driver holds one of the values it needs. */
    function applyDependencies(host) {
        host.querySelectorAll('[data-depends-on]').forEach(function (wrapper) {
            var rules = JSON.parse(wrapper.dataset.dependsOn);
            var visible = Object.keys(rules).every(function (driverKey) {
                return rules[driverKey].map(String).indexOf(String(valueOf(host, driverKey))) !== -1;
            });
            wrapper.hidden = !visible;
        });
    }

    /** The banner this form was opened with. Undefined, and so not sent, where the block has no such field. */
    function linkedBannerOfTheForm() {
        var picker = inspector.querySelector('[data-key="banner_id"]');
        return picker ? picker.dataset.linked : undefined;
    }

    function collectSettings() {
        var out = {};
        inspector.querySelectorAll('[data-key]').forEach(function (element) {
            if (element.dataset.unset === '1') return;
            var value = element.type === 'checkbox' ? element.checked : element.value;
            // A cleared override is a DELETION and must travel as one: skipping it made
            // the merge below resurrect the old value forever.
            if (element.dataset.optional === '1' && value === '') value = null;
            out[element.dataset.key] = value;
        });
        return out;
    }

    /** The FULL settings bag: what this tab shows, over what the section already holds.

        collectSettings() can only see the ACTIVE tab's inputs. Sending it alone made a
        save from the Design tab reset every Content field to its default — the exact
        "settings merged/duplicated" a merchant experiences as lost work. state.settings
        is the complete truth the server sent; the visible tab's edits lay over it. */
    function fullSettings() {
        var merged = Object.assign({}, state.settings, collectSettings());
        Object.keys(merged).forEach(function (key) {
            if (merged[key] === null) delete merged[key];
        });
        state.settings = merged;
        return merged;
    }

    /** Takes what the form shows into what is held, so another tab, a search or a reset draws from it and not from what was last read. */
    function keepForm() {
        if (state.blockId) state.blockSettings = Object.assign({}, state.blockSettings, collectSettings());
        else fullSettings();
    }

    // ---------- inspector ----------------------------------------------------------
    var finder = document.getElementById('ts-find');
    finder.addEventListener('input', function () {
        if (state.blockId || !state.sectionId) return;
        keepForm();
        renderInspector();
    });

    function groupTitle(text) {
        var heading = document.createElement('div');
        heading.className = 'tb-group-title';
        heading.textContent = text;
        inspector.appendChild(heading);
    }

    function hint(text) {
        var line = document.createElement('p');
        line.className = 'tb-hint';
        line.textContent = text;
        inspector.appendChild(line);
    }

    /** Plays the section's own entrance again in the preview. */
    function motionPlayer() {
        if (!state.schema.section_motion) return;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'tb-icon-btn tb-icon-btn--primary ts-wide';
        button.textContent = words["play_the_motion_of_this_section"];
        button.addEventListener('click', function () { flushAutosave(); saving.then(function () { frame.dataset.play = state.sectionId; refreshPreview(); }); });
        inspector.appendChild(button);
    }

    /** What whoever is designing should know about this component: where it can be shown, what to look after and what it asks of a phone. */
    function renderComponentNotes() {
        var card = state.component;
        if (!card) return;
        groupTitle(words["about_this_component"]);
        hint(card.app ? (card.app > 1 ? words["reaches_apps_that_say_they_can_draw_it"] : words["reaches_the_website_and_every_app"]) : words["website_only"] + ': ' + card.app_reason);
        hint(card.performance);
        (card.accessibility || []).forEach(hint);
    }

    /* A field that is taken away says goodbye with a change nobody made. */
    var painting = false;
    function renderInspector() {
        painting = true;
        inspector.innerHTML = '';
        painting = false;
        tellContext();

        if (state.blockId) {
            renderBlockEditor();
            return;
        }

        tabsBar.hidden = false;
        finder.hidden = false;
        actionsBar.hidden = !state.sectionId;
        actionsBar.classList.toggle('is-locked', Boolean(structure.querySelector('.tb-item[data-id="' + state.sectionId + '"][data-locked="1"]')));
        inspectorTitle.textContent = state.sectionLabel || T.settings;

        // A data-driven section with nothing to draw renders nothing at all; say so here
        // rather than letting it look like a broken option.
        if (state.dataNote) {
            var dataNote = document.createElement('p');
            dataNote.className = 'tb-data-note';
            dataNote.textContent = state.dataNote;
            inspector.appendChild(dataNote);
        }

        var sought = finder.value.trim().toLowerCase();
        var inTab = Object.keys(state.schema).filter(function (key) {
            var field = state.schema[key];
            if (sought) return ((field.label || '') + ' ' + key + ' ' + (field.hint || '')).toLowerCase().replace(/_/g, ' ').indexOf(sought) !== -1;
            return (field.group || 'content') === state.tab;
        });

        if (!sought && state.tab === 'content') {
            var groups = state.fieldGroups || {};
            var drawers = ['content', 'source', 'action'].map(function (group) {
                return [group, (groups[group] || []).filter(function (key) { return inTab.indexOf(key) !== -1; })];
            }).filter(function (drawer) { return drawer[1].length; });
            drawers.forEach(function (drawer) {
                if (drawers.length > 1) groupTitle(T.groups[drawer[0]]);
                renderFields(inspector, state.schema, state.settings, drawer[1], state.links);
            });
            if (state.accepts.length) renderBlockList();
            if (!inTab.length && !state.accepts.length) hint(words["this_section_has_nothing_to_write"]);
        } else {
            if (state.tab === 'motion' && !sought) motionPlayer();
            renderFields(inspector, state.schema, state.settings, inTab, state.links);
            if (!inTab.length) hint(sought ? T.noMatches : words["this_section_does_not_move_by_itself"]);
            if (state.tab === 'visibility' && !sought && page !== 'header' && page !== 'footer') renderDeliveryForm();
        }
        if (!sought && state.tab === 'design') renderComponentNotes();

        if (!editable) {
            var note = document.createElement('p');
            note.className = 'tb-hint';
            note.textContent = T.readOnly;
            inspector.appendChild(note);
        }
    }

    function renderBlockList() {
        var title = document.createElement('div');
        title.className = 'tb-group-title';
        title.textContent = T.blocks;
        inspector.appendChild(title);

        var list = document.createElement('div');
        list.id = 'tb-block-list';
        inspector.appendChild(list);

        if (!state.blocks.length) {
            var empty = document.createElement('p');
            empty.className = 'tb-hint';
            empty.textContent = T.noBlocks;
            list.appendChild(empty);
        }

        var hasAreas = state.accepts.indexOf(AREA) !== -1;
        var area = {count: 0, isShown: true, last: null};
        state.blocks.forEach(function (block) {
            var opensAnArea = hasAreas && block.type === AREA;
            if (opensAnArea) {
                if (area.last) addersOfAnArea(list, area.last);
                area.isShown = block.is_visible;
            }
            if (opensAnArea || !area.count) area.count++;
            area.last = block.id;
            var row = document.createElement('div');
            row.className = 'tb-block' + (block.is_visible && area.isShown ? '' : ' is-hidden') + (opensAnArea ? ' is-area' : hasAreas ? ' is-in-an-area' : '');
            row.draggable = editable;
            row.dataset.id = block.id;
            row.dataset.type = block.type;
            var thumb = document.createElement('div');
            thumb.className = 'tb-block__thumb';
            if (opensAnArea) {
                thumb.innerHTML = mark('grid');
            } else if (block.image) {
                var image = document.createElement('img');
                image.src = block.image;
                image.alt = '';
                thumb.appendChild(image);
            } else {
                thumb.innerHTML = mark('image');
            }

            var label = document.createElement('span');
            label.className = 'tb-block__label';
            label.textContent = opensAnArea ? state.blockLabels[AREA] + ' ' + area.count : block.title || state.blockLabels[block.type] || block.label;
            label.tabIndex = 0;
            label.setAttribute('role', 'button');
            label.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openBlock(block.id); }
                var step = event.altKey && {ArrowUp: -1, ArrowDown: 1}[event.key];
                if (!step || !editable) return;
                event.preventDefault();
                var rows = Array.prototype.slice.call(list.querySelectorAll(opensAnArea ? '.tb-block.is-area' : '.tb-block'));
                var other = rows[rows.indexOf(row) + step];
                if (!other) return;
                putBeside(list, row, other, step > 0);
                saveBlockOrder(list).then(function () { var moved = inspector.querySelector('.tb-block[data-id="' + block.id + '"] .tb-block__label'); if (moved) moved.focus(); });
            });

            var eye = document.createElement('button');
            eye.type = 'button';
            eye.className = 'tb-item__eye';
            eye.title = T.showHide;
            eye.setAttribute('aria-label', T.showHide);
            eye.disabled = !editable;
            eye.innerHTML = mark(block.is_visible ? 'eye' : 'eye-off');
            eye.addEventListener('click', function (event) {
                event.stopPropagation();
                post(root.dataset.urlBlockToggle, {block_id: block.id, visible: !block.is_visible})
                    .then(notify).then(function (result) {
                        if (!result.ok) return;
                        state.blocks = result.body.blocks || [];
                        renderInspector();
                        refreshPreview();
                    });
            });

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'tb-item__eye';
            remove.title = T.remove;
            remove.setAttribute('aria-label', T.remove);
            remove.disabled = !editable;
            remove.innerHTML = mark('trash');
            remove.addEventListener('click', function (event) {
                event.stopPropagation();
                if (!confirm(T.confirm + (opensAnArea ? '\n' + words["what_stands_in_a_deleted_area_moves_to_the_area_before_it"] : ''))) return;
                post(root.dataset.urlBlockDelete, {block_id: block.id}).then(notify).then(function (result) {
                    if (!result.ok) return;
                    state.blocks = result.body.blocks || [];
                    renderInspector();
                    refreshPreview();
                });
            });

            row.appendChild(thumb);
            row.appendChild(label);
            row.appendChild(eye);
            row.appendChild(remove);
            row.addEventListener('click', function () { openBlock(block.id); });
            list.appendChild(row);
        });

        if (hasAreas && area.last) addersOfAnArea(list, area.last);

        if (editable) {
            enableBlockDragging(list);

            var adders = document.createElement('div');
            adders.className = 'tb-image__actions mt-2';
            state.accepts.forEach(function (type) {
                if (hasAreas && (type !== AREA || list.querySelectorAll('.is-area').length >= MOST_AREAS)) return;
                adders.appendChild(adderOf(type));
            });
            inspector.appendChild(adders);
        }
    }

    function adderOf(type, after) {
        var button = document.createElement('button');
        button.type = 'button';
        button.dataset.adds = type;
        button.textContent = '+ ' + (state.blockLabels[type] || type);
        button.addEventListener('click', function () { addBlock(type, after); });
        return button;
    }

    /** What can be put in one area of a container, under the last thing that stands in it. */
    function addersOfAnArea(list, after) {
        if (!editable) return;
        var holder = document.createElement('details');
        holder.className = 'tb-area-adds';
        var opener = document.createElement('summary');
        opener.textContent = '+ ' + words["add_to_this_area"];
        var adders = document.createElement('div');
        adders.className = 'tb-image__actions';
        state.accepts.forEach(function (type) { if (type !== AREA) adders.appendChild(adderOf(type, after)); });
        holder.append(opener, adders);
        list.appendChild(holder);
    }

    /** Puts a card before or behind another one. An area goes with everything in it, and stands beside the whole of another area. */
    function putBeside(list, row, other, isBehind) {
        var rows = Array.prototype.slice.call(list.querySelectorAll('.tb-block'));
        var areaFrom = function (first) {
            var next = rows.slice(rows.indexOf(first) + 1).filter(function (one) { return one.classList.contains('is-area'); })[0];
            return rows.slice(rows.indexOf(first), next ? rows.indexOf(next) : rows.length);
        };
        var moved = [row];
        if (row.classList.contains('is-area')) {
            moved = areaFrom(row);
            if (moved.indexOf(other) !== -1) return;
            var head = rows.slice(0, rows.indexOf(other) + 1).filter(function (one) { return one.classList.contains('is-area'); }).pop() || rows[0];
            other = isBehind ? areaFrom(head).pop() : head;
        }
        if (isBehind) other.after.apply(other, moved); else other.before.apply(other, moved);
    }

    function renderBlockEditor() {
        tabsBar.hidden = true;
        finder.hidden = true;
        actionsBar.hidden = true;
        inspectorTitle.textContent = state.blockLabels[state.blockType] || state.blockType;

        var back = document.createElement('button');
        back.type = 'button';
        back.className = 'tb-back';
        back.innerHTML = mark('chevron-start') + ' ' + T.backToSection;
        back.addEventListener('click', function () {
            flushAutosave();
            state.blockId = null;
            state.blockType = null;
            saving.then(function () { loadSection(state.sectionId, state.sectionType, false); });
        });
        inspector.appendChild(back);

        renderFields(inspector, state.blockSchema || {}, state.blockSettings || {},
                     Object.keys(state.blockSchema || {}), state.blockLinks);

        if (editable) {
            var actions = document.createElement('div');
            actions.className = 'tb-image__actions mt-2';

            var duplicate = document.createElement('button');
            duplicate.type = 'button';
            duplicate.textContent = words["duplicate"];
            duplicate.addEventListener('click', function () {
                post(root.dataset.urlBlockDuplicate, {block_id: state.blockId}).then(notify).then(function (result) {
                    if (!result.ok) return;
                    state.blocks = result.body.blocks || [];
                    state.blockId = null;
                    renderInspector();
                    refreshPreview();
                });
            });

            var remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = words["delete"];
            remove.addEventListener('click', function () {
                if (!confirm(T.confirm)) return;
                post(root.dataset.urlBlockDelete, {block_id: state.blockId}).then(notify).then(function (result) {
                    if (!result.ok) return;
                    state.blocks = result.body.blocks || [];
                    state.blockId = null;
                    renderInspector();
                    refreshPreview();
                });
            });

            actions.appendChild(duplicate);
            actions.appendChild(remove);
            inspector.appendChild(actions);
        }
    }

    function enableBlockDragging(list) {
        var dragged = null;
        list.addEventListener('dragstart', function (event) {
            dragged = event.target.closest('.tb-block');
            if (dragged) dragged.style.opacity = '.45';
        });
        list.addEventListener('dragend', function () {
            if (dragged) dragged.style.opacity = '';
            dragged = null;
        });
        list.addEventListener('dragover', function (event) { event.preventDefault(); });
        list.addEventListener('drop', function (event) {
            event.preventDefault();
            var target = event.target.closest('.tb-block');
            if (!dragged || !target || target === dragged) return;

            var rows = Array.prototype.slice.call(list.querySelectorAll('.tb-block'));
            putBeside(list, dragged, target, rows.indexOf(dragged) < rows.indexOf(target));

            saveBlockOrder(list);
        });
    }

    function saveBlockOrder(list) {
        var order = Array.prototype.map.call(list.querySelectorAll('.tb-block'), function (row) { return row.dataset.id; });
        return post(root.dataset.urlBlockReorder, {section_id: state.sectionId, order: order})
            .then(notify).then(function (result) {
                if (!result.ok) return;
                state.blocks = result.body.blocks || [];
                if (list.querySelector('.is-area')) renderInspector();
                window.themeBuilder.onSaved();
                refreshPreview();
            });
    }

    function addBlock(type, after) {
        post(root.dataset.urlBlockAdd, {section_id: state.sectionId, type: type, after: after || ''})
            .then(notify).then(function (result) {
                if (!result.ok) return;
                state.blocks = result.body.blocks || [];
                renderInspector();
                refreshPreview();
                if (result.body.id) openBlock(result.body.id);
            });
    }

    function openBlock(blockId) {
        flushAutosave();
        saving.then(function () { return getJson(withQuery(root.dataset.urlBlockSchema, {block_id: blockId})); }).then(function (data) {
            if (!data || data.status !== 'success') return;
            state.blockId = blockId;
            state.blockType = data.type;
            state.blockSchema = data.schema || {};
            state.blockSettings = data.settings || {};
            state.blockLinks = data.links || null;
            renderInspector();
        });
    }

    // ---------- sections ------------------------------------------------------------
    function selectSection(item, scrollPreview, findCard) {
        flushAutosave();
        finder.value = '';
        document.querySelectorAll('.tb-item').forEach(function (other) { other.setAttribute('aria-current', 'false'); });
        item.setAttribute('aria-current', 'true');
        state.sectionLabel = item.querySelector('.tb-item__label').textContent.trim();
        return saving.then(function () { return loadSection(item.dataset.id, item.dataset.type, scrollPreview !== false); }).then(function () {
            var card = findCard && state.accepts.length ? findCard(state.blocks) : null;
            if (card) openBlock(card.id);
        });
    }

    function loadSection(sectionId, sectionType, scrollPreview, again) {
        return getJson(withQuery(root.dataset.urlSchema, {type: sectionType, section_id: sectionId})).then(function (data) {
            if (!data || data.status !== 'success') return;
            // Something was typed while this was on its way: it is written first, and read back if it was to this section.
            if (state.dirty && !again) {
                flushAutosave();
                return saving.then(function () { return loadSection(sectionId, sectionType, scrollPreview, true); });
            }
            // It could not be written: what was typed stays in front of whoever typed it, and is sent with the next change.
            if (state.dirty) {
                document.querySelectorAll('.tb-item').forEach(function (item) { item.setAttribute('aria-current', String(item.dataset.id === String(state.sectionId))); });
                return;
            }
            state.blockId = null;
            state.component = data.component || null;
            state.sectionId = sectionId;
            state.sectionType = sectionType;
            state.schema = data.schema || {};
            state.settings = data.settings || {};
            state.contentKeys = data.contentKeys || [];
            state.fieldGroups = data.fieldGroups || {};
            state.styleKeys = data.styleKeys || [];
            state.accepts = data.accepts || [];
            state.blockLabels = data.blockLabels || {};
            state.blocks = data.blocks || [];
            state.dataNote = data.dataNote || null;
            state.delivery = data.delivery || null;
            // What each link field currently points at, read back by the server so the
            // control opens showing the choice that produced the stored URL.
            state.links = data.links || null;
            renderInspector();
            markSelectedInFrame(scrollPreview);
        });
    }

    // ---------- channel ------------------------------------------------------------
    // Not a second preview, a filter on the one that exists: the iframe cannot render the
    // app, but the list of what the app receives is knowable and is most of the answer.
    function filterChannel() {
            var channel = root.dataset.channel || 'web';
            structure.querySelectorAll('.tb-item').forEach(function (item) {
                var limited = (item.dataset.channels || '').split(',').filter(Boolean);
                var allowed = !limited.length || limited.indexOf(channel) !== -1;
                var drawable = channel !== 'customer_app' || item.dataset.appSafe === '1';

                item.classList.toggle('is-off-channel', !(allowed && drawable));
            });
    }

    // The channel is whatever the page was opened for; switching it reloads, because the
    // channel decides which pages exist and which sections may appear on them.
    filterChannel();

    // Looking through the app's eyes at a desktop-width frame is a mixed message; the phone
    // frame is what that channel actually is.
    // On a phone the shop is looked at as on a phone: a computer's width would be too small to read there.
    if ((root.dataset.channel === 'customer_app' || window.matchMedia('(max-width: 767px)').matches) && stage) {
        var phone = document.querySelector('.tb-seg button[data-device="mobile"]');
        if (phone) phone.click();
    }

    // ---------- publish -----------------------------------------------------------
    // The bar takes a second and a third row where many pages stand in it. What opens from it opens under it and never over its buttons.
    var bar = root.querySelector('.tb-bar');
    if (bar && window.ResizeObserver) {
        new ResizeObserver(function () { root.style.setProperty('--tb-bar-end', (bar.offsetTop + bar.offsetHeight) + 'px'); }).observe(bar);
    }

    (function () {
        var openBtn = document.getElementById('tb-publish');
        var panel = document.getElementById('tb-publish-panel');
        if (!openBtn || !panel) return;

        panel.addEventListener('click', function (event) { if (event.target.closest('#tb-publish-close')) panel.hidden = true; });

        openBtn.addEventListener('click', function () {
            // Whatever is being edited goes to the server before the dialog offers to
            // publish it: publishing a version that still holds an unsaved edit is exactly
            // the surprise this dialog exists to remove.
            flushAutosave();
            var phone = document.getElementById('tb-onphone-panel');
            if (phone) phone.hidden = true;
            panel.hidden = !panel.hidden;
            if (!panel.hidden) readAgain().then(sayWhatStandsInTheWay);
        });
    })();

    // ---------- see it on a real phone ------------------------------------------------
    // Minted on demand rather than on page load: the token expires, and one issued when
    // the builder opened would already be stale by the time a merchant asks for it.
    (function () {
        var openBtn = document.getElementById('tb-onphone');
        var panel = document.getElementById('tb-onphone-panel');
        if (!openBtn || !panel) return;

        var qr = document.getElementById('tb-onphone-qr');
        var urlBox = document.getElementById('tb-onphone-url');
        var note = document.getElementById('tb-onphone-note');

        document.getElementById('tb-onphone-close').addEventListener('click', function () {
            panel.hidden = true;
        });

        openBtn.addEventListener('click', function () {
            if (!panel.hidden) { panel.hidden = true; return; }

            var publish = document.getElementById('tb-publish-panel');
            if (publish) publish.hidden = true;

            qr.innerHTML = '';
            urlBox.value = '';
            note.textContent = '';
            panel.hidden = false;

            post(root.dataset.urlPreviewLink, {version_id: root.dataset.version})
                .then(notify)
                .then(function (result) {
                    if (!result.ok || !result.body || !result.body.url) return;

                    qr.innerHTML = result.body.qr || '';
                    urlBox.value = result.body.url;
                    note.textContent = T.previewExpires + ' '
                        + Math.round(result.body.expires_in / 60) + ' ' + T.previewMinutes;
                });
        });

        urlBox.addEventListener('focus', function () { urlBox.select(); });
    })();

    // A finding that names a section opens it. Reading "choose a category" and then
    // hunting for which of nineteen rows it meant is most of the work the check saves.
    root.addEventListener('click', function (event) {
        var jump = event.target.closest('[data-tb-jump]');
        var item = jump && structure.querySelector('.tb-item[data-id="' + jump.dataset.tbJump + '"]');
        if (!item) return;
        item.scrollIntoView({block: 'nearest'});
        selectSection(item);
    });

    structure.addEventListener('keydown', function (event) {
        var step = event.altKey && {ArrowUp: -1, ArrowDown: 1}[event.key];
        var held = event.target.closest('.tb-item');
        if (step && held && editable) {
            event.preventDefault();
            moveRow(held, step);
            return;
        }
        if ((event.key !== 'Enter' && event.key !== ' ') || !event.target.matches('.tb-item__label')) return;
        event.preventDefault();
        event.target.click();
    });
    structure.addEventListener('click', function (event) {
        var toggle = event.target.closest('[data-action="toggle"]');
        var remove = event.target.closest('[data-action="remove"]');
        var item = event.target.closest('.tb-item');
        if (!item) return;

        if (remove) {
            event.stopPropagation();
            removeSection(item.dataset.id);
            return;
        }

        if (toggle) {
            event.stopPropagation();
            toggleRow(item);
            return;
        }

        selectSection(item);
    });

    var moveRow = function () {};

    function toggleRow(item) {
        var makeVisible = item.dataset.visible !== '1';
        return post(root.dataset.urlToggle, {section_id: item.dataset.id, visible: makeVisible})
            .then(notify).then(function (result) {
                if (!result.ok) return;
                item.dataset.visible = makeVisible ? '1' : '0';
                item.classList.toggle('is-hidden', !makeVisible);
                item.querySelector('[data-action="toggle"]').innerHTML = mark(makeVisible ? 'eye' : 'eye-off');
                window.themeBuilder.onSaved();
                tellContext();
                refreshPreview();
                readAgain().then(sayWhatStandsInTheWay);
            });
    }

    function removeSection(sectionId) {
        if (!confirm(T.confirmDeleteSection)) return;
        if (String(state.sectionId) === String(sectionId)) { state.dirty = false; clearTimeout(autosaveTimer); }
        post(root.dataset.urlDelete, {section_id: sectionId})
            .then(notify).then(function (result) { if (result.ok) redrawRows(); });
    }

    /** The page of the editor as the server draws it now, after everything that is still being saved. */
    function readAgain() {
        return inTurn(function () {
            return fetch(location.href, {headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (response) { return response.text(); }).then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html');
                var app = fresh.querySelector('.tb-app');
                stamp = (app && app.dataset.stamp) || stamp;
                return fresh;
            });
        });
    }

    /** What stands between this draft and the customers, as it is after the last save: the notices, the panel that publishes, the mark of each row and the line above the fields. */
    function sayWhatStandsInTheWay(fresh) {
        var notices = document.getElementById('ts-notices');
        var renewed = fresh.getElementById('ts-notices');
        if (notices && renewed && notices.innerHTML !== renewed.innerHTML) {
            var wasOpen = notices.querySelector('.tb-note--stop[open]');
            notices.innerHTML = renewed.innerHTML;
            var stop = notices.querySelector('.tb-note--stop');
            if (wasOpen && stop) stop.open = true;
        }

        // The words somebody is writing for this version stay while it could be published before and still can.
        var panel = document.getElementById('tb-publish-panel');
        var fresher = fresh.getElementById('tb-publish-panel');
        var pictures = document.getElementById('ts-publish-demo');
        var newPictures = fresh.getElementById('ts-publish-demo');
        if (pictures && newPictures) {
            pictures.innerHTML = newPictures.innerHTML;
        } else if (panel && fresher) {
            panel.innerHTML = fresher.innerHTML;
        }

        structure.querySelectorAll('.tb-item').forEach(function (item) {
            var there = fresh.querySelector('#tb-structure .tb-item[data-id="' + item.dataset.id + '"]');
            var mark = item.querySelector('[data-not-ready]');
            var newMark = there && there.querySelector('[data-not-ready]');
            if (!there || !mark && !newMark) return;
            if (mark && newMark) { mark.replaceWith(newMark); return; }
            if (newMark) { item.querySelector('.tb-item__label').after(newMark); return; }
            mark.remove();
            if (String(item.dataset.id) !== String(state.sectionId)) return;
            state.dataNote = null;
            inspector.querySelectorAll('.tb-data-note').forEach(function (note) { note.remove(); });
        });
    }

    /** After a save, only while something is said to be missing: a design that lacks nothing is not read again with every word. */
    function askWhatStillStandsInTheWay() {
        if (document.querySelector('#ts-notices .tb-note--stop, #tb-structure [data-not-ready]')) readAgain().then(sayWhatStandsInTheWay);
    }

    /** Reads the rows and the notices of the page again and leaves everything else of the editor where it is. */
    function redrawRows(selectId) {
        return readAgain().then(function (fresh) {
            ['tb-structure', 'ts-notices', 'tb-publish-panel', 'ts-rows-count'].forEach(function (id) {
                var here = document.getElementById(id);
                var there = fresh.getElementById(id);
                if (here && there) here.innerHTML = there.innerHTML;
            });
            if (window.themeBuilder) window.themeBuilder.onSaved();
            var wanted = selectId || state.sectionId;
            var item = structure.querySelector('.tb-item[data-id="' + wanted + '"]') || structure.querySelector('.tb-item');
            state.dirty = false;
            state.blockId = null;
            if (item) { selectSection(item, Boolean(selectId)); } else { state.sectionId = null; state.sectionType = null; inspector.innerHTML = ''; actionsBar.hidden = true; tabsBar.hidden = true; tellContext(); }
            filterChannel();
            refreshPreview();
        });
    }

    /** What is being edited, in one line: the section, whether an app draws it, and whether customers see it. */
    function tellContext() {
        var item = state.sectionId && structure.querySelector('.tb-item[data-id="' + state.sectionId + '"]');
        var section = document.getElementById('ts-at-section');
        var app = document.getElementById('ts-at-app');
        section.hidden = app.hidden = !item;
        if (!item) return;
        section.textContent = state.sectionLabel + (state.blockId ? ' › ' + (state.blockLabels[state.blockType] || state.blockType) : '');
        section.classList.toggle('is-off', item.dataset.visible !== '1');
        app.textContent = !state.component || !state.component.app ? words["website_only"] : (state.component.app > 1 ? words["website_and_newer_apps"] : words["website_and_app"]);
        app.classList.toggle('is-off', !state.component || !state.component.app);
    }

    // ---------- delivery rules -------------------------------------------------------
    // Separate save path from the settings autosave: these post to their own endpoint and
    // must never ride inside a settings payload, where they would be dropped by
    // normalizeSettings and silently lost.
    var deliveryTimer = null;

    function renderDeliveryForm() {
        var d = state.delivery || {starts_at: null, ends_at: null, platforms: [], audience: []};

        function group(labelText, hintText, build) {
            var wrap = document.createElement('div');
            wrap.className = 'tb-delivery-group';
            var label = document.createElement('label');
            label.textContent = labelText;
            wrap.appendChild(label);
            build(wrap);
            var timed = wrap.querySelector('[data-delivery-key]');
            if (timed) timed.setAttribute('aria-label', labelText);
            if (hintText) {
                var hint = document.createElement('p');
                hint.className = 'tb-delivery-hint';
                hint.textContent = hintText;
                wrap.appendChild(hint);
            }
            inspector.appendChild(wrap);
        }

        function timeInput(key, value) {
            var input = document.createElement('input');
            input.type = 'datetime-local';
            input.dataset.deliveryKey = key;
            input.value = value || '';
            input.disabled = !editable;
            input.addEventListener('change', scheduleDeliverySave);
            return input;
        }

        function check(listKey, token, labelText, list) {
            var label = document.createElement('label');
            label.className = 'tb-delivery-check';
            var box = document.createElement('input');
            box.type = 'checkbox';
            box.dataset.deliveryList = listKey;
            box.value = token;
            box.checked = list.indexOf(token) !== -1;
            box.disabled = !editable;
            box.addEventListener('change', scheduleDeliverySave);
            label.appendChild(box);
            label.appendChild(document.createTextNode(labelText));
            return label;
        }

        group(T.deliveryStarts, null, function (wrap) { wrap.appendChild(timeInput('starts_at', d.starts_at)); });
        group(T.deliveryEnds, T.deliveryScheduleHint, function (wrap) { wrap.appendChild(timeInput('ends_at', d.ends_at)); });

        group(T.deliveryPlatforms, T.deliveryPlatformsHint, function (wrap) {
            [['web', T.platformWeb], ['app', T.platformApp],
             ['desktop', T.platformDesktop], ['tablet', T.platformTablet], ['mobile', T.platformMobile]]
                .forEach(function (pair) { wrap.appendChild(check('platforms', pair[0], pair[1], d.platforms || [])); });
        });

        group(T.deliveryAudience, T.deliveryAudienceHint, function (wrap) {
            [['guest', T.audienceGuest], ['customer', T.audienceCustomer]]
                .concat(Object.keys(SEGMENT_AUDIENCES).map(function (key) {
                    return [key, SEGMENT_AUDIENCES[key]];
                }))
                .forEach(function (pair) { wrap.appendChild(check('audience', pair[0], pair[1], d.audience || [])); });
        });

        // Which surface, as opposed to which platform: both apps are "app", so only this
        // can keep a section out of one of them.
        group(T.deliveryChannels, T.deliveryChannelsHint, function (wrap) {
            [['web', T.channelWeb], ['customer_app', T.channelCustomerApp], ['vendor_app', T.channelVendorApp]]
                .forEach(function (pair) { wrap.appendChild(check('channels', pair[0], pair[1], d.channels || [])); });
        });
    }

    function collectDeliveryRules() {
        var rules = {section_id: state.sectionId, platforms: [], audience: [], channels: []};
        if (!inspector.querySelector('[data-delivery-key]')) return null;
        inspector.querySelectorAll('[data-delivery-key]').forEach(function (input) {
            rules[input.dataset.deliveryKey] = input.value || null;
        });
        inspector.querySelectorAll('[data-delivery-list]:checked').forEach(function (box) {
            rules[box.dataset.deliveryList].push(box.value);
        });
        return rules;
    }

    function scheduleDeliverySave() {
        if (!editable || !state.sectionId) return;
        clearTimeout(deliveryTimer);
        setStatus(T.unsaved, 'saving');
        var rules = collectDeliveryRules();
        state.delivery = Object.assign({}, state.delivery, rules);
        deliveryTimer = setTimeout(function () {
            setStatus(T.saving, 'saving');
            saving = post(root.dataset.urlDelivery, rules).then(function (result) {
                if (!result.ok) { setStatus(T.failed, 'error'); return; }
                if (String(rules.section_id) === String(state.sectionId)) state.delivery = result.body.delivery || state.delivery;
                window.themeBuilder.onSaved();
                setStatus(T.saved, 'saved');
                refreshPreview();
            }).catch(function () { setStatus(T.failed, 'error'); });
        }, 500);
    }

    // ---------- autosave -------------------------------------------------------------
    var autosaveTimer = null;
    var saving = Promise.resolve();
    var AUTOSAVE_DELAY = 700;
    var RETRY_DELAY = 8000;
    var failing = false;

    window.addEventListener('online', function () { if (state.dirty) runAutosave(); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') flushAutosave(); });
    /* Leaving: what the timer had not sent yet goes with a request that outlives the page. */
    window.addEventListener('pagehide', function () {
        if (!editable || !state.dirty || asking) return;   // whose version stays has not been answered
        var last = lastWords();
        var said = headers();
        if (stamp && root.dataset.busy === '0') said[STAMP] = stamp;
        fetch(last.url, {method: 'POST', keepalive: true, headers: said, body: JSON.stringify(Object.assign({storefront: DATA.storefront}, last.body))});
    });

    function scheduleAutosave(isReset) {
        if (!editable || (!state.sectionId && !state.blockId)) return;
        editSequence++;
        state.dirty = true;
        clearTimeout(autosaveTimer);
        setStatus(T.unsaved, 'saving');
        autosaveTimer = setTimeout(runAutosave, AUTOSAVE_DELAY);
    }

    function flushAutosave() {
        clearTimeout(autosaveTimer);
        autosaveTimer = null;
        // Runs whenever anything is unsaved — after a FAILED save there is no timer, and
        // the old timer-only check let navigation walk away from a dirty section.
        if (state.dirty) runAutosave();
    }

    var editSequence = 0;

    /** The one request that writes what the form holds now. */
    function lastWords() {
        if (state.blockId) {
            keepForm();
            return {url: root.dataset.urlBlockUpdate, body: {block_id: state.blockId, settings: state.blockSettings, banner_was: linkedBannerOfTheForm()}};
        }
        return {url: root.dataset.urlUpdate, body: {section_id: state.sectionId, settings: fullSettings()}};
    }

    function runAutosave() {
        if (!editable || !state.dirty) return;

        var savedAt = editSequence;
        var payload = lastWords();

        setStatus(T.saving, 'saving');
        saving = post(payload.url, payload.body).then(function (result) {
            if (!result.ok) {
                setStatus(result.body && result.body.message ? result.body.message : T.failed, 'error');   // keep `dirty` so it is tried again and the unload warning still fires
                failing = true;
                clearTimeout(autosaveTimer);
                if (result.waits) autosaveTimer = setTimeout(runAutosave, RETRY_DELAY);
                return;
            }
            failing = false;
            // An edit made while this request was in flight is NOT saved yet — clearing
            // dirty for it would silently drop the merchant's latest keystrokes.
            if (editSequence === savedAt) state.dirty = false;
            if (result.body.blocks) state.blocks = result.body.blocks;
            window.themeBuilder.onSaved();
            setStatus(editSequence === savedAt ? T.saved : T.unsaved, editSequence === savedAt ? 'saved' : 'saving');
            refreshPreview();
            if (editSequence === savedAt) askWhatStillStandsInTheWay();
        }).catch(function () { setStatus(T.failed, 'error'); });
    }

    document.getElementById('tb-save') && document.getElementById('tb-save').addEventListener('click', function () {
        state.dirty = true;
        clearTimeout(autosaveTimer);
        runAutosave();
    });

    tabsBar.addEventListener('click', function (event) {
        var button = event.target.closest('button[data-tab]');
        if (!button) return;
        keepForm();
        flushAutosave();
        finder.value = '';
        state.tab = button.dataset.tab;
        tabsBar.querySelectorAll('button').forEach(function (other) { other.classList.toggle('is-active', other === button); other.setAttribute('aria-selected', String(other === button)); });
        renderInspector();
    });

    // ---------- media ----------------------------------------------------------------
    /* A chosen picture changes the address and nothing else; words beside it are only written where there are none yet. */
    function wearPicture(target, paint, item) {
        target.value = item.url;
        if (paint) paint();
        var host = target.closest('.tb-field') && target.closest('.tb-field').parentElement;
        var said = host && host.querySelector('[data-key="' + target.dataset.key + '_alt"]');
        if (said && !said.value && item.label) said.value = item.label;
        scheduleAutosave();
    }

    function pickFile(target, paint) { window.studioMedia.upload(wearPicture.bind(null, target, paint)); }

    function openLibrary(target, paint) { window.studioMedia.open(wearPicture.bind(null, target, paint), target.value, guideBeside(target)); }

    // ---------- overlays --------------------------------------------------------------
    document.querySelectorAll('.tb-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (event) {
            if (event.target === overlay || event.target.closest('[data-close]')) {
                overlay.classList.remove('is-open');
            }
        });
    });

    // Whoever works by keyboard stays inside an open dialog, and comes back to where it was opened from.
    var cameFrom = null;
    document.addEventListener('focusin', function (event) { if (!event.target.closest('.tb-overlay')) cameFrom = event.target; });
    document.querySelectorAll('.tb-overlay').forEach(function (overlay) {
        var wasOpen = false;
        new MutationObserver(function () {
            var isOpen = overlay.classList.contains('is-open');
            if (wasOpen && !isOpen && cameFrom && cameFrom.isConnected && (document.activeElement === document.body || overlay.contains(document.activeElement))) cameFrom.focus();
            wasOpen = isOpen;
        }).observe(overlay, {attributes: true, attributeFilter: ['class']});
    });
    document.addEventListener('keydown', function (event) {
        var open = document.querySelectorAll('.tb-overlay.is-open');
        if (event.key === 'Escape') open.forEach(function (overlay) { overlay.classList.remove('is-open'); });
        if (event.key !== 'Tab' || !open.length || document.querySelector('dialog[open]')) return;
        var stops = Array.prototype.filter.call(open[open.length - 1].querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]'), function (stop) { return !stop.disabled && stop.offsetParent; });
        var edge = event.shiftKey ? stops[0] : stops[stops.length - 1];
        if (!stops.length || (document.activeElement !== edge && open[open.length - 1].contains(document.activeElement))) return;
        event.preventDefault();
        (event.shiftKey ? stops[stops.length - 1] : stops[0]).focus();
    });

    // The arrows walk along a row of tabs, in the direction the row is read.
    document.addEventListener('keydown', function (event) {
        var row = event.target.closest('[role="tablist"]');
        var step = {ArrowRight: 1, ArrowLeft: -1}[event.key];
        if (!row || !step || event.altKey) return;
        var tabs = Array.prototype.filter.call(row.querySelectorAll('[role="tab"]'), function (tab) { return !tab.disabled && tab.offsetParent; });
        var next = tabs[(tabs.indexOf(event.target.closest('[role="tab"]')) + (getComputedStyle(row).direction === 'rtl' ? -step : step) + tabs.length) % tabs.length];
        if (!next) return;
        event.preventDefault();
        next.focus();
        next.click();
    });

    // What Theme Studio's own script asks of this one: the same transport, the same preview and the same selection.
    window.themeBuilder = {
        post: post,
        notify: notify,
        setStatus: setStatus,
        refreshPreview: function () { askForGuides(); refreshPreview(); },   // the look may have changed the width of the page
        reopen: function () { var row = structure.querySelector('.tb-item[data-id="' + state.sectionId + '"]'); return row ? selectSection(row, false) : null; },
        selectSection: selectSection,
        section: function () { return state.sectionId; },
        rows: function () { return Array.prototype.slice.call(structure.querySelectorAll('.tb-item')); },
        redrawRows: redrawRows,
        ask: ask,
        toggle: toggleRow,
        settle: function () { flushAutosave(); return saving; },
        openPicker: function (sectionId) { openPicker(sectionId); },
        addedAfter: function () { return addedAfter; },
        onSaved: function () {}
    };
    var openPicker = function () {};
    var addedAfter = null;

    // Open on the first section so the inspector is never an empty panel.
    var firstSection = structure.querySelector('.tb-item');
    if (firstSection) selectSection(firstSection, false);

    if (!editable) {   // read-only: browsing and preview only, and what takes a section elsewhere
        actionsBar.querySelectorAll('#tb-save, #tb-duplicate, #tb-delete, #ts-copy, #ts-paste, #ts-keep, #ts-reset-section, [data-move]').forEach(function (button) { button.disabled = true; });
        return;
    }

    var picker = document.getElementById('tb-picker');
    openPicker = function (sectionId) {
        addedAfter = sectionId || null;
        picker.classList.add('is-open');
        document.getElementById('ts-library-search').focus();
    };
    document.getElementById('tb-open-picker').addEventListener('click', function () { openPicker(null); });

    function orderOfRows() {
        return Array.prototype.map.call(structure.querySelectorAll('.tb-item'), function (item) { return item.dataset.id; });
    }

    function saveOrder(order) {
        return post(root.dataset.urlReorder, {version_id: versionId, page: page, order: order}).then(notify);
    }

    moveRow = function (item, step) {
        var other = step > 0 ? item.nextElementSibling : item.previousElementSibling;
        if (!other || !other.classList.contains('tb-item')) return;
        var focused = document.activeElement;
        if (step > 0) { other.after(item); } else { other.before(item); }
        if (item.contains(focused)) focused.focus();
        document.getElementById('ts-say').textContent = item.querySelector('.tb-item__label').textContent.trim() + ': ' + (orderOfRows().indexOf(item.dataset.id) + 1) + ' / ' + orderOfRows().length;
        saveOrder(orderOfRows()).then(function (result) { if (result.ok) { window.themeBuilder.onSaved(); refreshPreview(); } });
    };

    document.querySelectorAll('[data-move]').forEach(function (button) {
        button.addEventListener('click', function () {
            var item = structure.querySelector('.tb-item[data-id="' + state.sectionId + '"]');
            if (item) moveRow(item, Number(button.dataset.move));
        });
    });

    document.getElementById('ts-reset-section').addEventListener('click', function () {
        if (!state.sectionId || !confirm(T.confirm)) return;
        post(root.dataset.urlUpdate, {section_id: state.sectionId, settings: {}})
            .then(notify).then(function (result) { if (result.ok) { state.dirty = false; redrawRows(state.sectionId); } });
    });
    picker.addEventListener('click', function (event) {
        var card = event.target.closest('.tb-card[data-type]');
        if (!card) return;
        flushAutosave();
        post(root.dataset.urlAdd, {version_id: versionId, page: page, type: card.dataset.type})
            .then(notify).then(function (result) {
                if (!result.ok) return;
                picker.classList.remove('is-open');
                var created = (result.body.section || []).slice(-1)[0];
                var order = orderOfRows();
                var place = order.indexOf(String(addedAfter));
                if (!created) return redrawRows();
                if (place === -1) return redrawRows(created.id);
                order.splice(place + 1, 0, String(created.id));
                return saveOrder(order).then(function () { return redrawRows(created.id); });
            });
    });

    // ---------- section reordering ------------------------------------------------------
    var dragged = null;
    structure.addEventListener('dragstart', function (event) {
        dragged = event.target.closest('.tb-item');
        if (dragged) dragged.classList.add('is-dragging');
    });
    structure.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('is-dragging');
        document.querySelectorAll('.tb-item').forEach(function (item) { item.classList.remove('is-drop'); });
        dragged = null;
    });
    structure.addEventListener('dragover', function (event) {
        event.preventDefault();
        var over = event.target.closest('.tb-item');
        if (!over || over === dragged) return;
        document.querySelectorAll('.tb-item').forEach(function (item) { item.classList.remove('is-drop'); });
        over.classList.add('is-drop');
    });
    structure.addEventListener('drop', function (event) {
        event.preventDefault();
        var target = event.target.closest('.tb-item');
        if (!dragged || !target || target === dragged) return;

        var items = Array.prototype.slice.call(structure.querySelectorAll('.tb-item'));
        if (items.indexOf(dragged) < items.indexOf(target)) { target.after(dragged); } else { target.before(dragged); }

        var order = Array.prototype.map.call(structure.querySelectorAll('.tb-item'), function (item) { return item.dataset.id; });
        post(root.dataset.urlReorder, {version_id: versionId, page: page, order: order})
            .then(notify).then(function (result) { if (result.ok) { window.themeBuilder.onSaved(); refreshPreview(); } });
    });

    document.getElementById('tb-duplicate').addEventListener('click', function () {
        if (!state.sectionId) return;
        flushAutosave();
        post(root.dataset.urlDuplicate, {section_id: state.sectionId})
            .then(notify).then(function (result) { if (result.ok) redrawRows(result.body.id); });
    });

    document.getElementById('tb-delete').addEventListener('click', function () {
        if (state.sectionId) removeSection(state.sectionId);
    });

    window.addEventListener('beforeunload', function (event) {
        if (!state.dirty || !failing) return;   // what is only waiting for its timer is sent as the page leaves
        event.preventDefault();
        event.returnValue = '';
    });
})();
