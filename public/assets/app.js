/* StreamOrg — progressive enhancement, no framework. */
(function () {
    'use strict';

    function loadGlobals() {
        document.querySelectorAll('script[type="application/json"][data-globals]').forEach(function (el) {
            try {
                Object.assign(window, JSON.parse(el.textContent));
            } catch (e) { }
        });
    }

    loadGlobals();

    const base  = window.BASE_URL || '/';

    function csrf() {
        return window.CSRF_TOKEN || '';
    }

    function url(path) {
        return base.replace(/\/$/, '') + path;
    }

    async function postJson(path, data) {
        const body = new URLSearchParams(data);
        body.set('_token', csrf());

        const response = await fetch(url(path), {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' },
            body: body
        });

        try {
            return await response.json();
        } catch (e) {
            return { ok: false, error: 'HTTP ' + response.status };
        }
    }

    const pageInits = [];

    function onPage(fn) {
        pageInits.push(fn);
    }

    const PICKERS = {
        games:      { endpoint: '/pickers/games', label: 'title' },
        publishers: { endpoint: '/pickers/companies?type=publishers', label: 'name' },
        developers: { endpoint: '/pickers/companies?type=developers', label: 'name' },
        categories: { endpoint: '/pickers/twitch-categories', label: 'name' },
        steam:      { endpoint: '/admin/games/steam-search', label: 'name' },
        users:      { endpoint: '/pickers/users', label: 'name' },
    };

    /** Lets the content form's title helper tag a game the picker loaded. */
    function rememberGame(item) {
        window.STREAMORG_GAMES = window.STREAMORG_GAMES || {};
        window.STREAMORG_GAMES[String(item.id)] = {
            developer: item.developer || null,
            publisher: item.publisher || null,
            hashtag: item.hashtag || null,
        };
    }

    function pickerOption(kind, item, escape) {
        const L = window.STREAMORG_L || {};

        if (kind === 'games' && item.searching) {
            return '<div class="picker-option picker-searching"><span class="spinner small"></span>'
                + '<span class="picker-text"><small class="picker-sub">' + escape(L.picker_searching || '…') + '</small></span></div>';
        }

        if (kind === 'games' && item.ref) {
            return '<div class="picker-option picker-new">'
                + (item.cover ? '<img class="picker-cover" src="' + escape(item.cover) + '" alt="">'
                              : '<span class="picker-cover"></span>')
                + '<span class="picker-text"><span class="picker-title">' + escape(item.title) + '</span>'
                + '<small class="picker-sub">' + escape((L.picker_add_from || '%s').replace('%s', item.source || '')) + '</small>'
                + '</span></div>';
        }

        if (kind === 'games') {
            const studios = [item.developer, item.publisher]
                .filter(function (v, i, all) { return v && all.indexOf(v) === i; })
                .join(' · ');

            return '<div class="picker-option">'
                + (item.cover ? '<img class="picker-cover" src="' + escape(item.cover) + '" alt="">'
                              : '<span class="picker-cover"></span>')
                + '<span class="picker-text"><span class="picker-title">' + escape(item.title) + '</span>'
                + (item.year ? ' <span class="picker-year">' + escape(String(item.year)) + '</span>' : '')
                + (studios ? '<small class="picker-sub">' + escape(studios) + '</small>' : '')
                + '</span></div>';
        }

        if (kind === 'steam') {
            return '<div class="picker-option">'
                + (item.cover ? '<img class="picker-cover" src="' + escape(item.cover) + '" alt="">'
                              : '<span class="picker-cover"></span>')
                + '<span class="picker-text"><span class="picker-title">' + escape(item.name) + '</span></span></div>';
        }

        if (kind === 'categories') {
            return '<div class="picker-option">'
                + (item.cover ? '<img class="picker-cover boxart" src="' + escape(item.cover) + '" alt="">'
                              : '<span class="picker-cover boxart"></span>')
                + '<span class="picker-text"><span class="picker-title">' + escape(item.name) + '</span></span></div>';
        }

        return '<div class="picker-option"><span class="picker-text"><span class="picker-title">'
            + escape(item.name) + '</span>'
            + (item.games !== undefined ? '<small class="picker-sub">' + escape((L.picker_games || '%d').replace('%d', item.games)) + '</small>' : '')
            + '</span></div>';
    }

    /**
     * A game picked for a key or content asks the server to bring it up to
     * date in the background (only when it is due): silent, never waited
     * on, and any failure ignored here (the server logs it).
     */
    function touchGame(value) {
        if (!/^\d+$/.test(String(value))) return;

        const body = new URLSearchParams({ game_id: String(value), _token: csrf() });
        fetch(url('/catalog/touch'), { method: 'POST', headers: { 'X-CSRF-Token': csrf() }, body: body, keepalive: true }).catch(function () {});
    }

    function initPicker(select) {
        if (select.tomselect || !window.TomSelect) return;

        const kind = select.dataset.picker;
        const conf = PICKERS[kind];
        if (!conf) return;

        const L = window.STREAMORG_L || {};
        const external = kind === 'games' && !!L.add_games && select.dataset.pickerLocal === undefined;

        const picker = new window.TomSelect(select, {
            valueField: 'id',
            labelField: conf.label,
            searchField: [conf.label],
            optgroupField: 'group',
            lockOptgroupOrder: true,
            optgroups: external ? [
                { value: 'catalog', label: L.picker_group_catalog || '' },
                { value: 'external', label: L.picker_group_add || '' },
            ] : [],
            maxOptions: 30,
            preload: 'focus',
            loadThrottle: 250,
            allowEmptyOption: false,
            plugins: select.multiple ? ['remove_button'] : (select.required ? [] : { clear_button: { title: L.picker_clear || '' } }),
            placeholder: select.dataset.placeholder || L.picker_search || '',
            setFirstOptionActive: true,
            onType: function (text) {
                this.wrapper.classList.toggle('typing', text.length > 0);
            },
            onDropdownClose: function () {
                this.wrapper.classList.remove('typing');
            },
            load: async function (query, callback) {
                const glue = conf.endpoint.indexOf('?') === -1 ? '?' : '&';
                const response = await fetch(url(conf.endpoint) + glue + new URLSearchParams({ q: query || select.dataset.query || '' }), {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await response.json().catch(function () { return { ok: false }; });

                if (!data.ok) {
                    callback();
                    return;
                }

                if (kind === 'games') data.items.forEach(rememberGame);
                if (external) {
                    data.items.forEach(function (item) { item.group = 'catalog'; });
                    searchingExternal(this, query || select.dataset.query || '');
                }
                callback(data.items);

                if (external) loadExternalGames(this, query, data.items, select.dataset.query || '');
            },
            onItemAdd: function (value) {
                if (external && String(value).indexOf('ext:') === 0 && !(this.options[value] || {}).deferred) addExternalGame(this, value);
                if (kind === 'games' && select.dataset.gameTouch !== undefined) touchGame(value);
            },
            render: {
                option: function (item, escape) { return pickerOption(kind, item, escape); },
                item: function (item, escape) {
                    const label = escape(item[conf.label] || item.text || '');

                    const text = '<span class="picker-label" title="' + label + '">' + label + '</span>';

                    return (kind === 'games' || kind === 'categories') && item.cover
                        ? '<div class="picker-item"><img class="picker-cover' + (kind === 'categories' ? ' boxart' : '') + '" src="' + escape(item.cover) + '" alt="">' + text + '</div>'
                        : '<div class="picker-item">' + text + '</div>';
                },
                no_results: function (data, escape) {
                    return '<div class="no-results">' + escape(L.picker_none || '—') + '</div>';
                },
                loading: function () {
                    return '<div class="spinner"></div>';
                },
            },
        });

        picker.control_input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });

        completePickerValue(picker.input);
    }

    /**
     * The game picker also searches Twitch and Steam (when the user may add
     * games): those results arrive a moment after the catalog's, in their
     * own group, leaving out the ones the catalog already listed.
     */
    async function loadExternalGames(picker, query, local, preset) {
        const term = (query || preset || '').trim();
        if (term.length < 2) return;

        const mine = picker.externalSearch;
        let data;
        try {
            const response = await fetch(url('/catalog/search') + '?' + new URLSearchParams({ q: term }), { headers: { 'Accept': 'application/json' } });
            data = await response.json();
        } catch (e) {
            data = null;
        }

        if (mine !== picker.externalSearch) return;

        picker.removeOption('__searching');

        if (!data || !data.ok || picker.lastQuery !== query) {
            picker.refreshOptions(false);
            return;
        }

        const taken = local.map(function (item) { return String(item.title).toLowerCase(); });

        data.results.forEach(function (result) {
            if (taken.indexOf(String(result.title).toLowerCase()) !== -1) return;

            picker.addOption({
                id: 'ext:' + result.ref,
                ref: result.ref,
                title: result.title,
                cover: result.image || null,
                source: result.source || '',
                group: 'external',
            });
        });

        picker.refreshOptions(false);
    }

    /**
     * While Twitch and Steam are still being asked, a "searching" row
     * stands in their group, so an empty catalog result does not read as
     * "nothing found" before they answer.
     */
    function searchingExternal(picker, query) {
        picker.externalSearch = (picker.externalSearch || 0) + 1;
        picker.removeOption('__searching');

        if ((query || '').trim().length < 2) return;

        picker.addOption({ id: '__searching', title: query, group: 'external', searching: true, disabled: true });
    }

    /**
     * Picking a Twitch or Steam result adds the game to the catalog right
     * away and puts the catalog's game in its place, so the form only ever
     * sends real game ids. A suggestion put in place silently (a pasted
     * list) is added the same way when the form is saved.
     *
     * @return {Promise<boolean>} whether the game is now a catalog game
     */
    async function addExternalGame(picker, value) {
        const L = window.STREAMORG_L || {};
        const option = picker.options[value] || {};

        picker.wrapper.classList.add('picker-busy');
        picker.wrapper.dataset.busyLabel = L.picker_adding || '…';

        const result = await postJson('/catalog/import', { ref: option.ref || String(value).slice(4) });

        picker.wrapper.classList.remove('picker-busy');
        picker.removeItem(value, true);
        picker.removeOption(value);

        if (!result.ok) {
            alert(result.error || L.picker_add_failed || 'Error');
            return false;
        }

        const game = {
            id: result.id,
            title: result.title,
            cover: option.cover || null,
            developer: result.developer || null,
            publisher: result.publisher || null,
            group: 'catalog',
        };

        rememberGame(game);
        picker.addOption(game);
        picker.addItem(String(result.id));
        completePickerValue(picker.input);
        return true;
    }

    /**
     * A preselected game arrives as a bare <option> with only its title.
     * Ask for the rest once, so the chosen game shows its image too.
     */
    async function completePickerValue(select) {
        const ts = select.tomselect;
        const value = select.value;

        if (!ts || select.dataset.picker !== 'games' || !value || (ts.options[value] || {}).cover !== undefined) return;

        const response = await fetch(url('/pickers/games') + '?' + new URLSearchParams({ ids: value }), {
            headers: { 'Accept': 'application/json' }
        });
        const data = await response.json().catch(function () { return { ok: false }; });
        const item = data.ok ? data.items[0] : null;

        if (item && ts.options[value]) {
            rememberGame(item);
            ts.updateOption(value, item);
            select.dispatchEvent(new CustomEvent('game-details'));
        }
    }

    /**
     * Sets up the pickers that can be seen: one in a hidden form (a pop-up
     * form not opened yet, a panel still closed) waits until it shows, so
     * a long table does not build a widget for every row up front.
     */
    function initPickers(root) {
        root.querySelectorAll('select[data-picker]').forEach(function (select) {
            if (!select.closest('tr.editrow, .hidden')) initPicker(select);
        });
    }

    /** Sets a picker (or a plain select) to a value it may not have yet. */
    function setPickerValue(select, item) {
        if (select.tomselect) {
            select.tomselect.addOption(item);
            select.tomselect.setValue(String(item.id));
            return;
        }

        let option = select.querySelector('option[value="' + item.id + '"]');

        if (!option) {
            option = document.createElement('option');
            option.value = item.id;
            option.textContent = item.title || item.name;
            select.append(option);
        }

        select.value = String(item.id);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    onPage(function () { initPickers(document); });
    onPage(function () { document.querySelectorAll('[data-tag-picker]').forEach(tagPicker); });
    onPage(function () { document.querySelectorAll('[data-choice-picker]').forEach(choicePicker); });

    /** Automatic shoutouts: the message is its own text, or a shoutout overlay's reply (shown, not edited here). */
    document.addEventListener('change', function (event) {
        const select = event.target.closest && event.target.closest('select[data-message-source]');
        if (!select) return;
        const form = select.form;
        const option = select.selectedOptions[0];
        const fromOverlay = select.value !== '';
        form.querySelector('[data-message-own]').hidden = fromOverlay;
        form.querySelector('[data-message-preview]').hidden = !fromOverlay;
        form.querySelector('[data-message-preview-text]').textContent = fromOverlay ? option.dataset.reply || '' : '';
    });

    /**
     * A list that only takes some values (data-choice-picker: them, as
     * JSON) as chips picked from a dropdown: typing filters it, the chips
     * stay in the list's order, and the field keeps "a,b,c" for the form.
     */
    function choicePicker(input) {
        if (input.tomselect || !window.TomSelect) return;

        const choices = JSON.parse(input.dataset.choicePicker || '[]').map(String);
        const order = {};
        choices.forEach(function (choice, i) { order[choice] = i; });
        input.value = input.value.split(',').map(function (v) { return v.trim(); }).filter(function (v) { return v in order; }).join(',');

        const picker = new window.TomSelect(input, {
            plugins: { remove_button: { title: (window.STREAMORG_L || {}).picker_clear || '' } },
            delimiter: ',',
            persist: false,
            create: false,
            hideSelected: true,
            maxItems: Number(input.dataset.max) || null,
            maxOptions: choices.length,
            options: choices.map(function (choice) { return { value: choice, text: choice }; }),
            sortField: [{ field: '$order' }],
            onItemAdd: function () {
                const sorted = this.items.slice().sort(function (a, b) { return order[a] - order[b]; });
                if (sorted.join() !== this.items.join()) this.setValue(sorted, true);
                this.setTextboxValue('');
                this.refreshOptions(false);
            },
        });
        picker.wrapper.classList.add('chip-picker', 'is-grid');

        picker.control_input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });
    }

    const FILTER_STATE = 'streamorg.filters';

    /** How long typing must pause before a list follows the words (ms): slow typists get one reload, not one per letter. */
    const SEARCH_PAUSE = 700;

    /** The page a filter bar is reloading, while it does: that load keeps the page usable (no loading cover). */
    let filterPath = null;

    /** Set from a filter bar's reload until the next page is drawn, so the content is not hidden for it. */
    let filterVisit = false;

    /** Words typed in a filter's search box while its list was loading, put back once it shows. */
    let typedMeanwhile = null;

    /**
     * Applies a list's filter bar: empty choices stay out of the address,
     * and the box being typed in (with the caret) and the scroll position
     * come back once the filtered page shows.
     */
    function applyFilters(form) {
        clearTimeout(form._filterTimer);

        if (filterQuery(form) === form.dataset.applied) return;

        const active = document.activeElement;
        const typing = active && active.form === form && active.matches('[data-filter-search]') ? active : null;

        rememberFor(FILTER_STATE, JSON.stringify({
            path: new URL(form.action, location.href).pathname,
            scroll: window.scrollY,
            field: typing ? typing.name : null,
            caret: typing ? typing.selectionStart : null,
        }));

        const blanks = Array.prototype.filter.call(form.elements, function (field) {
            return field.name && !field.disabled && field.type !== 'submit' && (field.multiple ? field.selectedOptions.length === 0 : field.value === '');
        });

        blanks.forEach(function (field) { field.disabled = true; });
        filterVisit = true;
        filterPath = new URL(form.action, location.href).pathname;
        form.requestSubmit();
        setTimeout(function () { blanks.forEach(function (field) { field.disabled = false; }); }, 0);
    }

    /** A filter bar's choices and words as they would go in the address, to tell whether anything changed. */
    function filterQuery(form) {
        const params = new URLSearchParams();

        Array.prototype.forEach.call(form.elements, function (field) {
            if (!field.name || field.disabled || field.type === 'submit') return;

            if (field.multiple) {
                Array.prototype.forEach.call(field.selectedOptions, function (o) { params.append(field.name, o.value); });
            } else if ((field.type !== 'checkbox' && field.type !== 'radio') || field.checked) {
                if (field.value.trim() !== '') params.append(field.name, field.value.trim());
            }
        });

        return params.toString();
    }

    /** Keeps a value for this tab's next page; false when the browser keeps nothing. */
    function rememberFor(key, value) {
        try {
            sessionStorage.setItem(key, value);
            return true;
        } catch (e) {
            return false;
        }
    }

    function filterLater(form, wait) {
        clearTimeout(form._filterTimer);
        form._filterTimer = setTimeout(function () { applyFilters(form); }, wait);
    }

    function initFilterSelect(select) {
        if (select.tomselect || !window.TomSelect) return;

        const L = window.STREAMORG_L || {};
        const form = select.form;
        const multiple = select.multiple;
        let changed = false;

        new window.TomSelect(select, {
            plugins: multiple ? { remove_button: { title: L.picker_clear || '' }, checkbox_options: {} } : {},
            placeholder: select.dataset.placeholder || '',
            hidePlaceholder: true,
            allowEmptyOption: true,
            closeAfterSelect: !multiple,
            maxOptions: null,
            onChange: function () {
                if (!multiple || !this.isOpen) {
                    filterLater(form, multiple ? 350 : 0);
                } else {
                    changed = true;
                }
            },
            onDropdownClose: function () {
                if (changed) filterLater(form, 0);
                changed = false;
            },
            render: {
                no_results: function () { return '<div class="no-results">' + (L.picker_none || '—') + '</div>'; },
            },
        });
    }

    /** List filter bars: choices take several values, and the list follows every change and the words as they are typed. */
    onPage(function () {
        document.querySelectorAll('form[data-filters]').forEach(function (form) {
            form.classList.add('auto');
            form.dataset.turboAction = 'replace';
            form.querySelectorAll('select[data-filter-select]').forEach(initFilterSelect);
            form.dataset.applied = filterQuery(form);
        });

        const typed = typedMeanwhile;
        typedMeanwhile = null;

        let state = null;
        try {
            state = JSON.parse(sessionStorage.getItem(FILTER_STATE) || 'null');
            sessionStorage.removeItem(FILTER_STATE);
        } catch (e) { state = null; }

        if (!state || state.path !== location.pathname) return;

        window.scrollTo(0, state.scroll || 0);

        if (state.field) {
            const field = document.querySelector('form[data-filters] [name="' + state.field + '"]');

            if (field) {
                field.focus({ preventScroll: true });

                if (typed && typed.name === field.name && typed.value !== field.value) {
                    field.value = typed.value;
                    state.caret = typed.caret;
                    filterLater(field.form, SEARCH_PAUSE);
                }

                const at = state.caret === null ? field.value.length : Math.min(state.caret, field.value.length);
                if (typeof field.setSelectionRange === 'function' && field.type !== 'email') field.setSelectionRange(at, at);
            }
        }
    });

    document.addEventListener('input', function (event) {
        const field = event.target.closest('form[data-filters] [data-filter-search]');
        if (field) filterLater(field.form, SEARCH_PAUSE);
    });

    document.addEventListener('keydown', function (event) {
        const field = event.target.closest && event.target.closest('form[data-filters] [data-filter-search]');
        if (field && event.key === 'Enter') {
            event.preventDefault();
            applyFilters(field.form);
        }
    });

    document.addEventListener('click', function (event) {
        const field = event.target.closest('[data-select-on-click]');
        if (field && typeof field.select === 'function') field.select();
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-fill-from-placeholder]');
        const field = button && button.form ? button.form.querySelector('input[placeholder]:not([type="hidden"])') : null;
        if (field) field.value = field.placeholder;
    });

    document.addEventListener('change', function (event) {
        const field = event.target.closest('[data-autosubmit]');
        if (field && field.form) field.form.requestSubmit();
    });

    /**
     * Forms where each row is ticked to be included (data-pick-form): typing
     * in a row ticks it, a box in the head ticks or clears them all (half
     * ticked when some are), the send button counts the ticked rows and
     * stays off with none, and only ticked rows are checked by the browser
     * (a field's data-pattern applies while its row is ticked).
     */
    function syncPicks(form) {
        const boxes = Array.prototype.slice.call(form.querySelectorAll('input[data-pick]'));
        const ticked = boxes.filter(function (b) { return b.checked; }).length;
        const all = form.querySelector('input[data-pick-all]');
        const submit = form.querySelector('[data-pick-submit]');
        const count = form.querySelector('[data-pick-count]');

        boxes.forEach(function (box) {
            const row = box.closest('[data-pick-row]');
            if (!row) return;

            row.querySelectorAll('[data-pattern]').forEach(function (field) {
                if (box.checked) field.setAttribute('pattern', field.dataset.pattern);
                else field.removeAttribute('pattern');
            });
        });

        if (all) {
            all.checked = ticked > 0 && ticked === boxes.length;
            all.indeterminate = ticked > 0 && ticked < boxes.length;
        }
        if (submit) submit.disabled = ticked === 0;
        if (count) count.textContent = ticked > 0 ? '(' + ticked + ')' : '';
    }

    document.addEventListener('input', function (event) {
        const form = event.target.closest('form[data-pick-form]');
        if (!form || event.target.matches('input[type="checkbox"]')) return;

        const row = event.target.closest('[data-pick-row]');
        const box = row && row.querySelector('input[data-pick]');
        if (box) box.checked = true;
        syncPicks(form);
    });

    document.addEventListener('click', function (event) {
        const use = event.target.closest('[data-hashtag-use]');
        const row = use && use.closest('[data-pick-row]');
        const field = row && row.querySelector('input[type="text"]');
        if (!field) return;

        field.value = use.dataset.hashtagUse;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    });

    document.addEventListener('change', function (event) {
        const form = event.target.closest('form[data-pick-form]');
        if (!form || !event.target.matches('input[type="checkbox"]')) return;

        if (event.target.matches('[data-pick-all]')) {
            form.querySelectorAll('input[data-pick]').forEach(function (b) { b.checked = event.target.checked; });
        }
        syncPicks(form);
    });

    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-toggle]');
        if (!toggle) return;

        const target = document.querySelector(toggle.dataset.toggle);
        if (target) {
            target.classList.toggle('hidden');
            if (!target.classList.contains('hidden')) initPickers(target);
        }
    });

    const GIVEAWAY_STATUSES = ['for_giveaway', 'given_away'];

    document.addEventListener('change', async function (event) {
        const select = event.target.closest('.status-select');
        if (!select || select.classList.contains('content-status')) return;

        const previous = select.dataset.previous || select.dataset.initial || select.value;
        const payload = { id: select.dataset.id, status: select.value };

        if (select.dataset.embargo && GIVEAWAY_STATUSES.indexOf(select.value) !== -1) {
            const L = window.STREAMORG_L || {};
            const ok = await confirmModal(
                L.embargo_giveaway_title || 'Warning',
                (L.embargo_giveaway || '%s is under embargo until %s.')
                    .replace('%s', select.dataset.game)
                    .replace('%s', select.dataset.embargo)
            );

            if (!ok) { select.value = previous; return; }
            payload.confirm = '1';
        }

        select.disabled = true;
        const result = await postJson('/keys/status', payload);
        select.disabled = false;

        if (!result.ok) {
            select.value = previous;

            if (result.confirm) {
                const ok = await confirmModal(result.title || '', result.error || '');

                if (ok) {
                    payload.confirm = '1';
                    select.value = payload.status;
                    select.disabled = true;
                    const retry = await postJson('/keys/status', payload);
                    select.disabled = false;

                    if (retry.ok) {
                        select.dataset.previous = select.value;
                        select.className = 'status-select status-' + retry.status;
                        return;
                    }

                    select.value = previous;
                }

                return;
            }

            alert(result.error || 'Error');
            return;
        }

        select.dataset.previous = select.value;
        select.className = 'status-select status-' + result.status;
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.test-provider');
        if (!button) return;

        const section = button.closest('.provider');
        const output  = section.querySelector('.test-result');

        button.disabled = true;
        output.textContent = '…';

        const result = await postJson('/admin/api/test', { provider: button.dataset.provider });

        button.disabled = false;
        output.textContent = (result.ok ? '✔ ' : '✗ ') + (result.note || result.error || '');
    });

    onPage(function () {
        const searchInput = document.getElementById('import-search');

        if (searchInput) {
            const providerSelect = document.getElementById('import-provider');
            const resultsBox     = document.getElementById('import-results');
            let timer = null;
            let sequence = 0;

            async function runSearch() {
                const term = searchInput.value.trim();

                if (term.length < 2) {
                    resultsBox.innerHTML = '';
                    return;
                }

                const mine = ++sequence;
                resultsBox.innerHTML = skeletonRows(3);

                const params = new URLSearchParams({ provider: providerSelect.value, q: term });
                const response = await fetch(url('/admin/import/search') + '?' + params, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await response.json().catch(() => ({ ok: false }));

                if (mine !== sequence) return;

                if (!data.ok) {
                    resultsBox.innerHTML = '';
                    const empty = document.createElement('p');
                    empty.className = 'empty';
                    empty.textContent = data.error || 'Error';
                    resultsBox.append(empty);
                    return;
                }

                if (!data.results.length) {
                    resultsBox.innerHTML = '<p class="empty">—</p>';
                    return;
                }

                resultsBox.innerHTML = '';

                data.results.forEach(function (item) {
                    const row = document.createElement('div');
                    row.className = 'result';

                    const img = document.createElement('img');
                    img.alt = '';
                    img.loading = 'lazy';
                    if (item.image) img.src = item.image;

                    const title = document.createElement('span');
                    title.className = 'title';
                    title.textContent = item.title;

                    const year = document.createElement('span');
                    year.className = 'year';
                    year.textContent = item.year || '';

                    const action = document.createElement('button');
                    action.type = 'button';
                    action.className = 'btn small';
                    action.textContent = '+';
                    action.addEventListener('click', async function () {
                        action.disabled = true;
                        action.textContent = '…';

                        const result = await postJson('/admin/import/game', {
                            provider: providerSelect.value,
                            ref: item.ref
                        });

                        action.textContent = result.ok ? '✔' : '✗';
                        if (result.ok) {
                            row.classList.add('done');
                            title.textContent = item.title + ' — ' + result.message;
                        } else {
                            action.disabled = false;
                            alert(result.error || 'Error');
                        }
                    });

                    row.append(img, title, year, action);
                    resultsBox.append(row);
                });
            }

            searchInput.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(runSearch, 300);
            });

            providerSelect.addEventListener('change', runSearch);
        }
    });

    /**
     * A content form's game changed (or the form just appeared): the key
     * list shows that game's keys, and the embargo field its most recent
     * embargo; with no game both are hidden. On first sight the form keeps
     * what the page rendered (an edit form's current key and embargo).
     */
    function contentGameChanged(select, firstSight) {
        const form = select.closest('form');
        if (!form) return;

        const keySelect = form.querySelector('[data-content-key]');
        const embargo = form.querySelector('[data-content-embargo]');
        const gameId = parseInt(select.value, 10) || 0;

        if (keySelect && !firstSight) {
            const keep = keySelect.value;
            const none = keySelect.options[0];
            const matching = (window.STREAMORG_KEYS || []).filter(function (k) { return k.game_id === gameId; });

            keySelect.replaceChildren(none);
            matching.forEach(function (k) {
                const option = new Option(k.label, k.id);
                option.selected = String(k.id) === keep;
                keySelect.append(option);
            });
        }

        if (keySelect) {
            keySelect.disabled = !gameId;
            keySelect.closest('label').hidden = !gameId;
        }

        if (embargo) {
            if (!firstSight || embargo.value === '') {
                embargo.value = (window.STREAMORG_EMBARGOES || {})[gameId] || embargo.dataset.default || '';
            }
            embargo.disabled = !gameId;
            const field = embargo.closest('[data-content-embargo-field]');
            if (field) field.hidden = !gameId;
        }
    }

    document.addEventListener('change', function (event) {
        const select = event.target.closest('[data-content-game]');
        if (select) contentGameChanged(select, false);
    });

    /** Picks a value in a select (a picker or a plain one), adding it as a choice with its text when missing. */
    function pickValue(select, value, text) {
        if (!select) return;
        value = String(value || '');
        if (select.tomselect) {
            const ts = select.tomselect;
            if (value === '') { ts.clear(true); return; }
            if (!ts.options[value]) ts.addOption({ [ts.settings.valueField]: value, [ts.settings.labelField]: text });
            ts.setValue(value, true);
            return;
        }
        if (value !== '' && !Array.from(select.options).some(function (o) { return o.value === value; })) select.append(new Option(text, value));
        select.value = value;
    }

    /**
     * "Duplicate": opens the new content form filled with a content's
     * details (title, platform, game, category, key, embargo, length and
     * notes), but not its start, deadline or status: those start fresh.
     */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-content-copy]');
        if (!button) return;

        const from = document.querySelector('#edit-content-' + button.dataset.contentCopy + ' form');
        const to = document.getElementById('add-content');
        const opener = document.querySelector('[data-modal-form="#add-content"]');
        if (!from || !to || !opener) return;

        const field = function (form, name) { return form.querySelector('[name="' + name + '"]'); };
        const chosen = function (name) {
            const select = field(from, name);
            const option = select && select.selectedOptions[0];
            return option ? { value: option.value, text: option.textContent.trim() } : { value: '', text: '' };
        };

        to.reset();
        to.querySelectorAll('select[data-picker]').forEach(function (s) { if (s.tomselect) s.tomselect.clear(true); });

        pickValue(field(to, 'platform'), chosen('platform').value, chosen('platform').text);

        const game = chosen('game_id');
        const gameSelect = field(to, 'game_id');
        pickValue(gameSelect, game.value, game.text);
        if (gameSelect) contentGameChanged(gameSelect, false);

        const category = chosen('category_id');
        pickValue(field(to, 'category_id'), category.value, category.text);

        const key = chosen('game_key_id');
        pickValue(field(to, 'game_key_id'), key.value, key.text);

        ['embargo_until', 'planned_minutes', 'notes'].forEach(function (name) {
            const source = field(from, name);
            const target = field(to, name);
            if (source && target && !target.disabled) target.value = source.value;
        });

        const title = field(to, 'title');
        if (title && field(from, 'title')) {
            title.value = field(from, 'title').value;
            title.dispatchEvent(new Event('input', { bubbles: true }));
        }
        const minutes = field(to, 'planned_minutes');
        if (minutes) minutes.dispatchEvent(new Event('input', { bubbles: true }));

        opener.dataset.modalTitle = button.dataset.modalTitle || opener.dataset.modalTitle;
        opener.click();
        opener.dataset.modalTitle = opener.textContent.trim();
    });

    onPage(function () {
        const contentGame = document.getElementById('content-game');

        document.querySelectorAll('[data-content-game]').forEach(function (select) {
            contentGameChanged(select, true);
        });

        if (contentGame) {

            const keySave = document.getElementById('inline-key-save');

            if (keySave) {
                keySave.addEventListener('click', async function () {
                    const output = document.getElementById('inline-key-result');
                    const gameId = contentGame.value;
                    const code = document.getElementById('inline-key-code').value.trim();

                    if (!gameId || !code) {
                        output.textContent = '!';
                        return;
                    }

                    keySave.disabled = true;
                    output.textContent = '…';

                    const result = await postJson('/keys/quick', {
                        game_id: gameId,
                        game_platform: document.getElementById('inline-key-platform').value,
                        key_platform: document.getElementById('inline-key-source').value,
                        key_type: document.getElementById('inline-key-type').value,
                        content_type: document.getElementById('inline-key-content').value,
                        status: document.getElementById('inline-key-status').value,
                        expires_at: document.getElementById('inline-key-expires').value,
                        key_code: code
                    });

                    keySave.disabled = false;

                    if (!result.ok) {
                        output.textContent = '✗ ' + (result.error || '');
                        return;
                    }

                    const source = document.getElementById('inline-key-source').value;
                    window.STREAMORG_KEYS = window.STREAMORG_KEYS || [];
                    window.STREAMORG_KEYS.push({ id: result.id, game_id: result.game_id, label: result.label, source: source });
                    contentGameChanged(contentGame, false);
                    document.getElementById('content-key').value = String(result.id);
                    sponsorFromKey(contentGame.form, source);

                    document.getElementById('inline-key-code').value = '';
                    output.textContent = '✔';
                });
            }
        }
    });

    /** A key's site becomes the content's sponsor when it is one (it tags titles): picking either fills the other. */
    function sponsorFromKey(form, source) {
        const select = form && form.querySelector('[data-content-sponsor]');
        if (!select || !source || select.value === source || !select.querySelector('option[value="' + source + '"]')) return;

        select.value = source;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /** A new key starts from the content's sponsor. */
    function keySourceFromSponsor(form) {
        const sponsor = form && form.querySelector('[data-content-sponsor]');
        const source = form && form.querySelector('#inline-key-source');
        if (sponsor && source && sponsor.value && source.querySelector('option[value="' + sponsor.value + '"]')) source.value = sponsor.value;
    }

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-inline-key-open]');
        if (opener) keySourceFromSponsor(opener.closest('form'));
    });

    document.addEventListener('change', function (event) {
        const target = event.target;

        if (target.matches && target.matches('[data-content-sponsor]')) {
            keySourceFromSponsor(target.form);
        } else if (target.matches && target.matches('[data-content-key]') && target.value) {
            const key = (window.STREAMORG_KEYS || []).find(function (k) { return String(k.id) === target.value; });
            if (key) sponsorFromKey(target.form, key.source);
        }
    });

    const WHEN_STEP_MIN = 15;
    const WHEN_STEP_MAX = 1440;

    /** A form's "2026-10-26T19:00" as minutes, and back: wall-clock arithmetic, free of time zones. */
    function wallMinutes(value) {
        const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(value || '');
        return m ? Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) / 60000 : null;
    }

    function wallFromMinutes(minutes) {
        const date = new Date(minutes * 60000);
        const pad = function (n) { return String(n).padStart(2, '0'); };
        return date.getUTCFullYear() + '-' + pad(date.getUTCMonth() + 1) + '-' + pad(date.getUTCDate()) + 'T' + pad(date.getUTCHours()) + ':' + pad(date.getUTCMinutes());
    }

    /**
     * A content form's start, length and end kept in step: the end follows
     * the start and the length; typing an end changes the length.
     */
    function syncWhen(box, from) {
        const start = box.querySelector('[data-when-start]');
        const minutes = box.querySelector('[data-when-minutes]');
        const end = box.querySelector('[data-when-end]');
        let length = parseInt(minutes.value, 10);

        if (from === 'end' && start.value && end.value) {
            const span = wallMinutes(end.value) - wallMinutes(start.value);
            if (span >= WHEN_STEP_MIN && span <= WHEN_STEP_MAX) {
                length = span;
                minutes.value = String(span);
            }
        }

        if (from === 'minutes' && !(length >= WHEN_STEP_MIN && length <= WHEN_STEP_MAX)) return;

        if (!(length >= WHEN_STEP_MIN)) length = parseInt(minutes.defaultValue, 10) || 120;
        length = Math.min(WHEN_STEP_MAX, Math.max(WHEN_STEP_MIN, length));
        if (from !== 'minutes') minutes.value = String(length);

        end.disabled = !start.value;
        end.value = start.value ? wallFromMinutes(wallMinutes(start.value) + length) : '';

        const human = box.querySelector('[data-when-human]');
        if (human) human.textContent = Math.floor(length / 60) + 'h' + String(length % 60).padStart(2, '0');
    }

    onPage(function () {
        document.querySelectorAll('[data-when]').forEach(function (box) { syncWhen(box, 'init'); });
    });

    document.addEventListener('input', function (event) {
        const box = event.target.closest && event.target.closest('[data-when]');
        if (!box) return;
        if (event.target.matches('[data-when-minutes]')) syncWhen(box, 'minutes');
        if (event.target.matches('[data-when-start]')) syncWhen(box, 'start');
    });

    document.addEventListener('change', function (event) {
        const box = event.target.closest && event.target.closest('[data-when]');
        if (!box) return;
        if (event.target.matches('[data-when-end]')) syncWhen(box, 'end');
        if (event.target.matches('[data-when-start]')) syncWhen(box, 'start');
        if (event.target.matches('[data-when-minutes]')) syncWhen(box, 'change');
    });

    document.addEventListener('click', async function (event) {
        const step = event.target.closest('[data-when-step]');
        const today = event.target.closest('[data-when-today]');
        const box = (step || today) && (step || today).closest('[data-when]');
        if (!box) return;

        const minutes = box.querySelector('[data-when-minutes]');

        if (step) {
            const now = parseInt(minutes.value, 10) || parseInt(minutes.defaultValue, 10) || 120;
            minutes.value = String(Math.min(WHEN_STEP_MAX, Math.max(WHEN_STEP_MIN, now + parseInt(step.dataset.whenStep, 10))));
            syncWhen(box, 'change');
            minutes.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }

        setBusy(today, true);
        const query = new URLSearchParams({ minutes: minutes.value || '', id: box.dataset.streamId || '' });
        const response = await fetch(url('/content/today-slot') + '?' + query, { headers: { 'Accept': 'application/json' } }).catch(function () { return null; });
        const result = response ? await response.json().catch(function () { return { ok: false }; }) : { ok: false };
        setBusy(today, false);

        if (!result.ok) {
            alert(result.error || 'Error');
            return;
        }

        const start = box.querySelector('[data-when-start]');
        start.value = result.start;
        start.dispatchEvent(new Event('change', { bubbles: true }));
    });

    let chatTimer = null;

    /**
     * The plan-together chat: loads the latest messages, then asks for new
     * ones every few seconds while the page is visible; Enter sends,
     * Shift+Enter breaks the line.
     */
    onPage(function () {
        clearInterval(chatTimer);

        const box = document.querySelector('[data-together-chat]');
        if (!box) return;

        const log = box.querySelector('[data-chat-log]');
        const empty = box.querySelector('[data-chat-empty]');
        const form = box.querySelector('[data-chat-form]');
        let last = 0;
        let lastAuthor = null;
        let busy = false;

        function add(item) {
            const nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 60;
            const row = document.createElement('div');
            row.className = 'chat-msg' + (item.mine ? ' mine' : '') + (lastAuthor === item.name ? ' cont' : '');
            row.dataset.id = item.id;

            const face = document.createElement('span');
            face.className = 'chat-face';
            face.innerHTML = item.avatar;

            const bubble = document.createElement('div');
            bubble.className = 'chat-bubble';
            const head = document.createElement('span');
            head.className = 'chat-head';
            const who = document.createElement('strong');
            who.className = 'pii';
            who.textContent = item.name;
            const at = document.createElement('small');
            at.textContent = item.at;
            head.append(who, ' ', at);
            const text = document.createElement('p');
            text.className = 'chat-text';
            text.textContent = item.body;
            bubble.append(head, text);

            row.append(face, bubble);
            log.append(row);
            lastAuthor = item.name;
            last = Math.max(last, item.id);
            if (empty) empty.hidden = true;
            if (nearBottom || item.mine) log.scrollTop = log.scrollHeight;
        }

        async function load() {
            if (busy || !box.isConnected) return;
            busy = true;

            const query = new URLSearchParams({ id: box.dataset.id, after: String(last) });
            const response = await fetch(url('/collabs/session/messages') + '?' + query, { headers: { 'Accept': 'application/json' } }).catch(function () { return null; });
            const data = response ? await response.json().catch(function () { return { ok: false }; }) : { ok: false };
            busy = false;

            if (data.ok) data.items.forEach(add);
        }

        load().then(function () { log.scrollTop = log.scrollHeight; });
        chatTimer = setInterval(function () {
            if (!box.isConnected) { clearInterval(chatTimer); return; }
            if (document.visibilityState === 'visible') load();
        }, 6000);

        if (!form) return;

        const field = form.querySelector('textarea');
        const fit = function () {
            field.style.height = 'auto';
            field.style.height = Math.min(field.scrollHeight, 160) + 'px';
            field.style.overflowY = field.scrollHeight > 160 ? 'auto' : 'hidden';
        };
        field.addEventListener('input', fit);

        field.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                form.requestSubmit();
            }
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            const body = field.value.trim();
            if (!body) return;

            const button = form.querySelector('button[type="submit"]');
            setBusy(button, true);
            const result = await postJson('/collabs/session/message', { id: box.dataset.id, body: body });
            setBusy(button, false);

            if (!result.ok) {
                alert(result.error || 'Error');
                return;
            }

            field.value = '';
            fit();
            field.focus();
            await load();
        });
    });

    /** Marks a Twitch search result whose game the catalogue already has. */
    function knownBadge(title, item) {
        if (item.source) {
            const source = document.createElement('span');
            source.className = 'badge off result-source';
            source.textContent = item.source;
            title.append(' ', source);
        }

        if (!item.known) return;

        const badge = document.createElement('span');
        badge.className = 'badge';
        badge.textContent = (window.STREAMORG_L || {}).in_catalog || '✔';
        title.append(' ', badge);
    }

    onPage(function () {
        document.querySelectorAll('[data-game-import]').forEach(function (box) {
            const gameSelect = document.querySelector(box.dataset.gameImport);
            const gameSearch = box.querySelector('.game-import-search');
            const resultsBox = box.querySelector('.game-import-results');

            if (!gameSelect || !gameSearch || !resultsBox) return;

            let timer = null;
            let sequence = 0;

            gameSearch.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') event.preventDefault();
            });

            gameSearch.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(async function () {
                    const term = gameSearch.value.trim();

                    if (term.length < 2) {
                        resultsBox.innerHTML = '';
                        return;
                    }

                    const mine = ++sequence;
                    resultsBox.innerHTML = skeletonRows(3);

                    const params = new URLSearchParams({ q: term });
                    const response = await fetch(url('/catalog/search') + '?' + params, {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await response.json().catch(function () { return { ok: false }; });

                    if (mine !== sequence) return;

                    if (!data.ok || !data.results.length) {
                        resultsBox.innerHTML = '<p class="empty">—</p>';
                        return;
                    }

                    resultsBox.innerHTML = '';

                    data.results.slice(0, 8).forEach(function (item) {
                        const row = document.createElement('div');
                        row.className = 'result';

                        const img = document.createElement('img');
                        img.alt = '';
                        img.loading = 'lazy';
                        if (item.image) img.src = item.image;

                        const title = document.createElement('span');
                        title.className = 'title';
                        title.textContent = item.title;
                        knownBadge(title, item);

                        const action = document.createElement('button');
                        action.type = 'button';
                        action.className = 'btn small';
                        action.textContent = '+';
                        action.addEventListener('click', async function () {
                            action.disabled = true;
                            action.textContent = '…';

                            const result = await postJson('/catalog/import', { ref: item.ref });

                            if (!result.ok) {
                                action.disabled = false;
                                action.textContent = '✗';
                                return;
                            }

                            action.textContent = '✔';

                        const imported = {
                            id: result.id,
                            title: result.title,
                            developer: result.developer || null,
                            publisher: result.publisher || null,
                        };

                        rememberGame(imported);
                        setPickerValue(gameSelect, imported);
                        });

                        row.append(img, title, action);
                        resultsBox.append(row);
                    });
                }, 300);
            });
        });
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.twitch-push');
        if (!button) return;

        const T = window.STREAMORG_TWITCH_L || {};
        const id = button.dataset.id;
        let category = '';

        async function render() {
            const body = openModal(T.heading || 'Twitch');
            if (!body) return;
            modalSkeleton(body);

            const params = new URLSearchParams({ id: id, category: category });
            const response = await fetch(url('/content/twitch') + '?' + params, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json().catch(function () { return { ok: false }; });

            body.innerHTML = '';
            modal.querySelector('#modal-title').textContent = T.heading || 'Twitch';

            if (!data.ok) {
                const box = document.createElement('div');
                box.className = 'detail-problems';
                box.textContent = data.error || 'Error';
                body.append(box);
                return;
            }

            const plan = data.plan;
            const el = function (tag, cls, text) {
                const node = document.createElement(tag);
                if (cls) node.className = cls;
                if (text !== undefined) node.textContent = text;
                return node;
            };

            body.append(el('p', 'muted small', (T.channel || '') + ' twitch.tv/' + plan.login));

            section(body, T.title);
            body.append(el('p', 'twitch-title', plan.title));
            const count = el('p', 'small ' + (plan.too_long ? 'twitch-over' : 'muted'),
                plan.title_length + '/' + plan.title_max);
            body.append(count);
            if (plan.too_long) {
                body.append(el('div', 'detail-problems',
                    (T.too_long || '%d/%d').replace('%d', plan.title_length).replace('%d', plan.title_max)));
            }
            body.append(el('p', 'muted small', (T.now || '') + ' ' + (plan.current_title || '—')));

            section(body, T.category);
            const cat = plan.category;

            if (cat.state === 'choose') {
                const select = el('select', 'twitch-category');
                const keep = el('option', '', (T.keep || 'Keep') + ' (' + (plan.current_category || '—') + ')');
                keep.value = 'keep';
                select.append(keep);

                cat.candidates.forEach(function (c) {
                    const option = el('option', '', c.name);
                    option.value = c.id;
                    select.append(option);
                });

                body.append(el('p', 'small', cat.candidates.length
                    ? (T.choose || '') + ' ' + (plan.game_title || '')
                    : (T.none_found || '') + ' ' + (plan.game_title || '')));
                body.append(select);
                category = category || (cat.candidates.length ? cat.candidates[0].id : 'keep');
                select.value = category;
                select.addEventListener('change', function () { category = select.value; });
            } else if (cat.state === 'set') {
                body.append(el('p', 'twitch-title', cat.name));
                body.append(el('p', 'muted small', (T.now || '') + ' ' + (plan.current_category || '—')));
            } else {
                body.append(el('p', 'muted', (T.keep || 'Keep') + ' (' + (plan.current_category || '—') + ')'));
            }

            section(body, T.tags);
            const tags = el('div', 'twitch-tags');

            plan.tags.result.forEach(function (tag) {
                const added = plan.tags.added.indexOf(tag) !== -1;
                const chip = el('span', 'badge ' + (added ? 'ok' : ''), tag);
                if (added) chip.title = T.added || '';
                tags.append(chip);
            });

            plan.tags.removed.forEach(function (tag) {
                const chip = el('span', 'badge twitch-removed', tag);
                chip.title = T.removed || '';
                tags.append(chip);
            });

            if (!plan.tags.result.length && !plan.tags.removed.length) {
                tags.append(el('span', 'muted', T.no_tags || '—'));
            }

            body.append(tags);

            const actions = el('div', 'confirm-actions');
            const cancel = el('button', 'btn', T.cancel || 'Cancel');
            cancel.type = 'button';
            cancel.addEventListener('click', closeModal);

            const send = el('button', 'btn primary', T.send || 'Send');
            send.type = 'button';
            send.disabled = plan.too_long;

            send.addEventListener('click', async function () {
                send.disabled = true;
                send.textContent = '…';

                const result = await postJson('/content/twitch', { id: id, category: category });

                if (!result.ok) {
                    send.disabled = false;
                    send.textContent = T.send || 'Send';
                    const box = el('div', 'detail-problems', result.error || 'Error');
                    actions.before(box);
                    return;
                }

                body.innerHTML = '';
                body.append(el('div', 'flash flash-success', result.message));
                const close = el('button', 'btn', 'OK');
                close.type = 'button';
                close.addEventListener('click', function () {
                    closeModal(true);
                    if (window.Turbo) window.Turbo.visit(location.href, { action: 'replace' });
                });
                body.append(close);
                button.textContent = '✔ ' + (T.heading || '');
            });

            actions.append(cancel, send);
            body.append(actions);
        }

        render();
    });

    const loadedScripts = {};

    function loadScript(src) {
        if (!loadedScripts[src]) {
            loadedScripts[src] = new Promise(function (resolve, reject) {
                const script = document.createElement('script');
                script.src = src;
                script.onload = resolve;
                script.onerror = reject;
                document.head.append(script);
            });
        }

        return loadedScripts[src];
    }

    let planner = null;

    function destroyPlanner() {
        if (!planner) return;
        planner.draggable.destroy();
        planner.calendar.destroy();
        planner = null;
    }

    /** "2026-10-05T20:00:00": the calendar's UTC is the user's wall clock. */
    function wallTime(date) {
        return date.toISOString().slice(0, 19);
    }

    /**
     * A planner event: a dot in the colour of its status, the time and the
     * title (and the games, in the week and day views).
     */
    function plannerEventContent(arg) {
        const props = arg.event.extendedProps;
        const month = arg.view.type === 'dayGridMonth';
        const wrap = document.createElement('div');
        wrap.className = 'planner-event' + (month ? ' is-compact' : '');

        const text = document.createElement('span');
        text.className = 'planner-event-text';

        if (arg.timeText) {
            const time = document.createElement('span');
            time.className = 'planner-event-time';
            time.textContent = (props.together ? '👥 ' : '') + arg.timeText;
            text.append(time);
        }

        const title = document.createElement('span');
        title.className = 'planner-event-title';
        title.textContent = (!arg.timeText && props.together ? '👥 ' : '') + (month && props.games ? props.games : arg.event.title);
        text.append(title);

        if (!month && props.games) {
            const games = document.createElement('small');
            games.className = 'planner-event-games';
            games.textContent = props.games;
            text.append(games);
        }

        wrap.append(text);

        wrap.title = [arg.event.title].concat(props.warnings || []).join(' · ');

        return { domNodes: [wrap] };
    }

    /**
     * A planned stream on the calendar (see PlannedStreamController):
     * in the month view a bar, in the week and day views a tinted band
     * behind its contents with a rail on the left of the day: the rail
     * shows its title and category, opens its form on a click and moves
     * the stream (its contents along) when dragged; its edges resize it.
     * Streams the app made around loose contents (automatic) are dashed
     * until their form is saved. A move or resize that would overlap
     * another stream asks what to do (see liveConflictModal). The
     * "Streams" view lists each stream with its contents.
     */
    function streamLabel(props, title) {
        const labels = (planner && planner.labels) || {};
        const name = title || (props.auto ? labels.auto : labels.untitled) || '';
        return props.category ? name + ' · ' + props.category : name;
    }

    function streamEventContent(arg) {
        if (arg.event.display === 'background') return { domNodes: [] };

        const wrap = document.createElement('div');
        wrap.className = 'planner-stream-label';
        wrap.textContent = (arg.timeText ? arg.timeText + ' ' : '') + streamLabel(arg.event.extendedProps, arg.event.title);
        return { domNodes: [wrap] };
    }

    /** The calendar date and time under a point of the week or day grid, as wall-clock milliseconds (snapped to 15 minutes). */
    function gridTimeAt(x, y) {
        const under = document.elementsFromPoint(x, y);
        if (!under.length || !under[0].closest('.fc-timegrid-body') || under[0].closest('.planner-stream-ghost')) return null;
        const col = under.find(function (el) { return el.matches && el.matches('.fc-timegrid-col[data-date]'); });
        const lane = under.find(function (el) { return el.matches && el.matches('.fc-timegrid-slot-lane[data-time]'); });
        if (!col || !lane) return null;

        const box = lane.getBoundingClientRect();
        const hm = lane.dataset.time.split(':');
        const slot = planner && planner.slotMinutes ? planner.slotMinutes : 30;
        const minutes = parseInt(hm[0], 10) * 60 + parseInt(hm[1], 10) + Math.max(0, Math.min(1, (y - box.top) / box.height)) * slot;
        const snapped = Math.round(minutes / 15) * 15;

        return Date.parse(col.dataset.date + 'T00:00:00Z') + snapped * 60000;
    }

    let streamMoving = false;
    let calendarSaves = 0;

    /** Fades a small loader in over the calendar while a change of it is being saved, or the calendar reloads after one. */
    function calendarSaving(on) {
        calendarSaves = Math.max(0, calendarSaves + (on ? 1 : -1));
        const box = document.getElementById('planner-calendar');
        if (box) box.classList.toggle('is-saving', calendarSaves > 0);
    }

    /** postJson for a calendar change, with the loader shown meanwhile. */
    async function plannerPost(path, data) {
        calendarSaving(true);
        try {
            return await postJson(path, data);
        } finally {
            calendarSaving(false);
        }
    }

    /** The viewport y of a wall time of day (minutes) in the week and day views' grid, from its slot rows. */
    function gridY(minutes) {
        const lanes = document.querySelectorAll('#planner-calendar .fc-timegrid-slot-lane[data-time]');
        if (!lanes.length) return null;
        const slot = planner && planner.slotMinutes ? planner.slotMinutes : 30;
        for (const lane of lanes) {
            const hm = lane.dataset.time.split(':');
            const from = parseInt(hm[0], 10) * 60 + parseInt(hm[1], 10);
            if (minutes < from + slot) {
                const box = lane.getBoundingClientRect();
                return box.top + Math.max(0, minutes - from) / slot * box.height;
            }
        }
        return lanes[lanes.length - 1].getBoundingClientRect().bottom;
    }

    /**
     * Where a span of wall time would sit in the week or day view: one box
     * per visible day column it covers, clipped to the scrolling grid.
     *
     * @return {Array<{left:number, top:number, width:number, height:number, from:number, to:number}>}
     */
    function gridBoxes(from, to) {
        const scroller = document.querySelector('#planner-calendar .fc-timegrid-body');
        const area = scroller ? scroller.closest('.fc-scroller') || scroller : null;
        const clip = area ? area.getBoundingClientRect() : null;
        const boxes = [];
        for (let day = from - (from % 86400000); day < to; day += 86400000) {
            const col = document.querySelector('#planner-calendar .fc-timegrid-col[data-date="' + new Date(day).toISOString().slice(0, 10) + '"]');
            if (!col) continue;
            const a = Math.max(from, day);
            const b = Math.min(to, day + 86400000);
            let top = gridY((a - day) / 60000);
            let bottom = gridY((b - day) / 60000);
            if (top === null || bottom === null) continue;
            if (clip) {
                top = Math.max(top, clip.top);
                bottom = Math.min(bottom, clip.bottom);
            }
            if (bottom <= top) continue;
            const box = col.getBoundingClientRect();
            boxes.push({ left: box.left + 2, width: box.width - 4, top: top, height: bottom - top, from: a, to: b });
        }
        return boxes;
    }

    /** The other streams on the calendar, as [start, end) in wall milliseconds, with their keys. */
    function otherStreams(key) {
        if (!planner) return [];
        return planner.calendar.getEvents().filter(function (e) {
            return e.extendedProps.kind === 'stream' && e.extendedProps.key !== key && e.end;
        }).map(function (e) { return { key: e.extendedProps.key, start: e.start.getTime(), end: e.end.getTime() }; });
    }

    /** Marks the streams a dragged one would overlap at a start (they will be asked about on dropping it). */
    function markOverlaps(start, length, others) {
        const hit = {};
        if (start !== null) {
            others.forEach(function (o) { if (start < o.end && start + length > o.start) hit[o.key] = true; });
        }
        document.querySelectorAll('#planner-calendar [data-stream-key]').forEach(function (band) {
            band.classList.toggle('is-overlapped', !!hit[band.dataset.streamKey]);
        });
        return Object.keys(hit).length > 0;
    }

    /** "2030-01-05T20:30" as "05/01 20:30". */
    function shortWall(ms) {
        const w = wallTime(new Date(ms));
        return w.slice(8, 10) + '/' + w.slice(5, 7) + ' ' + w.slice(11, 16);
    }

    /**
     * The whole stream, contents included, drawn where a move would put it
     * (week and day views); returns a function that redraws it at another
     * start and one that removes it.
     */
    function streamPreview(event) {
        const props = event.extendedProps;
        const length = event.end.getTime() - event.start.getTime();
        const parts = [];

        const clear = function () {
            parts.splice(0).forEach(function (part) { part.remove(); });
        };

        const draw = function (start, overlapping) {
            clear();
            const shift = start - event.start.getTime();
            gridBoxes(start, start + length).forEach(function (box, index) {
                const part = document.createElement('div');
                part.className = 'planner-stream-preview' + (overlapping ? ' is-overlapping' : '');
                part.style.left = box.left + 'px';
                part.style.top = box.top + 'px';
                part.style.width = box.width + 'px';
                part.style.height = box.height + 'px';
                if (index === 0) {
                    const label = document.createElement('span');
                    label.className = 'planner-stream-preview-label';
                    label.textContent = shortWall(start) + ' · ' + streamLabel(props, event.title);
                    part.append(label);
                }
                (props.items || []).forEach(function (item) {
                    const a = Date.parse(item.start + 'Z') + shift;
                    const b = Date.parse(item.end + 'Z') + shift;
                    if (b <= box.from || a >= box.to) return;
                    const day = box.from - (box.from % 86400000);
                    const top = gridY((Math.max(a, box.from) - day) / 60000);
                    const bottom = gridY((Math.min(b, box.to) - day) / 60000);
                    if (top === null || bottom === null) return;
                    const block = document.createElement('span');
                    block.className = 'planner-stream-preview-item';
                    block.style.top = Math.max(0, top - box.top) + 'px';
                    block.style.height = Math.max(6, Math.min(bottom, box.top + box.height) - Math.max(top, box.top)) + 'px';
                    block.textContent = item.title || '';
                    part.append(block);
                });
                document.body.append(part);
                parts.push(part);
            });
        };

        return { draw: draw, clear: clear };
    }

    function streamRail(info) {
        const props = info.event.extendedProps;
        info.el.dataset.streamKey = props.key;
        const rail = document.createElement('button');
        rail.type = 'button';
        rail.className = 'planner-stream-rail';
        const hint = planner && planner.labels ? (props.auto ? planner.labels.auto_hint + ' ' + planner.labels.rail_hint : planner.labels.rail_hint) : '';
        rail.title = streamLabel(props, info.event.title) + (hint ? ' · ' + hint : '');
        const text = document.createElement('span');
        text.textContent = streamLabel(props, info.event.title);
        rail.append(text);
        info.el.append(rail);

        let moved = false;

        rail.addEventListener('click', function (event) {
            event.stopPropagation();
            if (moved) {
                moved = false;
                return;
            }
            openStreamForm({ key: props.key });
        });

        rail.addEventListener('mousedown', function (event) { event.stopPropagation(); });
        rail.addEventListener('touchstart', function (event) { event.stopPropagation(); }, { passive: true });

        if (info.isStart) streamEdge(info, 'start');
        if (info.isEnd) streamEdge(info, 'end');

        rail.addEventListener('pointerdown', function (down) {
            down.preventDefault();
            if (down.button !== 0) return;
            if (streamMoving) {
                moved = true;
                return;
            }
            rail.setPointerCapture(down.pointerId);

            const from = gridTimeAt(down.clientX, down.clientY);
            const length = info.event.end.getTime() - info.event.start.getTime();
            const others = otherStreams(props.key);
            const preview = streamPreview(info.event);
            const segments = document.querySelectorAll('#planner-calendar [data-stream-key="' + CSS.escape(props.key) + '"]');
            let target = null;
            moved = false;

            const end = function () {
                rail.removeEventListener('pointermove', follow);
                rail.removeEventListener('pointerup', drop);
                rail.removeEventListener('pointercancel', cancel);
                rail.removeEventListener('lostpointercapture', cancel);
                document.removeEventListener('keydown', escape);
                preview.clear();
                markOverlaps(null, 0, []);
                segments.forEach(function (segment) { segment.classList.remove('is-dragging'); });
            };

            const follow = function (move) {
                if (!moved && Math.abs(move.clientY - down.clientY) + Math.abs(move.clientX - down.clientX) < 6) return;
                if (!moved) {
                    moved = true;
                    segments.forEach(function (segment) { segment.classList.add('is-dragging'); });
                }
                const at = gridTimeAt(move.clientX, move.clientY);
                if (at !== null && from !== null) target = info.event.start.getTime() + (at - from);
                if (target === null) {
                    preview.clear();
                    return;
                }
                preview.draw(target, markOverlaps(target, length, others));
            };

            const cancel = function () {
                end();
                target = null;
            };

            const escape = function (key) {
                if (key.key === 'Escape') cancel();
            };

            const drop = async function () {
                end();
                if (!moved || target === null || target === info.event.start.getTime()) return;

                streamMoving = true;
                const payload = new URLSearchParams({ key: props.key, start: wallTime(new Date(target)) });
                const send = function (data) { return plannerPost('/content/stream/move', data); };
                const result = await settleConflicts(await send(payload), payload, send);
                streamMoving = false;

                if (!result.ok && !result.cancelled) calendarError(result.error);
                if (planner) planner.calendar.refetchEvents();
            };

            rail.addEventListener('pointermove', follow);
            rail.addEventListener('pointerup', drop);
            rail.addEventListener('pointercancel', cancel);
            rail.addEventListener('lostpointercapture', cancel);
            document.addEventListener('keydown', escape);
        });
    }

    /**
     * A planned stream's top or bottom edge in the week and day views:
     * dragged, it changes when the stream starts or ends (its contents stay
     * where they are; the server moves an edge that would cut a content to
     * that content's nearer end), snapped to 15 minutes; the band follows
     * the pointer in its own day column and a label shows the new time.
     * The handle lives in the day column above the contents, just outside
     * the band, shown while the stream is hot (see placeEdges).
     */
    function streamEdge(info, side) {
        const event = info.event;
        const edge = document.createElement('span');
        edge.className = 'planner-stream-edge is-' + side;
        edge.title = (planner && planner.labels.resize_hint) || '';
        edge.dataset.side = side;
        const frame = info.el.closest('.fc-timegrid-col-frame');
        if (!frame) return;
        frame.append(edge);
        info.el.streamEdges = (info.el.streamEdges || []).concat([edge]);
        edge.streamBand = info.el;

        edge.addEventListener('mousedown', function (e) { e.stopPropagation(); });
        edge.addEventListener('click', function (e) { e.stopPropagation(); });
        edge.addEventListener('pointerdown', function (down) {
            down.preventDefault();
            down.stopPropagation();
            if (down.button !== 0 || streamMoving) return;
            edge.setPointerCapture(down.pointerId);
            info.el.classList.add('is-resizing');

            const col = info.el.closest('.fc-timegrid-col');
            const box = info.el.getBoundingClientRect();
            const inset = { top: info.el.style.top, bottom: info.el.style.bottom };
            let target = null;
            let ghost = null;

            const end = function () {
                edge.removeEventListener('pointermove', follow);
                edge.removeEventListener('pointerup', drop);
                edge.removeEventListener('pointercancel', cancel);
                edge.removeEventListener('lostpointercapture', cancel);
                document.removeEventListener('keydown', escape);
                info.el.classList.remove('is-resizing');
                if (ghost) ghost.remove();
                ghost = null;
            };

            const restore = function () {
                info.el.style.top = inset.top;
                info.el.style.bottom = inset.bottom;
                placeEdges(info.el);
            };

            const follow = function (move) {
                const at = gridTimeAt(move.clientX, move.clientY);
                if (at === null) return;
                const least = 15 * 60000;
                target = side === 'end' ? Math.max(at, event.start.getTime() + least) : Math.min(at, event.end.getTime() - least);

                if (!ghost) {
                    ghost = document.createElement('div');
                    ghost.className = 'planner-stream-ghost';
                    ghost.textContent = streamLabel(event.extendedProps, event.title);
                    document.body.append(ghost);
                }
                ghost.style.left = move.clientX + 12 + 'px';
                ghost.style.top = move.clientY + 12 + 'px';
                ghost.dataset.when = wallTime(new Date(target)).slice(0, 16).replace('T', ' ');

                const sameColumn = col && col.contains(document.elementsFromPoint(move.clientX, move.clientY).find(function (el) {
                    return el.matches && el.matches('.fc-timegrid-col');
                }) || null);
                if (!sameColumn) return;

                const parent = info.el.offsetParent ? info.el.offsetParent.getBoundingClientRect() : box;
                const area = col.getBoundingClientRect();
                const y = Math.max(area.top, Math.min(area.bottom, move.clientY));
                if (side === 'end') {
                    info.el.style.bottom = parent.bottom - Math.max(y, box.top + 6) + 'px';
                } else {
                    info.el.style.top = Math.min(y, box.bottom - 6) - parent.top + 'px';
                }
                placeEdges(info.el);
            };

            const cancel = function () {
                end();
                restore();
                target = null;
            };

            const escape = function (key) {
                if (key.key === 'Escape') cancel();
            };

            const drop = async function () {
                end();
                const old = side === 'end' ? event.end.getTime() : event.start.getTime();
                if (target === null || target === old) {
                    restore();
                    return;
                }

                const start = side === 'start' ? new Date(target) : event.start;
                const finish = side === 'end' ? new Date(target) : event.end;

                streamMoving = true;
                const payload = new URLSearchParams({ id: event.extendedProps.key.slice(1), start: wallTime(start), end: wallTime(finish) });
                const send = function (data) { return plannerPost('/content/stream/resize', data); };
                const result = await settleConflicts(await send(payload), payload, send);
                streamMoving = false;

                if (!result.ok) {
                    restore();
                    if (!result.cancelled) calendarError(result.error);
                } else if (result.notice) {
                    calendarError(result.notice, streamLabel(event.extendedProps, event.title), true);
                }
                if (planner) planner.calendar.refetchEvents();
            };

            edge.addEventListener('pointermove', follow);
            edge.addEventListener('pointerup', drop);
            edge.addEventListener('pointercancel', cancel);
            edge.addEventListener('lostpointercapture', cancel);
            document.addEventListener('keydown', escape);
        });
    }

    /**
     * Puts a band's edge handles just outside its top and bottom, in its
     * day column. The start handle moves just inside the band when a
     * content's own resize handle sits right above it (a content ending
     * where the stream starts), so both stay reachable; where two streams
     * touch, both handles are thin (is-tight) and leave the contents'
     * edges free.
     */
    function placeEdges(band) {
        (band.streamEdges || []).forEach(function (edge) {
            const frame = edge.parentElement;
            if (!frame || !band.isConnected) {
                edge.remove();
                return;
            }
            const box = band.getBoundingClientRect();
            const base = frame.getBoundingClientRect();
            const touching = Array.from(frame.querySelectorAll('.planned-stream')).some(function (other) {
                if (other === band) return false;
                const r = other.getBoundingClientRect();
                return edge.dataset.side === 'start' ? Math.abs(r.bottom - box.top) < 3 : Math.abs(r.top - box.bottom) < 3;
            });
            edge.classList.toggle('is-tight', touching);
            if (edge.dataset.side !== 'start') {
                edge.style.top = (touching ? box.bottom - base.top - 3 : box.bottom - base.top - 2) + 'px';
                return;
            }
            const covers = touching || Array.from(frame.querySelectorAll('.fc-event-resizer-end')).some(function (handle) {
                const r = handle.closest('.fc-event').getBoundingClientRect();
                return r.bottom > box.top - 14 && r.bottom <= box.top + 4;
            });
            edge.style.top = (covers ? box.top - base.top : box.top - base.top - 10) + 'px';
        });
    }

    /** Opens a stream's form in the modal: { key } for one on the calendar, { start, end } or { day } for a new one. */
    async function openStreamForm(params) {
        const body = openModal('', true);
        if (!body) return;
        modalSkeleton(body);

        const response = await fetch(url('/content/stream/form') + '?' + new URLSearchParams(params), { headers: { 'Accept': 'text/html' } });
        if (!response.ok) {
            body.textContent = (await response.json().catch(function () { return {}; })).error || 'Error';
            return;
        }

        body.innerHTML = await response.text();
        const form = body.querySelector('[data-stream-form]');
        modal.querySelector('#modal-title').textContent = form.dataset.title;
        form.querySelectorAll('select[data-picker]').forEach(initPicker);
        form.querySelectorAll('[data-title-editor]').forEach(titleEditor);
        form.querySelectorAll('[data-tag-picker]').forEach(tagPicker);
        syncSuggestions(form);
    }

    /**
     * A stream's Twitch tags as chips: suggestions from the channel, past
     * streams and the category picked in the same form (see TwitchTags),
     * each saying where it comes from, and any other tag typed in. Twitch
     * takes letters and digits only, up to a number of tags; the field
     * still sends them as one comma-separated value. Enter in it adds a
     * tag, never sends the form.
     */
    function tagPicker(input) {
        if (input.tomselect || !window.TomSelect) return;

        const form = input.form;
        const category = form && form.querySelector('select[name="category_id"]');
        const max = Number(input.dataset.max) || 10;
        const valid = new RegExp('^[\\p{L}\\p{N}]{1,' + (Number(input.dataset.tagLength) || 25) + '}$', 'u');
        const sources = { channel: input.dataset.sourceChannel, history: input.dataset.sourceHistory, category: input.dataset.sourceCategory };
        input.value = input.value.split(',').map(function (t) { return t.trim(); }).filter(Boolean).join(',');
        const clean = function (text) { return text.trim().replace(/^#+/, ''); };
        const chosen = function (text) {
            const wanted = clean(text).toLocaleLowerCase();
            return picker.items.some(function (item) { return item.toLocaleLowerCase() === wanted; });
        };

        const picker = new window.TomSelect(input, {
            plugins: { remove_button: { title: (window.STREAMORG_L || {}).picker_clear || '' } },
            delimiter: ',',
            persist: false,
            maxItems: max,
            valueField: 'id',
            labelField: 'name',
            searchField: ['name'],
            preload: 'focus',
            create: function (text) { return { id: clean(text), name: clean(text) }; },
            createFilter: function (text) { return valid.test(clean(text)) && !chosen(text); },
            shouldLoad: function () { return true; },
            load: async function (query, done) {
                const params = new URLSearchParams({ q: query, category: category ? category.value : '' });
                try {
                    const response = await fetch(url('/pickers/twitch-tags?') + params, { headers: { Accept: 'application/json' } });
                    const data = await response.json();
                    done(data.items || []);
                } catch (e) {
                    done();
                }
            },
            render: {
                option: function (item, escape) {
                    const from = sources[item.source];
                    return '<div class="tag-option"><span>' + escape(item.name) + '</span>'
                        + (from ? '<small class="picker-sub">' + escape(from) + '</small>' : '') + '</div>';
                },
                option_create: function (data, escape) {
                    return '<div class="create">' + escape((input.dataset.add || '%s').replace('%s', data.input)) + '</div>';
                },
                no_results: function () { return ''; },
            },
            onItemAdd: function (value) {
                const twin = this.items.find(function (item) { return item !== value && item.toLocaleLowerCase() === String(value).toLocaleLowerCase(); });
                if (twin) this.removeItem(value, true);
                if (this.items.length >= max) this.close();
            },
        });

        picker.wrapper.classList.add('chip-picker');

        picker.control_input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });

        picker.wrapper.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && picker.control_input.value.trim() !== '' && chosen(picker.control_input.value)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                picker.setTextboxValue('');
                warn.hidden = true;
            }
        }, true);

        const hint = document.createElement('small');
        hint.className = 'muted tag-full';
        hint.textContent = input.dataset.full || '';
        const showFull = function () { hint.hidden = picker.items.length < max; };
        const warn = document.createElement('small');
        warn.className = 'tag-invalid';
        warn.hidden = true;
        picker.wrapper.after(hint, warn);
        picker.on('change', showFull);
        picker.on('type', function (text) {
            const typed = clean(text || '');
            if (typed === '') {
                warn.hidden = true;
            } else if (chosen(typed)) {
                warn.textContent = input.dataset.twice || '';
                warn.hidden = !warn.textContent;
            } else if (!valid.test(typed)) {
                warn.textContent = (input.dataset.invalid || '').replace('%s', typed);
                warn.hidden = !warn.textContent;
            } else {
                warn.hidden = true;
            }
        });
        picker.on('blur', function () { warn.hidden = true; });
        showFull();

        if (category) {
            category.addEventListener('change', function () {
                picker.clearOptions();
                picker.loadedSearches = {};
            });
        }
    }

    /** Stream form: a suggestion hides while its field already holds it. */
    function syncSuggestions(form) {
        form.querySelectorAll('[data-fill-title], [data-fill-pin]').forEach(function (button) {
            const field = button.dataset.fillTitle !== undefined
                ? form.querySelector('[data-title-input]')
                : form.querySelector('textarea[name="pin_message"]');
            const wanted = button.dataset.fillTitle !== undefined ? button.dataset.fillTitle : button.dataset.fillPin;
            button.hidden = !!field && field.value.trim() === wanted.trim();
        });
    }

    document.addEventListener('input', function (event) {
        const form = event.target.closest && event.target.closest('[data-stream-form]');
        if (form && event.target.matches('[data-title-input], textarea[name="pin_message"]')) syncSuggestions(form);
    });

    /** Stream form: the latest stream's title or fixed message, filled in with a click. */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-fill-title], [data-fill-pin]');
        if (!button) return;
        const form = button.closest('form');

        if (button.dataset.fillTitle !== undefined) {
            const title = form.querySelector('[data-title-input]');
            title.value = button.dataset.fillTitle;
            title.dispatchEvent(new Event('input', { bubbles: true }));
            title.focus();
            return;
        }

        const toggle = form.querySelector('[data-pin-toggle]');
        if (toggle && !toggle.checked) {
            toggle.checked = true;
            toggle.dispatchEvent(new Event('change', { bubbles: true }));
        }
        const message = form.querySelector('textarea[name="pin_message"]');
        message.value = button.dataset.fillPin;
        message.dispatchEvent(new Event('input', { bubbles: true }));
        message.focus();
    });

    document.addEventListener('invalid', function (event) {
        const form = event.target.closest && event.target.closest('[data-stream-form]');
        if (form) form.querySelectorAll('.form-error').forEach(function (box) { box.remove(); });
    }, true);

    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('[data-stream-form]');
        if (!form) return;
        event.preventDefault();
        form.querySelectorAll('.form-error').forEach(function (box) { box.remove(); });

        const data = new URLSearchParams(new FormData(form));
        const send = async function (payload) {
            setModalSending(true);
            try {
                return await postJson('/content/stream', payload);
            } finally {
                setModalSending(false);
            }
        };
        const result = await settleConflicts(await send(data), data, send);

        if (!result.ok && result.cancelled) return;

        if (!result.ok) {
            form.querySelectorAll('.form-error').forEach(function (box) { box.remove(); });
            const box = document.createElement('p');
            box.className = 'flash flash-error form-error';
            box.textContent = result.error || 'Error';
            form.prepend(box);
            box.scrollIntoView({ block: 'nearest' });
            return;
        }

        closeModal();
        if (result.notice && !planner) {
            streamResult(form.dataset.title, result.notice);
            return;
        }
        refreshStreams();
        if (result.notice) calendarError(result.notice, form.dataset.title, true);
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-stream-delete]');
        if (!button) return;

        const form = button.closest('[data-stream-form]');
        if (!await confirmModal(form.dataset.title, form.dataset.confirmDelete, false)) return;

        const result = await postJson('/content/stream/delete', { id: button.dataset.streamDelete });
        if (!result.ok) {
            alert(result.error || 'Error');
            return;
        }

        refreshStreams();
    });

    /** After a stream changes: the calendar fetches its events again; any other page (the home panel) reloads. */
    function refreshStreams() {
        if (planner) {
            planner.calendar.refetchEvents();
        } else if (window.Turbo) {
            window.Turbo.visit(location.href, { action: 'replace' });
        }
    }

    /** A short result in the modal, with OK reloading the page. */
    function streamResult(title, message, warning) {
        const body = openModal(title);
        if (!body) return;

        const box = document.createElement('div');
        box.className = 'flash ' + (warning ? 'flash-warning' : 'flash-success');
        box.textContent = message;
        const ok = document.createElement('button');
        ok.type = 'button';
        ok.className = 'btn';
        ok.textContent = 'OK';
        ok.addEventListener('click', function () {
            closeModal(true);
            refreshStreams();
        });
        body.append(box, ok);
    }

    /**
     * The plan-together time forms: under the time, who in the plan has
     * other content then (only that they are busy), asked again as the
     * time or length changes.
     */
    onPage(function () {
        document.querySelectorAll('[data-together-busy]').forEach(function (line) {
            const form = line.closest('form');
            if (!form) return;
            let timer = null;
            let sequence = 0;

            const check = function () {
                clearTimeout(timer);
                timer = setTimeout(async function () {
                    const start = form.querySelector('[data-when-start]');
                    const minutes = form.querySelector('[data-when-minutes]');
                    const mine = ++sequence;
                    if (!start || !start.value) {
                        line.textContent = '';
                        return;
                    }
                    const query = new URLSearchParams({ start: start.value, minutes: minutes ? minutes.value : '' });
                    const response = await fetch(line.dataset.togetherBusy + '&' + query, { headers: { 'Accept': 'application/json' } });
                    const answer = await response.json().catch(function () { return {}; });
                    if (mine !== sequence) return;
                    line.textContent = answer.text || '';
                    line.classList.toggle('is-busy', !!answer.busy);
                    line.classList.toggle('muted', !answer.busy);
                }, 250);
            };

            form.addEventListener('input', check);
            form.addEventListener('change', check);
            form.addEventListener('click', function (event) {
                if (event.target.closest('[data-when-today], [data-when-step]')) setTimeout(check, 50);
            });
            check();
        });
    });

    /** "Reopen" on an archived content: the server reopens a cancelled one or copies a finished one, then the page reloads. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-content-reopen]');
        if (!button) return;
        button.disabled = true;
        const result = await postJson('/content/reopen', { id: button.dataset.contentReopen });
        if (!result.ok) {
            button.disabled = false;
            calendarError(result.error);
            return;
        }
        window.location.reload();
    });

    /**
     * A content's games, to present them on stream: opened from the home
     * panel's cards in the modal; "Check price" asks Steam for the price
     * now (never on its own).
     */
    document.addEventListener('click', async function (event) {
        const open = event.target.closest('[data-game-info]');
        if (open) {
            event.preventDefault();
            const body = openModal(open.title || '', true);
            if (!body) return;
            modalSkeleton(body);
            modal.querySelector('#modal-title').textContent = open.textContent.trim();
            const response = await fetch(url('/content/game-info') + '?id=' + encodeURIComponent(open.dataset.gameInfo), { headers: { 'Accept': 'text/html' } });
            body.innerHTML = response.ok ? await response.text() : '';
            if (!response.ok) body.textContent = 'Error';
            const names = [...body.querySelectorAll('.game-info-game h3')].map(function (h) { return h.textContent.trim(); });
            if (names.length) modal.querySelector('#modal-title').textContent = names.join(' + ');
            return;
        }

        const ask = event.target.closest('[data-game-price]');
        if (!ask) return;

        const box = ask.closest('[data-game-price-box]');
        const text = box.querySelector('[data-game-price-text]');
        ask.disabled = true;
        text.textContent = '…';
        const result = await postJson('/content/game-price', { game: ask.dataset.gamePrice });
        ask.disabled = false;
        text.textContent = '';

        if (!result.ok) {
            text.textContent = result.error || 'Error';
            return;
        }

        const price = document.createElement('strong');
        price.textContent = result.text;
        text.append(price);
        if (result.regular) {
            const was = document.createElement('s');
            was.className = 'muted';
            was.textContent = result.regular;
            const off = document.createElement('span');
            off.className = 'badge';
            off.textContent = '−' + result.discount + '%';
            text.append(' ', was, ' ', off);
        }
        const when = document.createElement('small');
        when.className = 'muted';
        when.textContent = ' ' + result.checked;
        text.append(when);
    });

    /** A calendar change sent to others as a proposal: said in the modal, the item where it was. */
    function calendarNotice(message) {
        calendarError(message, (planner && planner.labels.proposed) || '', true);
    }

    /** A calendar change the server refused: its reason in the modal, the calendar as it was. */
    function calendarError(message, title, info) {
        const body = openModal(title || (planner && planner.labels.refused) || '');
        if (!body) {
            alert(message);
            return;
        }

        const box = document.createElement('div');
        box.className = 'flash ' + (info ? 'flash-success' : 'flash-warning');
        box.textContent = message || 'Error';
        const ok = document.createElement('button');
        ok.type = 'button';
        ok.className = 'btn';
        ok.textContent = 'OK';
        ok.addEventListener('click', function () { closeModal(); });
        body.append(box, ok);
        ok.focus();
    }

    /**
     * The home panel: a stream's Edit opens its form (buttons in a
     * stream's bar never open or close its box); "Send stream to
     * Twitch" sends its own title, category and tags; "Finish content"
     * ends the live content and hands Twitch back to the stream; "Next"
     * does the same, then opens "Send to Twitch" for the stream's next
     * content.
     */
    document.addEventListener('click', async function (event) {
        if (event.target.closest('summary.today-stream-bar button')) event.preventDefault();

        const edit = event.target.closest('[data-stream-edit]');
        if (edit) {
            openStreamForm({ key: edit.dataset.streamEdit });
            return;
        }

        const send = event.target.closest('[data-stream-twitch]');
        if (send) {
            send.disabled = true;
            const result = await postJson('/content/stream/twitch', { id: send.dataset.streamTwitch });
            send.disabled = false;
            streamResult(send.textContent.trim(), result.ok ? result.message : (result.error || 'Error'), !result.ok);
            return;
        }

        const finish = event.target.closest('[data-content-finish]');
        if (!finish) return;

        finish.disabled = true;
        const result = await postJson('/content/finish', { id: finish.dataset.contentFinish });
        finish.disabled = false;

        if (!result.ok) {
            streamResult(finish.textContent.trim(), result.error || 'Error', true);
            return;
        }

        if (finish.hasAttribute('data-then-next') && result.next && !result.warning) {
            const push = document.createElement('button');
            push.type = 'button';
            push.className = 'twitch-push';
            push.dataset.id = result.next;
            push.hidden = true;
            document.body.append(push);
            push.click();
            push.remove();
            return;
        }

        streamResult(finish.textContent.trim(), result.message, result.warning);
    });

    /**
     * The home page's missing-permissions notice also comes up as a popup,
     * once per version: showing it stores the version (notice.scopes), so
     * it waits for the next release; the notice itself stays on the page
     * until the permissions are given.
     */
    onPage(function () {
        const notice = document.querySelector('[data-scope-popup]');
        if (!notice) return;

        const version = notice.dataset.scopePopup;
        notice.removeAttribute('data-scope-popup');

        const copy = notice.cloneNode(true);
        const title = copy.querySelector('h2');
        const body = openModal(title ? title.textContent : '', false);
        if (!body) return;
        if (title) title.remove();
        copy.classList.remove('card');
        copy.classList.add('scope-popup');
        body.append(copy);

        postJson('/preferences', { key: 'notice.scopes', value: JSON.stringify([version]) });
        if (window.STREAMORG_PREFS) window.STREAMORG_PREFS['notice.scopes'] = [version];
    });

    onPage(async function () {
        const root = document.querySelector('[data-planner]');
        if (!root) return;

        destroyPlanner();

        try {
            await loadScript(root.dataset.fcSrc);
            if (root.dataset.fcLocaleSrc) await loadScript(root.dataset.fcLocaleSrc);
        } catch (e) {
            return;
        }

        if (!root.isConnected || !window.FullCalendar) return;

        const L = window.STREAMORG_L || {};
        const backlog = root.querySelector('#planner-backlog');
        const list = backlog.querySelector('.backlog-list');
        const schedule = JSON.parse(root.dataset.schedule || '{}');
        const defaultStart = root.dataset.defaultStart || '20:00';
        const contentMinutes = parseInt(root.dataset.contentMinutes, 10) || 120;
        const streamLabels = JSON.parse(root.dataset.streamLabels || '{}');

        /** "HH:MM" from the stream schedule for a calendar date (UTC wall time). */
        function scheduledStart(date) {
            const weekday = date.getUTCDay() || 7;
            return (schedule[weekday] && schedule[weekday].start) || defaultStart;
        }

        /** The schedule as FullCalendar business hours: off-hours are shaded. */
        function businessHours() {
            const hours = [];

            Object.keys(schedule).forEach(function (weekday) {
                const day = schedule[weekday];
                const dow = parseInt(weekday, 10) % 7;
                let end = day.end;

                if (!end) {
                    const h = Math.min(parseInt(day.start, 10) + 2, 24);
                    end = String(h).padStart(2, '0') + day.start.slice(2);
                }

                if (end > day.start) {
                    hours.push({ daysOfWeek: [dow], startTime: day.start, endTime: end });
                } else {
                    hours.push({ daysOfWeek: [dow], startTime: day.start, endTime: '24:00' });
                    if (end !== '00:00') hours.push({ daysOfWeek: [(dow + 1) % 7], startTime: '00:00', endTime: end });
                }
            });

            return hours.length ? hours : false;
        }

        function refreshBacklog() {
            const items = list.querySelectorAll('.backlog-item').length;
            backlog.querySelector('[data-backlog-count]').textContent = '(' + items + ')';
            list.querySelector('.backlog-empty').classList.toggle('hidden', items > 0);
        }

        /** Keeps the content list under the calendar in step. */
        function updateListRow(id, label) {
            const cell = document.querySelector('tr[data-content-id="' + id + '"] td[data-col="scheduled"]');
            if (!cell) return;

            if (label) {
                cell.textContent = label;
            } else {
                cell.innerHTML = '';
                const badge = document.createElement('span');
                badge.className = 'badge';
                badge.textContent = L.undated || '—';
                cell.append(badge);
            }
        }

        function backlogItem(item) {
            const props = item.extendedProps || {};
            const el = document.createElement('div');
            el.className = 'backlog-item undated-row';
            el.dataset.id = item.id;
            el.dataset.event = JSON.stringify(item);

            if (props.art) {
                el.setAttribute('data-row-art', '');
                el.style.setProperty('--row-art', 'url("' + props.art + '")');
            }

            const text = document.createElement('span');
            text.className = 'undated-open';
            const game = document.createElement('small');
            game.className = 'undated-game';
            game.textContent = props.games || (window.STREAMORG_L || {}).no_games || '—';
            const title = document.createElement('strong');
            title.className = 'undated-title';
            title.textContent = item.title;
            text.append(game, title);
            el.append(text);

            if (props.deadlineShort) {
                const due = document.createElement('span');
                due.className = 'badge undated-due';
                due.title = props.deadline || '';
                due.textContent = props.deadlineShort;
                el.append(due);
            }

            return el;
        }

        function contentsOf() {
            return calendar.getEvents().filter(function (e) { return e.start && e.extendedProps.kind !== 'stream'; });
        }

        function endOf(event) {
            return event.end || new Date(event.start.getTime() + contentMinutes * 60000);
        }

        /**
         * Where content joining a stream goes: after the stream's last
         * content, or at its start when it is empty. When the stream is
         * already full, that is right at its end, and the stream grows to
         * hold it (save() names the stream).
         */
        function slotInStream(stream, exceptId) {
            let at = stream.start;

            (stream.extendedProps.items || []).forEach(function (item) {
                if (String(item.id) === String(exceptId)) return;
                const end = new Date(item.end + 'Z');
                if (end > at) at = end;
            });

            return at;
        }

        /**
         * Where content dropped on a month day goes: into the day's planned
         * stream (after its last content), else right after the day's last
         * content when that stays on the day, else at the usual start time.
         */
        function plannedOn(date) {
            const key = wallTime(date).slice(0, 10);
            return calendar.getEvents().find(function (e) {
                return e.extendedProps.kind === 'stream' && wallTime(e.start).slice(0, 10) === key;
            }) || null;
        }

        function slotFor(date, exceptId) {
            const day = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()));
            const key = wallTime(day).slice(0, 10);
            const stream = plannedOn(day);

            if (stream) return slotInStream(stream, exceptId);

            let latest = null;

            contentsOf().forEach(function (other) {
                if (other.id === String(exceptId) || wallTime(other.start).slice(0, 10) !== key) return;
                if (!latest || endOf(other) > latest) latest = endOf(other);
            });

            if (latest && wallTime(latest).slice(0, 10) === key) return latest;

            const hm = scheduledStart(day).split(':');
            return new Date(day.getTime() + (parseInt(hm[0], 10) * 60 + parseInt(hm[1], 10)) * 60000);
        }

        /** The month day under the pointer of a drop (a content crossing midnight may be grabbed by its second day). */
        function dayUnder(jsEvent, fallback) {
            const cell = jsEvent && document.elementsFromPoint(jsEvent.clientX, jsEvent.clientY)
                .find(function (el) { return el.matches && el.matches('.fc-daygrid-day[data-date]'); });
            return cell ? new Date(cell.dataset.date + 'T00:00:00Z') : fallback;
        }

        /** The family of the current view, which decides how streams come: bars, bands or the board. */
        function family(type) {
            return type === 'dayGridMonth' ? 'month' : (type === 'streamBoard' ? 'board' : 'time');
        }

        const board = document.createElement('div');
        board.className = 'stream-board';

        /**
         * The "Streams" view: each day of the week with its streams and
         * their contents in order. A stream's header opens its form; a
         * content opens its details on a click. Contents are dragged by
         * pointer (mouse or pen anywhere on them, touch by their grip):
         * within their stream to reorder them, into another stream at a
         * place, onto a day without streams (at the day's usual time) or
         * onto the undated list (losing their date); items of the undated
         * list drop into the board the same way. A line shows where it
         * would land; contents that cannot move keep their places.
         */
        function renderBoard() {
            if (calendar.view.type !== 'streamBoard') return;

            const streams = calendar.getEvents().filter(function (e) { return e.extendedProps.kind === 'stream'; })
                .sort(function (a, b) { return a.start - b.start; });
            const byId = {};
            contentsOf().forEach(function (e) { byId[e.id] = e; });
            const fmtDay = function (d) { return d.toLocaleDateString(root.dataset.locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }) + ' '; };
            const first = wallTime(calendar.view.activeStart).slice(0, 10);
            const fmtTime = function (d) { return wallTime(d).slice(11, 16); };
            board.innerHTML = '';

            for (let i = 0; i < 7; i++) {
                const date = new Date(calendar.view.activeStart.getTime() + i * 86400000);
                const key = wallTime(date).slice(0, 10);
                const section = document.createElement('section');
                section.className = 'stream-board-day';
                section.dataset.day = key;
                const head = document.createElement('h3');
                head.textContent = date.toLocaleDateString(root.dataset.locale, { weekday: 'long', day: 'numeric', month: 'short', timeZone: 'UTC' });
                section.append(head);

                const mine = streams.filter(function (s) {
                    const startKey = wallTime(s.start).slice(0, 10);
                    return startKey === key || (i === 0 && startKey < first);
                });

                if (mine.length === 0) {
                    section.classList.add('is-free');
                    section.title = streamLabels.drop_day || '';
                    const empty = document.createElement('p');
                    empty.className = 'muted small stream-board-empty';
                    empty.textContent = streamLabels.no_stream + ' ';
                    const add = document.createElement('button');
                    add.type = 'button';
                    add.className = 'btn small';
                    add.textContent = streamLabels.new;
                    add.addEventListener('click', function () { openStreamForm({ day: key }); });
                    empty.append(add);
                    section.append(empty);
                }

                mine.forEach(function (stream) {
                    const props = stream.extendedProps;
                    const card = document.createElement('div');
                    card.className = 'stream-board-card' + (props.auto ? ' is-auto' : '');

                    const bar = document.createElement('button');
                    bar.type = 'button';
                    bar.className = 'stream-board-bar';
                    bar.title = props.auto ? streamLabels.auto_hint : streamLabels.edit_hint;
                    const name = document.createElement('strong');
                    name.textContent = streamLabel(props, stream.title);
                    const when = document.createElement('span');
                    when.className = 'muted';
                    const startDay = wallTime(stream.start).slice(0, 10);
                    const endDay = stream.end ? wallTime(new Date(stream.end.getTime() - 1)).slice(0, 10) : startDay;
                    when.textContent = (startDay !== key ? fmtDay(stream.start) : '') + fmtTime(stream.start) + ' – '
                        + (stream.end ? (endDay !== startDay && stream.end.getTime() - stream.start.getTime() >= 86400000 ? fmtDay(stream.end) : '') + fmtTime(stream.end) : '');
                    bar.append(name, when);
                    (props.tags || []).forEach(function (tag) {
                        const badge = document.createElement('span');
                        badge.className = 'badge';
                        badge.textContent = tag;
                        bar.append(badge);
                    });
                    bar.addEventListener('click', function () { openStreamForm({ key: props.key }); });
                    card.append(bar);

                    const items = document.createElement('ol');
                    items.className = 'stream-board-items';
                    items.dataset.live = props.key;

                    (props.items || []).forEach(function (item) {
                        const content = byId[String(item.id)];
                        const at = new Date(item.start + 'Z');
                        const fixed = item.status !== 'planned' || (content && content.startEditable === false);
                        const row = document.createElement('li');
                        row.className = 'stream-board-item status-' + item.status + (fixed ? ' is-fixed' : '');
                        row.dataset.id = item.id;
                        row.dataset.fixed = fixed || item.together ? '1' : '';
                        row.title = fixed ? streamLabels.fixed_hint : streamLabels.drag_hint;

                        if (!fixed) {
                            const grip = document.createElement('span');
                            grip.className = 'stream-board-grip';
                            grip.setAttribute('aria-hidden', 'true');
                            row.append(grip);
                        }

                        const time = document.createElement('span');
                        time.className = 'stream-board-time';
                        time.textContent = (wallTime(at).slice(0, 10) !== key ? fmtDay(at) : '') + fmtTime(at);
                        const title = document.createElement('span');
                        title.className = 'stream-board-title';
                        title.textContent = content ? content.title : item.title;
                        row.append(time, title);
                        row.addEventListener('click', function () {
                            if (!boardDragged) openContentDetail(item.id);
                        });

                        if (!fixed) {
                            row.addEventListener('pointerdown', function (down) {
                                boardDrag(down, { id: item.id, title: title.textContent, row: row, live: props.key, together: !!item.together });
                            });
                        }

                        items.append(row);
                    });

                    if (!items.children.length) {
                        const none = document.createElement('li');
                        none.className = 'muted small stream-board-none';
                        none.textContent = streamLabels.drop_here;
                        items.append(none);
                    }

                    card.append(items);
                    section.append(card);
                });

                board.append(section);
            }
        }

        let boardDragged = false;

        /**
         * One drag in the "Streams" view (see renderBoard), from a pointer
         * press on a content or an undated item: nothing happens until the
         * pointer moves a few pixels (a click stays a click); Escape or a
         * cancelled pointer drops nothing. By touch, a content drags from
         * its grip and an undated item after a long press, so a swipe
         * over them still scrolls the page.
         */
        function boardDrag(down, source) {
            if (down.button !== 0) return;
            if (down.pointerType === 'touch' && !source.backlogEl && !down.target.closest('.stream-board-grip')) return;

            const pointerId = down.pointerId;
            const press = down.pointerType === 'touch' && !!source.backlogEl;
            let armed = !press;
            const holdTimer = press ? setTimeout(function () {
                armed = true;
                source.backlogEl.classList.add('is-pressed');
                if (navigator.vibrate) navigator.vibrate(10);
            }, 350) : null;
            const noScroll = function (touch) {
                if (armed) touch.preventDefault();
            };
            let ghost = null;
            let target = null;
            const marker = document.createElement('li');
            marker.className = 'stream-board-marker';

            const clearTargets = function () {
                marker.remove();
                board.querySelectorAll('.is-target').forEach(function (el) { el.classList.remove('is-target'); });
                backlog.classList.remove('is-target');
            };

            const findTarget = function (x, y) {
                const under = document.elementsFromPoint(x, y);
                if (under.some(function (el) { return backlog.contains(el); })) return source.live ? { kind: 'undated' } : null;

                const listEl = under.map(function (el) { return el.closest ? el.closest('.stream-board-items') : null; }).find(Boolean);
                if (listEl) {
                    const rows = Array.from(listEl.querySelectorAll('.stream-board-item')).filter(function (r) { return r !== source.row; });
                    let index = rows.length;
                    for (let i = 0; i < rows.length; i++) {
                        const box = rows[i].getBoundingClientRect();
                        if (y < box.top + box.height / 2) {
                            index = i;
                            break;
                        }
                    }
                    let lastFixed = -1;
                    rows.forEach(function (r, i) { if (r.dataset.fixed === '1' && !(source.live === listEl.dataset.live && r.dataset.id === String(source.id))) lastFixed = i; });
                    return { kind: 'live', list: listEl, rows: rows, index: index, blocked: index <= lastFixed };
                }

                const day = under.map(function (el) { return el.closest ? el.closest('.stream-board-day.is-free') : null; }).find(Boolean);
                return day ? { kind: 'day', day: day } : null;
            };

            const follow = function (move) {
                if (move.pointerId !== pointerId) return;
                if (!armed) {
                    if (Math.abs(move.clientX - down.clientX) + Math.abs(move.clientY - down.clientY) > 8) abort();
                    return;
                }
                if (!ghost) {
                    if (Math.abs(move.clientX - down.clientX) + Math.abs(move.clientY - down.clientY) < 6) return;
                    ghost = document.createElement('div');
                    ghost.className = 'stream-board-ghost';
                    ghost.textContent = source.title;
                    document.body.append(ghost);
                    if (source.row) source.row.classList.add('is-dragged');
                    board.classList.add('is-dragging');
                    if (source.live) backlog.classList.add('is-board-drop');
                }
                move.preventDefault();
                ghost.style.left = move.clientX + 12 + 'px';
                ghost.style.top = move.clientY + 8 + 'px';

                clearTargets();
                target = findTarget(move.clientX, move.clientY);
                if (!target) return;

                if (target.kind === 'live') {
                    marker.classList.toggle('is-blocked', target.blocked);
                    target.list.insertBefore(marker, target.rows[target.index] || null);
                    target.list.closest('.stream-board-card').classList.add('is-target');
                } else if (target.kind === 'day') {
                    target.day.classList.add('is-target');
                } else {
                    backlog.classList.add('is-target');
                }
            };

            const finish = function (up) {
                if (up && up.pointerId !== pointerId) return;
                document.removeEventListener('pointermove', follow);
                document.removeEventListener('pointerup', finish);
                document.removeEventListener('pointercancel', abort);
                document.removeEventListener('keydown', escape);
                document.removeEventListener('touchmove', noScroll);
                clearTimeout(holdTimer);
                if (source.backlogEl) source.backlogEl.classList.remove('is-pressed');
                if (!ghost) return;

                boardDragged = true;
                setTimeout(function () { boardDragged = false; }, 0);
                ghost.remove();
                clearTargets();
                board.classList.remove('is-dragging');
                backlog.classList.remove('is-board-drop');
                if (source.row) source.row.classList.remove('is-dragged');
                if (up && target) boardDrop(source, target);
            };

            const abort = function () {
                target = null;
                finish(null);
            };

            const escape = function (key) {
                if (key.key === 'Escape') abort();
            };

            document.addEventListener('pointermove', follow, { passive: false });
            if (press) document.addEventListener('touchmove', noScroll, { passive: false });
            document.addEventListener('pointerup', finish);
            document.addEventListener('pointercancel', abort);
            document.addEventListener('keydown', escape);
        }

        /** Saves a drop of the "Streams" view (see renderBoard). */
        async function boardDrop(source, target) {
            const id = String(source.id);

            if (target.kind === 'undated') {
                const result = await save(id, '');
                if (result) {
                    list.prepend(backlogItem(result.item));
                    refreshBacklog();
                }
                return;
            }

            if (target.kind === 'day') {
                const result = await save(id, wallTime(slotFor(new Date(target.day.dataset.day + 'T00:00:00Z'), id)));
                if (result && source.backlogEl) {
                    source.backlogEl.remove();
                    refreshBacklog();
                }
                return;
            }

            if (target.blocked) {
                calendarError(streamLabels.fixed_hint);
                return;
            }

            const key = target.list.dataset.live;
            const ids = target.rows.map(function (r) { return r.dataset.id; });

            if (source.live === key) {
                if (source.together) {
                    calendarError(streamLabels.fixed_hint);
                    return;
                }
                const order = ids.slice();
                order.splice(target.index, 0, id);
                const old = Array.from(target.list.querySelectorAll('.stream-board-item')).map(function (r) { return r.dataset.id; });
                if (order.join() === old.join()) return;
                await boardPost('/content/stream/order', [['id', key.slice(1)]].concat(order.map(function (x) { return ['ids[]', x]; })));
                return;
            }

            if (source.together) {
                const stream = calendar.getEventById('stream-' + key);
                const result = stream ? await save(id, wallTime(slotInStream(stream, id))) : null;
                if (result && source.backlogEl) {
                    source.backlogEl.remove();
                    refreshBacklog();
                }
                return;
            }

            const result = await boardPost('/content/stream/place', [['id', key.slice(1)], ['content', id], ['index', String(target.index)]]);
            if (result.ok && source.backlogEl) {
                source.backlogEl.remove();
                refreshBacklog();
            }
        }

        /** A change from the "Streams" view, asking about overlaps (see settleConflicts); the calendar reloads after it. */
        async function boardPost(path, pairs) {
            const payload = new URLSearchParams(pairs);
            const send = function (data) { return plannerPost(path, data); };
            const result = await settleConflicts(await send(payload), payload, send);
            if (!result.ok && !result.cancelled) calendarError(result.error);
            calendar.refetchEvents();
            return result;
        }

        const boardPlugin = window.FullCalendar.createPlugin({
            name: 'streamorg-board',
            views: {
                streamBoard: {
                    classNames: ['stream-board-view'],
                    duration: { weeks: 1 },
                    content: function () { return { domNodes: [board] }; },
                },
            },
        });

        function minutesOf(event) {
            return event.end ? Math.round((event.end.getTime() - event.start.getTime()) / 60000) : contentMinutes;
        }

        async function save(id, start, minutes) {
            const payload = new URLSearchParams({ id: id, start: start });
            if (minutes) payload.set('minutes', minutes);
            const send = function (data) { return plannerPost('/content/schedule', data); };

            let result = await send(payload);

            if (!result.ok && result.confirm) {
                if (!await confirmModal(result.title || '', result.error || '', true)) {
                    calendar.refetchEvents();
                    return null;
                }
                payload.set('confirm', '1');
                result = await send(payload);
            }

            result = await settleConflicts(result, payload, send);

            if (!result.ok && result.cancelled) {
                calendar.refetchEvents();
                return null;
            }

            if (!result.ok && result.proposed) {
                calendarNotice(result.error);
                calendar.refetchEvents();
                return null;
            }

            if (!result.ok) {
                calendarError(result.error);
                calendar.refetchEvents();
                return null;
            }

            updateListRow(id, result.label);
            calendar.refetchEvents();
            return result;
        }

        let calendar = null;
        calendar = new window.FullCalendar.Calendar(root.querySelector('#planner-calendar'), {
            timeZone: 'UTC',
            now: root.dataset.now,
            locale: root.dataset.locale,
            plugins: [boardPlugin],
            initialView: 'dayGridMonth',
            headerToolbar: { left: 'prev,next today newStream', center: 'title', right: 'dayGridMonth,timeGridWeek,timeGridDay,streamBoard' },
            height: 'auto',
            stickyHeaderDates: false,
            eventSources: [
                { id: 'contents', url: root.dataset.eventsUrl },
                {
                    id: 'streams',
                    events: async function (info, success, failure) {
                        const kind = family(calendar && calendar.view ? calendar.view.type : 'dayGridMonth');
                        const query = new URLSearchParams({ start: info.startStr.slice(0, 19), end: info.endStr.slice(0, 19) });
                        const response = await fetch(root.dataset.streamsUrl + '?' + query, { headers: { 'Accept': 'application/json' } });
                        const items = response.ok ? await response.json().catch(function () { return null; }) : null;
                        if (!Array.isArray(items)) { failure(new Error('streams')); return; }

                        success(items.filter(function (item) { return !(kind === 'month' && item.extendedProps.auto); }).map(function (item) {
                            item.display = kind === 'month' ? 'block' : (kind === 'board' ? 'none' : 'background');
                            item.editable = kind === 'month';
                            item.durationEditable = false;
                            return item;
                        }));
                    },
                },
            ],
            eventOrder: function (a, b) {
                const sa = a.extendedProps && a.extendedProps.kind === 'stream' ? 0 : 1;
                const sb = b.extendedProps && b.extendedProps.kind === 'stream' ? 0 : 1;
                return sa - sb || a.start - b.start;
            },
            selectable: true,
            selectMirror: true,
            selectMinDistance: 8,
            selectAllow: function (span) {
                return !span.allDay && wallTime(span.start).slice(0, 10) === wallTime(new Date(span.end.getTime() - 1)).slice(0, 10);
            },
            loading: function (isLoading) { calendarSaving(isLoading); },
            datesSet: function (info) {
                const kind = family(info.view.type);
                root.classList.toggle('is-board', kind === 'board');
                if (planner && planner.family !== kind) {
                    planner.family = kind;
                    calendar.getEventSourceById('streams').refetch();
                }
                renderBoard();
            },
            eventsSet: renderBoard,
            customButtons: {
                newStream: {
                    text: streamLabels.new,
                    click: function () {
                        const today = new Date(root.dataset.now ? Date.parse(root.dataset.now.slice(0, 19) + 'Z') : Date.now());
                        const view = calendar.view;
                        const day = today >= view.activeStart && today < view.activeEnd ? today : view.currentStart;
                        openStreamForm({ day: wallTime(day).slice(0, 10) });
                    },
                },
            },
            select: function (info) {
                calendar.unselect();
                if (info.view.type !== 'timeGridWeek' && info.view.type !== 'timeGridDay') return;

                const inside = calendar.getEvents().find(function (e) {
                    return e.extendedProps.kind === 'stream' && e.start < info.end && e.end > info.start;
                });

                openStreamForm(inside ? { key: inside.extendedProps.key } : { start: wallTime(info.start), end: wallTime(info.end) });
            },
            eventDidMount: function (info) {
                if (info.event.extendedProps.kind === 'stream' && info.event.display === 'background') streamRail(info);
            },
            eventWillUnmount: function (info) {
                (info.el.streamEdges || []).forEach(function (edge) { edge.remove(); });
                info.el.streamEdges = [];
            },
            editable: true,
            eventDurationEditable: true,
            defaultTimedEventDuration: { minutes: contentMinutes },
            droppable: true,
            dayMaxEvents: 3,
            eventDisplay: 'block',
            views: {
                dayGridMonth: { dayHeaderFormat: { weekday: 'short' } },
                timeGridWeek: { dayHeaderFormat: { weekday: 'short', day: 'numeric' } },
                streamBoard: { buttonText: streamLabels.board, titleFormat: { year: 'numeric', month: 'short', day: 'numeric' } },
            },
            navLinks: true,
            nowIndicator: true,
            businessHours: businessHours(),
            allDaySlot: false,
            slotDuration: '00:30:00',
            snapDuration: '00:15:00',
            scrollTime: '12:00:00',
            eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
            slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
            eventContent: function (arg) {
                return arg.event.extendedProps.kind === 'stream' ? streamEventContent(arg) : plannerEventContent(arg);
            },

            dateClick: function (info) {
                if (info.view.type === 'dayGridMonth') calendar.changeView('timeGridDay', info.dateStr);
            },

            eventClick: function (info) {
                info.jsEvent.preventDefault();
                if (info.event.extendedProps.kind === 'stream') {
                    if (info.event.display !== 'background') openStreamForm({ key: info.event.extendedProps.key });
                    return;
                }
                openContentDetail(info.event.id);
            },

            eventDrop: async function (info) {
                if (info.event.extendedProps.kind === 'stream') {
                    const day = dayUnder(info.jsEvent, null);
                    const old = info.oldEvent.start;
                    const start = day ? new Date(day.getTime() + (old.getTime() - Date.UTC(old.getUTCFullYear(), old.getUTCMonth(), old.getUTCDate()))) : info.event.start;
                    const payload = new URLSearchParams({ key: info.event.extendedProps.key, start: wallTime(start) });
                    const send = function (data) { return plannerPost('/content/stream/move', data); };
                    const result = await settleConflicts(await send(payload), payload, send);
                    if (!result.ok) {
                        if (!result.cancelled) calendarError(result.error);
                        info.revert();
                        calendar.refetchEvents();
                        return;
                    }
                    calendar.refetchEvents();
                    return;
                }

                const minutes = minutesOf(info.oldEvent);
                let start = info.event.start;

                if (info.view.type === 'dayGridMonth') {
                    const day = dayUnder(info.jsEvent, start);
                    start = slotFor(day, info.event.id);
                    info.event.setDates(start, new Date(start.getTime() + minutes * 60000));
                }

                if (!await save(info.event.id, wallTime(start), null)) info.revert();
            },

            eventResize: async function (info) {
                if (!await save(info.event.id, wallTime(info.event.start), minutesOf(info.event))) info.revert();
            },

            eventReceive: async function (info) {
                const dragged = info.draggedEl;
                let start = info.event.start;

                if (info.event.allDay) {
                    start = slotFor(start, info.event.id);
                }

                info.event.remove();

                const result = await save(info.event.id, wallTime(start), null);
                if (!result) return;

                dragged.remove();
                refreshBacklog();

                if (info.view.type === 'dayGridMonth') {
                    calendar.changeView('timeGridDay', wallTime(start).slice(0, 10));
                }
            },

            eventDragStop: async function (info) {
                const box = backlog.getBoundingClientRect();
                const x = info.jsEvent.clientX;
                const y = info.jsEvent.clientY;

                if (x < box.left || x > box.right || y < box.top || y > box.bottom) return;
                if (!info.event.startEditable || info.event.extendedProps.kind === 'stream') return;

                const result = await save(info.event.id, '');
                if (!result) return;

                info.event.remove();
                list.prepend(backlogItem(result.item));
                refreshBacklog();
            },
        });

        list.addEventListener('mousedown', function (event) {
            if (calendar.view.type === 'streamBoard') event.stopPropagation();
        }, true);
        list.addEventListener('touchstart', function (event) {
            if (calendar.view.type === 'streamBoard') event.stopPropagation();
        }, { capture: true, passive: true });
        list.addEventListener('pointerdown', function (down) {
            const item = down.target.closest('.backlog-item');
            if (!item || calendar.view.type !== 'streamBoard') return;
            const data = JSON.parse(item.dataset.event);
            boardDrag(down, { id: data.id, title: data.title, row: null, live: null, together: !!(data.extendedProps && data.extendedProps.together), backlogEl: item });
        });

        const draggable = new window.FullCalendar.Draggable(list, {
            itemSelector: '.backlog-item',
            eventData: function (el) {
                const item = JSON.parse(el.dataset.event);
                delete item.start;
                delete item.end;
                item.duration = { minutes: (item.extendedProps && item.extendedProps.minutes) || contentMinutes };
                return item;
            },
        });

        /**
         * A planned stream is "hot" while the pointer is over it, one of its
         * contents or just past its ends: its resize edges then stick out
         * a little, easier to grab.
         */
        const grid = root.querySelector('#planner-calendar');
        let hotFrame = 0;

        grid.addEventListener('pointermove', function (move) {
            if (hotFrame) return;
            hotFrame = requestAnimationFrame(function () {
                hotFrame = 0;
                grid.querySelectorAll('.fc-timegrid .planned-stream.is-planned').forEach(function (band) {
                    const box = band.getBoundingClientRect();
                    const near = band.classList.contains('is-resizing') || (move.clientX >= box.left && move.clientX <= box.right && move.clientY >= box.top - 12 && move.clientY <= box.bottom + 12);
                    band.classList.toggle('is-hot', near);
                    (band.streamEdges || []).forEach(function (edge) { edge.classList.toggle('is-shown', near); });
                    if (near) placeEdges(band);
                });
            });
        });

        grid.addEventListener('pointerleave', function () {
            grid.querySelectorAll('.planned-stream.is-hot:not(.is-resizing)').forEach(function (band) { band.classList.remove('is-hot'); });
            grid.querySelectorAll('.planner-stream-edge.is-shown').forEach(function (edge) {
                if (!edge.streamBand || !edge.streamBand.classList.contains('is-resizing')) edge.classList.remove('is-shown');
            });
        });

        grid.innerHTML = '';
        calendar.render();
        planner = { calendar: calendar, draggable: draggable, labels: streamLabels, slotMinutes: 30, family: family(calendar.view ? calendar.view.type : 'dayGridMonth') };
    });

    onPage(function () {
        const catalogSearch = document.getElementById('catalog-search');

        if (catalogSearch) {
            const resultsBox = document.getElementById('catalog-results');
            let timer = null;
            let sequence = 0;

            catalogSearch.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(async function () {
                    const term = catalogSearch.value.trim();

                    if (term.length < 2) {
                        resultsBox.innerHTML = '';
                        return;
                    }

                    const mine = ++sequence;
                    resultsBox.innerHTML = skeletonRows(3);

                    const response = await fetch(url('/catalog/search') + '?' + new URLSearchParams({ q: term }), {
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await response.json().catch(function () { return { ok: false }; });

                    if (mine !== sequence) return;

                    if (!data.ok || !data.results.length) {
                        resultsBox.innerHTML = '';
                        const empty = document.createElement('p');
                        empty.className = 'empty';
                        empty.textContent = data.ok ? '—' : (data.error || 'Error');
                        resultsBox.append(empty);
                        return;
                    }

                    resultsBox.innerHTML = '';

                    data.results.forEach(function (item) {
                        const row = document.createElement('div');
                        row.className = 'result';

                        const img = document.createElement('img');
                        img.alt = '';
                        img.loading = 'lazy';
                        if (item.image) img.src = item.image;

                        const title = document.createElement('span');
                        title.className = 'title';
                        title.textContent = item.title;
                        knownBadge(title, item);

                        const year = document.createElement('span');
                        year.className = 'year';
                        year.textContent = item.year || '';

                        const action = document.createElement('button');
                        action.type = 'button';
                        action.className = 'btn small';
                        action.textContent = '+';
                        action.addEventListener('click', async function () {
                            action.disabled = true;
                            action.textContent = '…';

                            const result = await postJson('/catalog/import', { ref: item.ref });

                            action.textContent = result.ok ? '✔' : '✗';

                            if (result.ok) {
                                row.classList.add('done');
                                title.textContent = item.title + ' — ' + result.message;
                            } else {
                                action.disabled = false;
                                alert(result.error || 'Error');
                            }
                        });

                        row.append(img, title, year, action);
                        resultsBox.append(row);
                    });
                }, 300);
            });
        }
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.game-refresh');
        if (!button) return;

        setBusy(button, true);
        const result = await postJson('/catalog/refresh', { game_id: button.dataset.id });
        setBusy(button, false);

        if (!result.ok) {
            alert(result.error || 'Error');
            return;
        }

        const row = button.closest('tr');
        const titleCell = row.querySelector('[data-col="title"]');
        const releaseCell = row.querySelector('.release-cell');

        if (titleCell && result.title) {
            const name = titleCell.querySelector('.game-title') || titleCell;
            name.textContent = result.title;
        }

        const thumb = titleCell ? titleCell.querySelector('img.picker-cover') : null;
        if (thumb && result.thumb) thumb.src = result.thumb;

        if (releaseCell && result.precision === 'day' && result.release) {
            releaseCell.textContent = result.release;
        }

        let note = row.querySelector('.refresh-note');

        if (!note) {
            note = document.createElement('small');
            note.className = 'muted block refresh-note';
            releaseCell ? releaseCell.append(note) : button.after(note);
        }

        note.textContent = result.message;
    });

    document.addEventListener('change', async function (event) {
        const select = event.target.closest('.content-status');
        if (!select) return;

        const previous = select.dataset.previous || select.value;
        select.disabled = true;

        const result = await postJson('/content/status', {
            id: select.dataset.id,
            status: select.value
        });

        select.disabled = false;

        if (!result.ok) {
            select.value = previous;
            alert(result.error || 'Error');
            return;
        }

        select.dataset.previous = select.value;
    });

    let modal = document.getElementById('modal');

    let hostedNode = null;
    let hostedHome = null;

    function restoreHosted() {
        if (!hostedNode) return;

        if (hostedHome && hostedHome.parentNode) {
            hostedNode.classList.add('hidden');
            hostedHome.parentNode.insertBefore(hostedNode, hostedHome);
            hostedHome.remove();
        } else {
            hostedNode.remove();
        }

        hostedNode = null;
        hostedHome = null;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let modalCloseTimer = null;

    function openModal(title, wide) {
        if (!modal) return null;

        if (modalCloseTimer) finishCloseModal();
        modal.classList.remove('closing');

        restoreHosted();
        modal.querySelector('#modal-title').textContent = title;
        modal.querySelector('.modal-panel').classList.toggle('modal-form', !!wide);

        const body = modal.querySelector('#modal-body');
        body.innerHTML = '';
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
        return body;
    }

    function finishCloseModal() {
        clearTimeout(modalCloseTimer);
        modalCloseTimer = null;

        restoreHosted();
        modal.classList.add('hidden');
        modal.classList.remove('closing');
        document.body.classList.remove('modal-open');
    }

    /**
     * Fades the modal out (see .modal.closing), then hides it. `immediate`
     * skips the fade — Turbo is about to replace the page under it.
     */
    function closeModal(immediate) {
        if (!modal) return;

        if (modal.classList.contains('hidden')) {
            restoreHosted();
            return;
        }

        if (immediate !== true && modal.classList.contains('is-sending')) return;

        if (immediate === true || reducedMotion.matches) {
            setModalSending(false);
            finishCloseModal();
            return;
        }

        if (modalCloseTimer) return;

        modal.classList.add('closing');
        modalCloseTimer = setTimeout(finishCloseModal, 170);
    }

    function skeletonRows(count) {
        let html = '';

        for (let i = 0; i < count; i++) {
            html += '<div class="skeleton-row"><span class="skeleton skeleton-thumb"></span>'
                + '<span class="skeleton-lines"><span class="skeleton skeleton-line"></span>'
                + '<span class="skeleton skeleton-line short"></span></span></div>';
        }

        return html;
    }

    function modalSkeleton(body) {
        modal.querySelector('#modal-title').innerHTML = '<span class="skeleton skeleton-title"></span>';

        let lines = '';
        for (let i = 0; i < 6; i++) {
            lines += '<span class="skeleton skeleton-line' + (i % 3 === 2 ? ' short' : '') + '"></span>';
        }

        body.innerHTML = '<div class="skeleton-block"><div class="skeleton skeleton-banner"></div>'
            + '<div class="skeleton-detail"><span class="skeleton skeleton-boxart"></span>'
            + '<span class="skeleton-lines">' + lines + '</span></div></div>';

        const observer = new MutationObserver(function () {
            const real = Array.prototype.some.call(body.children, function (child) {
                return !child.classList.contains('skeleton-block');
            });

            if (real || !body.querySelector('.skeleton-block')) {
                body.querySelectorAll(':scope > .skeleton-block').forEach(function (n) { n.remove(); });
                observer.disconnect();
            }
        });

        observer.observe(body, { childList: true });
    }

    document.addEventListener('click', async function (event) {
        const trigger = event.target.closest('[data-modal-form]');
        if (!trigger) return;

        let node = document.querySelector(trigger.dataset.modalForm);
        if (!node) return;

        if (node.tagName === 'TR' && node.dataset.editUrl && !node.querySelector('.inline-edit')) {
            trigger.disabled = true;
            const response = await fetch(node.dataset.editUrl, { headers: { 'Accept': 'text/html' } });
            trigger.disabled = false;

            if (!response.ok) return;
            node.querySelector('td').innerHTML = await response.text();
        }

        if (node.tagName === 'TR') {
            node = node.querySelector('.inline-edit') || node;
        }

        if (trigger.dataset.fill) {
            try {
                fillForm(node, JSON.parse(trigger.dataset.fill));
            } catch (e) {
                return;
            }
        }

        const body = openModal(trigger.dataset.modalTitle || trigger.textContent.trim(), true);
        if (!body) return;

        hostedHome = document.createComment('streamorg-form-home');
        node.parentNode.insertBefore(hostedHome, node);
        node.classList.remove('hidden');
        body.append(node);
        hostedNode = node;

        node.querySelectorAll('select[data-picker]').forEach(initPicker);

        const first = node.querySelector('input:not([type=hidden]), select, textarea');
        if (first) first.focus();
    });

    /**
     * Fills a form shared by many rows (one form, opened from each row's
     * button) with that row's values, given on the button as data-fill:
     * "fields" (name → value), "options" (a select's name → its choices,
     * the first one chosen), "attrs" (selector → attribute → value) and
     * "text" (selector → text). A picker is rebuilt for its new choices,
     * and an error left from another row goes.
     */
    function fillForm(form, fill) {
        form.querySelectorAll('.form-error').forEach(function (box) { box.remove(); });

        Object.keys(fill.attrs || {}).forEach(function (selector) {
            form.querySelectorAll(selector).forEach(function (el) {
                Object.keys(fill.attrs[selector]).forEach(function (name) { el.setAttribute(name, fill.attrs[selector][name]); });
            });
        });

        Object.keys(fill.options || {}).forEach(function (name) {
            const select = form.querySelector('select[name="' + name + '"]');
            if (!select) return;

            if (select.tomselect) select.tomselect.destroy();
            select.replaceChildren(new Option('', ''));
            fill.options[name].forEach(function (choice, i) { select.append(new Option(choice.text, choice.value, i === 0, i === 0)); });
        });

        form.querySelectorAll('select[data-picker]').forEach(function (select) {
            if (select.tomselect && !(fill.options && select.name in fill.options)) {
                select.tomselect.destroy();
                select.replaceChildren(new Option('', ''));
            }
        });

        Object.keys(fill.fields || {}).forEach(function (name) {
            form.querySelectorAll('[name="' + name + '"]').forEach(function (field) { field.value = fill.fields[name]; });
        });

        Object.keys(fill.text || {}).forEach(function (selector) {
            form.querySelectorAll(selector).forEach(function (el) { el.textContent = fill.text[selector]; });
        });
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('.row-cancel') && hostedNode) {
            closeModal();
        }
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-close-modal]')) closeModal();
    });

    /** Links marked data-popup open in a small window of their own (the vault security explainer). */
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-popup]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;

        const width = Math.min(780, screen.availWidth - 40);
        const height = Math.min(860, screen.availHeight - 60);
        const left = Math.max(0, (screen.availWidth - width) / 2);
        const top = Math.max(0, (screen.availHeight - height) / 2);
        const popup = window.open(link.href, link.target || 'streamorg-popup',
            'popup,width=' + width + ',height=' + height + ',left=' + left + ',top=' + top);

        if (popup) {
            event.preventDefault();
            popup.focus();
        }
    });

    /** Administration → Errors: tick all, the bulk button only with something ticked, and the problem a link points at in view. */
    onPage(function () {
        const log = document.querySelector('[data-error-log]');
        if (!log) return;

        const boxes = log.querySelectorAll('.error-check');
        const all = log.querySelector('[data-check-all]');
        const bulk = log.querySelector('[data-needs-checked]');
        const sync = function () {
            const ticked = Array.prototype.filter.call(boxes, function (b) { return b.checked; }).length;
            if (bulk) bulk.disabled = ticked === 0;
            if (all) {
                all.checked = ticked > 0 && ticked === boxes.length;
                all.indeterminate = ticked > 0 && ticked < boxes.length;
            }
        };

        boxes.forEach(function (b) { b.addEventListener('change', sync); });
        if (all) all.addEventListener('change', function () {
            boxes.forEach(function (b) { b.checked = all.checked; });
            sync();
        });

        const focus = log.querySelector('.error-item.focus');
        if (focus) focus.scrollIntoView({ block: 'center' });
    });

    /** Copy buttons: data-copy names the field whose value goes to the clipboard. */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-copy]');
        if (!button) return;

        const field = document.querySelector(button.dataset.copy);
        if (!field) return;

        const done = function () {
            clearTimeout(button._restore);

            if (button.querySelector('.btn-label')) {
                button.classList.add('is-done');
                button._restore = setTimeout(function () { button.classList.remove('is-done'); }, 1400);
                return;
            }

            if (!button.dataset.label) button.dataset.label = button.textContent;
            button.textContent = '✓';
            button._restore = setTimeout(function () { button.textContent = button.dataset.label; }, 1400);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(done, function () {});
            return;
        }

        field.select();
        try { document.execCommand('copy'); done(); } catch (e) { }
    });

    /** Planner: sends the planned content to the Twitch channel schedule. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.twitch-schedule-send');
        if (!button) return;

        const label = button.textContent;
        const status = document.querySelector('[data-twitch-schedule-status]');
        button.disabled = true;
        button.textContent = '…';

        const result = await postJson('/content/twitch-schedule', {});

        button.disabled = false;
        button.textContent = label;

        if (!result.ok) {
            alert(result.error || 'Error');
            return;
        }

        if (status) status.textContent = result.message + ' ' + result.status;
    });

    /**
     * The title fields (a content's or a planned stream's): prefix and
     * suffix buttons around the creator's own text, and a coloured
     * preview of the finished title. A counter's number is the item's
     * place on the calendar (as streamorg_renumber_titles works it out):
     * how many dated, not cancelled contents using it come first, or, for
     * a counter that counts days or streams, how many earlier days or
     * streams have one, plus where the counter starts. A content belongs
     * to the stream holding its start, else the one it continues or runs
     * into, else a new one (as LivePlanner::fitContent places it).
     * Undated content shows "?".
     */
    const COUNTER = /\{([a-z][a-z0-9_]{0,19})\}/g;

    function counterNumber(name, field) {
        const data = window.STREAMORG_TITLE_TIMELINE || {};
        const timeline = (data.counters || {})[name];
        if (!timeline) return null;

        const form = field.closest('form');
        const when = form && form.querySelector('[name="scheduled_start"], [name="starts_at"]');
        const status = form && form.querySelector('[name="status"]');
        if (!when || !when.value || (status && status.value === 'cancelled')) return '?';

        const at = new Date(when.value).getTime();
        const day = when.value.slice(0, 10);
        const plannedId = parseInt(field.dataset.plannedId || '0', 10);
        const isStream = 'plannedId' in field.dataset;
        const self = isStream ? 's' + plannedId : 'c' + parseInt(field.dataset.streamId || '0', 10);
        const others = timeline.dates.filter(function (d) { return d[1] !== self; });

        if (timeline.per === 'day') {
            if (day === timeline.last) return String(timeline.base);
            const days = {};
            others.forEach(function (d) { if (d[2] < day && d[2] !== timeline.last) days[d[2]] = true; });
            return String(timeline.base + Object.keys(days).length + 1);
        }

        if (timeline.per === 'stream') {
            let unit;
            let unitAt;

            if (isStream) {
                unit = 'p' + plannedId;
                unitAt = at;
            } else {
                const minutesField = form.querySelector('[name="planned_minutes"]');
                const length = (parseInt(minutesField && minutesField.value, 10) || data.minutes || 120) * 60000;
                const spans = data.streams || [];
                const span = spans.find(function (s) { return at >= s[1] && at < s[2]; })
                    || spans.find(function (s) { return s[2] === at; })
                    || spans.find(function (s) { return s[1] > at && s[1] < at + length; });
                unit = span ? 'p' + span[0] : 'new';
                unitAt = span ? Math.min(span[1], at) : at;
            }

            if (unit === timeline.last) return String(timeline.base);
            const units = {};
            others.forEach(function (d) {
                if (d[3] !== unit && d[3] !== timeline.last && (d[4] < unitAt || (d[4] === unitAt && d[3] < unit))) units[d[3]] = true;
            });
            return String(timeline.base + Object.keys(units).length + 1);
        }

        const selfId = parseInt(self.slice(1), 10);
        const before = others.filter(function (d) {
            if (d[1].charAt(0) !== 'c') return false;
            if (isStream) return d[0] < at;
            return d[0] < at || (d[0] === at && selfId && parseInt(d[1].slice(1), 10) < selfId);
        }).length;

        return String(timeline.base + before + 1);
    }

    /** "Keymailer" / "#Keymailer" / "Key Mailer" -> "keymailer", to recognise sponsor tags. */
    function tagKey(text) {
        return String(text).toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');
    }

    function escapeRegExp(text) {
        return String(text).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    /** The collab credit ("ft. @a, @b") as a pattern, with the user's own credit word. */
    function creditPattern() {
        const word = typeof window.STREAMORG_COLLAB_PREFIX === 'string' ? window.STREAMORG_COLLAB_PREFIX : 'ft.';
        return (word ? escapeRegExp(word) + ' ' : '') + '@[^\\s,#]+(?:,\\s*@[^\\s,#]+)*';
    }

    const TITLE_PARTS = ['prefix', 'text', 'suffix', 'collab', 'game', 'devpub', 'sponsor'];

    /**
     * The title split into pieces, each with its colour (kind) and the part
     * of the title it belongs to: the user's prefixes and suffixes wherever
     * they are (and bracketed text at the start), counters, the collab
     * credit, the game's hashtag, sponsor tags and developer/publisher
     * tags; the rest is the user's own text.
     */
    function titleTokens(text, ctx) {
        const tokens = [];
        const lead = /^(\s*\[[^\]]*\])+/.exec(text);
        const affixes = ctx.prefixes.concat(ctx.suffixes).filter(Boolean)
            .sort(function (a, b) { return b.length - a.length; }).map(escapeRegExp);
        const pattern = new RegExp('(' + (affixes.length ? affixes.join('|') : '(?!)') + ')|(\\[[^\\]]*\\])|(\\{[a-z][a-z0-9_]{0,19}\\})|(' + creditPattern() + ')|(#[^\\s#]+)', 'g');
        const gameTags = ctx.gameTags.map(tagKey);
        let last = 0;
        let match;

        function push(kind, value, part) {
            if (value) tokens.push({ kind: kind, text: value, part: part || (kind === 'counter' ? 'text' : kind) });
        }

        while ((match = pattern.exec(text)) !== null) {
            push('text', text.slice(last, match.index));
            const value = match[0];

            if (match[1] || match[2]) {
                const isAffix = !!match[1] || (lead && match.index < lead[0].length);
                const part = !isAffix ? 'text'
                    : (match[1] && ctx.suffixes.indexOf(value) !== -1 && ctx.prefixes.indexOf(value) === -1 ? 'suffix' : 'prefix');

                value.split(/(\{[a-z][a-z0-9_]{0,19}\})/).forEach(function (piece) {
                    if (piece) push(/^\{/.test(piece) ? 'counter' : (part === 'text' ? 'text' : part), piece, part);
                });
            } else if (match[3]) {
                push('counter', value);
            } else if (match[4]) {
                push('collab', value);
            } else {
                const key = tagKey(value);
                push(gameTags.indexOf(key) !== -1 ? 'game' : (ctx.sponsors.indexOf(key) !== -1 ? 'sponsor' : 'devpub'), value);
            }

            last = match.index + value.length;
        }

        push('text', text.slice(last));
        return tokens;
    }

    /** Consecutive pieces of the same part, as trimmed runs: [{part, text}]. */
    function titleRuns(text, ctx) {
        const runs = [];

        titleTokens(text, ctx).forEach(function (token) {
            const blank = token.part === 'text' && !token.text.trim();
            const lastRun = runs[runs.length - 1];

            if (blank) {
                if (lastRun) lastRun.text += token.text;
                return;
            }

            if (lastRun && lastRun.part === token.part) {
                lastRun.text += token.text;
            } else {
                runs.push({ part: token.part, text: token.text });
            }
        });

        return runs.map(function (run) { return { part: run.part, text: run.text.trim() }; }).filter(function (run) { return run.text; });
    }

    function tidyTitle(text) {
        return text.replace(/[ \t]{2,}/g, ' ').trim();
    }

    /**
     * Puts a piece of the given part where the order says: after the parts
     * that come before it, before the ones that come after it, leaving the
     * rest of the title as it is.
     */
    function placeInTitle(text, part, piece, ctx) {
        const order = ctx.order;
        const rank = function (p) { const i = order.indexOf(p); return i === -1 ? order.indexOf('text') : i; };
        const own = rank(part);
        const runs = titleRuns(text, ctx);
        let at;

        if (own < rank('text')) {
            at = 0;
            while (at < runs.length && rank(runs[at].part) <= own) at++;
        } else {
            at = runs.length;
            while (at > 0 && rank(runs[at - 1].part) > own) at--;
        }

        runs.splice(at, 0, { part: part, text: piece });
        return tidyTitle(runs.map(function (run) { return run.text; }).join(' '));
    }

    /** The whole title rewritten in the given order, each part keeping its own pieces in their order. */
    function orderTitle(text, ctx) {
        const groups = {};
        titleRuns(text, ctx).forEach(function (run) {
            (groups[run.part] = groups[run.part] || []).push(run.text);
        });

        return tidyTitle(ctx.order.map(function (part) { return (groups[part] || []).join(' '); }).filter(Boolean).join(' '));
    }

    /** Takes the given whole words (tags, credits) out of a title. */
    function removeFromTitle(text, pieces) {
        pieces.filter(Boolean).forEach(function (piece) {
            text = text.replace(new RegExp('(^|\\s)' + escapeRegExp(piece) + '(?=\\s|$)', 'i'), ' ');
        });

        return tidyTitle(text);
    }

    function titleEditor(wrap) {
        const input = wrap.querySelector('[data-title-input]');
        const layer = wrap.querySelector('[data-title-highlight]');
        const hint = wrap.querySelector('[data-title-hint]');
        const form = wrap.closest('form');
        const buttons = Array.from(wrap.querySelectorAll('.prefix-option'));
        const chips = wrap.querySelector('[data-title-order] ol');

        const ctx = {
            prefixes: buttons.filter(function (b) { return b.dataset.kind !== 'suffix'; }).map(function (b) { return b.dataset.prefixText; }),
            suffixes: buttons.filter(function (b) { return b.dataset.kind === 'suffix'; }).map(function (b) { return b.dataset.prefixText; }),
            sponsors: (window.STREAMORG_SPONSORS || []).map(function (s) { return tagKey(camelTag(s.label)); }),
            gameTags: [],
            order: chips ? Array.from(chips.children).map(function (li) { return li.dataset.part; }) : TITLE_PARTS.slice(),
        };

        wrap._titleCtx = ctx;

        function update() {
            const text = input.value;
            layer.innerHTML = '';

            titleTokens(text, ctx).forEach(function (token) {
                const span = document.createElement('span');
                span.className = 'tok-' + token.kind;
                span.textContent = token.text;
                layer.append(span);
            });
            layer.append('​');

            let rendered = text;
            const numbers = [];

            text.replace(COUNTER, function (whole, name) {
                const n = counterNumber(name, wrap);
                if (n !== null && numbers.indexOf(whole) === -1) {
                    numbers.push(whole);
                    rendered = rendered.split(whole).join('0000');
                    const part = document.createElement('span');
                    part.className = 'tok-counter' + (n === '?' ? ' undated' : '');
                    part.textContent = whole + ' = ' + n;
                    if (n === '?') part.title = hint.dataset.undated;
                    numbers.push(part);
                }
                return whole;
            });

            const length = rendered.replace(/\s+/g, ' ').trim().length;
            const max = parseInt(hint.dataset.max, 10);
            const platform = form && form.querySelector('[name="platform"]');
            const over = (!platform || platform.value === 'twitch') && length > max;

            hint.innerHTML = '';
            numbers.filter(function (n) { return typeof n !== 'string'; }).forEach(function (n) { hint.append(n, ' '); });
            const count = document.createElement('span');
            count.className = 'title-count' + (over ? ' over' : '');
            count.textContent = length + '/' + max + (over ? ' · ' + hint.dataset.over : '');
            if (numbers.length) count.title = hint.dataset.reserved || '';
            hint.append(count);
            wrap.classList.toggle('over', over);

            fit();
        }

        wrap._titleUpdate = update;

        /** Grows the box to its text (only while visible: hidden forms measure nothing). */
        function fit() {
            if (!input.offsetParent) return;
            input.style.height = 'auto';
            input.style.height = input.scrollHeight + 'px';
        }

        if (window.ResizeObserver) new ResizeObserver(fit).observe(wrap);

        input.addEventListener('input', update);
        input.addEventListener('scroll', function () { layer.scrollTop = input.scrollTop; });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') event.preventDefault();
        });

        wrap.addEventListener('click', function (event) {
            const button = event.target.closest('.prefix-option');
            if (!button) return;

            input.value = placeInTitle(input.value, button.dataset.kind === 'suffix' ? 'suffix' : 'prefix', button.dataset.prefixText, ctx);
            input.focus();
            update();
        });

        if (chips) {
            orderChips(chips, function (order) {
                ctx.order = order;
                input.value = orderTitle(input.value, ctx);
                update();
            });
        }

        if (wrap.dataset.caret !== undefined) {
            input.addEventListener('focus', function place() {
                input.removeEventListener('focus', place);
                const at = Math.min(parseInt(wrap.dataset.caret, 10) || 0, input.value.length);
                setTimeout(function () { input.setSelectionRange(at, at); }, 0);
            });
        }

        if (form) {
            form.addEventListener('change', function (event) {
                if (event.target.matches('[name="scheduled_start"], [name="status"], [name="platform"]')) update();
            });
        }

        update();
    }

    /**
     * Chips that can be put in another order by dragging, or with the
     * arrow keys once focused; onChange gets the new order.
     */
    function orderChips(list, onChange) {
        let dragged = null;
        const order = function () { return Array.from(list.children).map(function (li) { return li.dataset.part; }); };
        const changed = function () {
            const input = list.parentNode.querySelector('[data-title-order-input]');
            if (input) input.value = order().join(',');
            if (onChange) onChange(order());
        };

        list.addEventListener('dragstart', function (event) {
            dragged = event.target.closest('li');
            if (!dragged) return;
            dragged.classList.add('dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', dragged.dataset.part);
        });

        list.addEventListener('dragover', function (event) {
            if (!dragged) return;
            event.preventDefault();
            const over = event.target.closest('li');
            if (!over || over === dragged) return;
            const box = over.getBoundingClientRect();
            const after = (event.clientX - box.left) > box.width / 2;
            list.insertBefore(dragged, after ? over.nextSibling : over);
        });

        list.addEventListener('drop', function (event) { event.preventDefault(); });

        list.addEventListener('dragend', function () {
            if (!dragged) return;
            dragged.classList.remove('dragging');
            dragged = null;
            changed();
        });

        list.addEventListener('keydown', function (event) {
            const li = event.target.closest('li');
            if (!li || (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight')) return;
            event.preventDefault();

            if (event.key === 'ArrowLeft' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
            if (event.key === 'ArrowRight' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
            li.focus();
            changed();
        });
    }

    onPage(function () {
        document.querySelectorAll('[data-title-order]').forEach(function (box) {
            if (!box.closest('[data-title-editor]')) orderChips(box.querySelector('ol'));
        });
    });

    onPage(function () {
        document.querySelectorAll('[data-title-editor]').forEach(titleEditor);
    });

    /** Profile defaults: the collab credit field shows how a credit will read. */
    document.addEventListener('input', function (event) {
        const field = event.target.closest('input[name="collab_prefix"]');
        if (!field) return;

        const example = field.closest('label').querySelector('[data-collab-example]');
        if (example) example.textContent = (field.value.trim() + ' @hoku_xx, @eulink').trim();
    });

    /** Editable lists (title prefixes, counters): add a row from its template, remove one, move one up. */
    document.addEventListener('click', function (event) {
        const add = event.target.closest('[data-row-add]');
        const remove = event.target.closest('[data-row-remove]');
        const up = event.target.closest('[data-row-up]');

        if (add) {
            const scope = add.closest('[data-rows-scope]') || document;
            const kind = add.dataset.rowAdd;
            const template = scope.querySelector('[data-row-template="' + kind + '"]');
            const holder = document.createElement('div');
            holder.innerHTML = template.innerHTML.replace(/__KEY__/g, 'n' + Date.now());
            const row = holder.firstElementChild;
            scope.querySelector('[data-rows="' + kind + '"]').append(row);
            const first = row.querySelector('input:not([type=hidden]):not([type=checkbox])');
            if (first) first.focus();
        } else if (remove) {
            const row = remove.closest('.row-item');

            if (row.parentElement.children.length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input').forEach(function (input) {
                    if (input.type === 'checkbox') input.checked = false;
                    else if (input.type === 'number') input.value = '0';
                    else if (input.type !== 'hidden') input.value = '';
                    else input.remove();
                });
            }
        } else if (up) {
            const row = up.closest('.row-item');
            if (row.previousElementSibling) row.parentElement.insertBefore(row, row.previousElementSibling);
        }
    });

    /** A link ending in #new (the dashboard shortcuts) opens the page's add form. */
    onPage(function () {
        if (location.hash !== '#new') return;

        const opener = document.querySelector('[data-new]');
        history.replaceState(history.state, '', location.pathname + location.search);
        if (opener) opener.click();
    });

    /** Dashboard: schedules an undated item for today at the chosen time. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-pick-id]');
        if (!button) return;

        const box = button.closest('.pick-today');
        const time = box.querySelector('[data-pick-time]');
        const live = box.querySelector('[data-pick-live]');
        const into = live && live.value ? live.value : null;

        if (!into && !time.reportValidity()) return;

        box.querySelectorAll('[data-pick-id]').forEach(function (b) { b.disabled = true; });
        button.classList.add('busy');

        const payload = into
            ? new URLSearchParams({ id: into, content: button.dataset.pickId, index: '9999' })
            : new URLSearchParams({ id: button.dataset.pickId, start: box.dataset.date + 'T' + time.value.slice(0, 5) + ':00' });
        const send = function (data) { return postJson(into ? '/content/stream/place' : '/content/schedule', data); };
        const result = await settleConflicts(await send(payload), payload, send);

        if (!result.ok && result.cancelled) {
            box.querySelectorAll('[data-pick-id]').forEach(function (b) { b.disabled = false; });
            button.classList.remove('busy');
            return;
        }

        if (!result.ok) {
            box.querySelectorAll('[data-pick-id]').forEach(function (b) { b.disabled = false; });
            button.classList.remove('busy');
            alert(result.error || 'Error');
            return;
        }

        closeModal(true);

        if (window.Turbo) {
            window.Turbo.visit(location.href, { action: 'replace' });
        } else {
            location.reload();
        }
    });

    /**
     * Administration → a channel's followers and viewers: "Load followers"
     * reads each listed channel's follower list from Twitch, a few pages
     * per request, with a bar showing how far it got, then shows the page
     * again with the lists crossed with the viewers. A failed list is
     * reported and the others still load.
     */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-followers-load]');
        if (!button) return;

        const card = button.closest('.card');
        const box = card.querySelector('[data-followers-progress]');
        const fill = card.querySelector('[data-followers-fill]');
        const text = card.querySelector('[data-followers-text]');
        const L = window.STREAMORG_L || {};
        const channels = JSON.parse(button.dataset.followersLoad || '[]');
        const failed = [];
        const others = [...card.querySelectorAll('[data-followers-load]')].filter(function (b) { return b !== button; });

        setBusy(button, true);
        others.forEach(function (b) { b.disabled = true; });
        box.hidden = false;

        for (let n = 0; n < channels.length; n++) {
            const channel = channels[n];
            let first = true;

            for (;;) {
                const data = await postJson('/admin/channels/followers/load', { id: channel.id, start: first ? '1' : '0' }).catch(function () { return { ok: false }; });
                first = false;

                if (!data.ok || data.error) {
                    failed.push(channel.name);
                    break;
                }

                const share = data.total ? Math.min(1, data.loaded / data.total) : (data.done ? 1 : 0);
                fill.style.width = (((n + share) / channels.length) * 100).toFixed(1) + '%';
                text.textContent = (L.followers_reading || '%1$s: %2$s / %3$s')
                    .replace('%1$s', channel.name)
                    .replace('%2$s', Number(data.loaded).toLocaleString())
                    .replace('%3$s', data.total === null ? '…' : Number(data.total).toLocaleString())
                    + ' · ' + (n + 1) + '/' + channels.length;

                if (data.done) break;
            }
        }

        fill.style.width = '100%';
        text.textContent = failed.length ? (L.followers_failed || '%s').replace('%s', failed.join(', ')) : (L.followers_done || '…');
        setBusy(button, false);
        others.forEach(function (b) { b.disabled = false; });
        if (window.Turbo) window.Turbo.visit(location.href, { action: 'replace' }); else location.reload();
    });

    /**
     * The custom prize form (vault tab and giveaway page): the button that
     * opens it fills it from data-cp-fill (a new prize, a template, an
     * edit; never the secret), the kind chosen switches the text's label
     * and example, and the preview follows the name, description and
     * picture. An uploaded picture is shown before it is sent.
     */
    function cpForm() {
        return document.getElementById('custom-prize');
    }

    function cpSetKind(form, kind) {
        form.dataset.kind = kind;
        const payload = form.querySelector('[data-cp-payload]');
        payload.placeholder = form.dataset.editing === '1' ? payload.dataset.phKeep : (payload.dataset['ph' + kind.charAt(0).toUpperCase() + kind.slice(1)] || '');
        payload.required = form.dataset.editing !== '1' && !(form.dataset.template === '1' && kind === 'reveal');
    }

    function cpPreview(form) {
        const title = form.querySelector('[data-cp-title]').value.trim();
        const out = form.querySelector('[data-cp-preview-title]');
        out.textContent = title || out.dataset.empty;
        form.querySelector('[data-cp-preview-description]').textContent = form.querySelector('[data-cp-description]').value.trim();

        const look = form.querySelector('[data-cp-preview-look]');
        const checked = form.querySelector('input[name="icon"]:checked');
        const thumb = form.querySelector('[data-cp-image-thumb]');

        if (checked && checked.value === 'image' && thumb.getAttribute('src')) {
            const img = document.createElement('img');
            img.src = thumb.getAttribute('src');
            img.alt = '';
            look.replaceChildren(img);
        } else if (checked) {
            const svg = checked.parentNode.querySelector('svg');
            look.replaceChildren(svg ? svg.cloneNode(true) : '');
        }
    }

    function cpFill(form, fill) {
        form.reset();
        form.querySelectorAll('.form-error').forEach(function (box) { box.remove(); });
        form.querySelector('[name="id"]').value = fill.id || '';
        form.querySelector('[name="template"]').value = fill.template === '1' ? '1' : '0';
        form.querySelector('[name="from_template"]').value = fill.from_template || '';
        form.querySelector('[data-cp-title]').value = fill.title || '';
        form.querySelector('[data-cp-description]').value = fill.description || '';
        form.querySelector('[data-cp-payload]').value = fill.payload || '';
        form.dataset.editing = fill.edit ? '1' : '0';
        form.dataset.template = fill.template === '1' ? '1' : '0';

        const kind = form.querySelector('input[name="kind"][value="' + (fill.kind || 'reveal') + '"]');
        if (kind) kind.checked = true;

        const thumb = form.querySelector('[data-cp-image-thumb]');
        const imageChoice = form.querySelector('[data-cp-image-choice]');

        if (fill.image) {
            thumb.src = fill.image;
            thumb.hidden = false;
            imageChoice.checked = true;
        } else {
            thumb.removeAttribute('src');
            thumb.hidden = true;
            const icon = form.querySelector('input[name="icon"][value="' + (fill.icon || '') + '"]') || form.querySelector('input[name="icon"]');
            icon.checked = true;
        }

        form.querySelectorAll('[data-cp-new-only]').forEach(function (el) { el.hidden = !!fill.edit; });
        form.querySelectorAll('[data-cp-not-template]').forEach(function (el) { el.hidden = !!fill.edit || fill.template === '1'; });

        const submit = form.querySelector('[data-cp-submit]');
        submit.textContent = fill.edit ? submit.dataset.labelEdit : submit.dataset.labelNew;

        cpSetKind(form, fill.kind || 'reveal');
        cpPreview(form);
    }

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('[data-cp-fill]');
        if (!trigger || trigger.tagName === 'OPTION') return;

        const form = cpForm();
        if (form) cpFill(form, JSON.parse(trigger.dataset.cpFill || '{}'));
    }, true);

    document.addEventListener('change', function (event) {
        const form = event.target.closest('[data-custom-prize]');
        if (!form) return;

        if (event.target.matches('[data-cp-template]')) {
            const option = event.target.selectedOptions[0];
            cpFill(form, option && option.dataset.cpFill ? JSON.parse(option.dataset.cpFill) : {});
            event.target.value = option ? option.value : '';
            return;
        }

        if (event.target.name === 'kind') cpSetKind(form, event.target.value);

        if (event.target.matches('[data-cp-file]')) {
            const file = event.target.files[0];
            const thumb = form.querySelector('[data-cp-image-thumb]');

            if (file) {
                thumb.src = URL.createObjectURL(file);
                thumb.hidden = false;
                form.querySelector('[data-cp-image-choice]').checked = true;
            }
        }

        cpPreview(form);
    });

    document.addEventListener('input', function (event) {
        const form = event.target.closest('[data-custom-prize]');
        if (form && event.target.matches('[data-cp-title], [data-cp-description]')) cpPreview(form);
    });

    /** Vault → Custom prizes: "Show text" asks for the prize's text (the vault must be open) and shows it under its name. */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-cp-text]');
        if (!button) return;

        const out = button.closest('tr').querySelector('[data-cp-text-out]');

        if (!out.hidden) {
            out.hidden = true;
            out.textContent = '';
            return;
        }

        button.disabled = true;
        const data = await postJson('/keys/custom/text', { id: button.dataset.cpText }).catch(function () { return { ok: false }; });
        button.disabled = false;

        out.textContent = data.ok ? data.code : (data.error || '…');
        out.hidden = false;
    });

    /**
     * Administration → Games → Actions: "Run" works through the action in
     * steps (each a short request), moving the bar, then shows what
     * changed, what failed and what its store no longer lists. Only one
     * action runs at a time.
     */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-game-action]');
        if (!button) return;

        const card = button.closest('[data-game-actions]');
        const box = card.querySelector('[data-game-action-progress]');
        const fill = card.querySelector('[data-game-action-fill]');
        const text = card.querySelector('[data-game-action-text]');
        const result = card.querySelector('[data-game-action-result]');
        const buttons = [...card.querySelectorAll('[data-game-action]')];
        const enabled = buttons.filter(function (b) { return !b.disabled; });
        let data = null;

        enabled.forEach(function (b) { b.disabled = true; });
        setBusy(button, true);
        box.hidden = false;
        fill.style.width = '0%';
        result.replaceChildren();
        text.textContent = '…';

        for (let first = true; ; first = false) {
            data = await postJson('/admin/games/actions/step', { action: button.dataset.gameAction, start: first ? '1' : '0' })
                .catch(function () { return { ok: false }; });

            if (!data.ok) break;
            fill.style.width = (data.progress * 100).toFixed(1) + '%';
            text.textContent = data.done ? data.summary : data.status;
            if (data.done) break;
        }

        if (!data || !data.ok) {
            text.textContent = (data && data.error) || (window.STREAMORG_L || {}).form_failed || '…';
        } else {
            [['changed', card.dataset.changedLabel], ['failed', card.dataset.failedLabel], ['gone', card.dataset.goneLabel]].forEach(function (pair) {
                const list = data[pair[0]] || [];
                if (!list.length) return;

                const title = document.createElement('p');
                const items = document.createElement('ul');
                title.textContent = pair[1] + ' (' + list.length + ')';
                list.forEach(function (line) {
                    const item = document.createElement('li');
                    item.textContent = line;
                    items.append(item);
                });
                result.append(title, items);
            });
        }

        setBusy(button, false);
        enabled.forEach(function (b) { b.disabled = false; });
    });

    /**
     * Chat bot → Shoutouts: a suggestion adds its channel to the list (a
     * second click takes it out again), "Add all" adds every one not added
     * yet. Nothing is kept until the form is saved.
     */
    function shoutoutLogins(field) {
        return field.value.split(/[\s,;]+/).map(function (w) { return w.trim().replace(/^@/, '').toLowerCase(); }).filter(Boolean);
    }

    function setShoutoutChip(chip, on) {
        const field = chip.closest('form').querySelector('[data-shoutout-list]');
        const login = chip.dataset.shoutoutAdd;
        const list = shoutoutLogins(field).filter(function (w) { return w !== login; });

        if (on) list.push(login);
        field.value = list.join('\n');
        chip.classList.toggle('active', on);
        chip.setAttribute('aria-pressed', on ? 'true' : 'false');
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('click', function (event) {
        const chip = event.target.closest('[data-shoutout-add]');
        const all = event.target.closest('[data-shoutout-add-all]');

        if (chip) {
            setShoutoutChip(chip, !chip.classList.contains('active'));
        } else if (all) {
            all.closest('[data-shoutout-suggestions]').querySelectorAll('[data-shoutout-add]:not(.active)').forEach(function (c) { setShoutoutChip(c, true); });
        }
    });

    /**
     * A content's fixed message: its checkbox shows the message box, and
     * puts the cursor in it when switched on.
     */
    document.addEventListener('change', function (event) {
        const toggle = event.target.closest && event.target.closest('[data-pin-toggle]');
        if (!toggle) return;

        const box = toggle.closest('[data-pin-field]').querySelector('[data-pin-box]');
        box.hidden = !toggle.checked;
        if (toggle.checked) box.querySelector('textarea').focus();
    });

    /**
     * Chat bot → Shoutouts: the sentence under the waiting limits says what
     * they mean as they change (the same choice as the page's own, see
     * views/bot/tabs/shoutouts.php); the maximum wait cannot go under the
     * minimum; the "wait for Twitch's /shoutout" option only shows with
     * Twitch's /shoutout on, and its warning only while it is checked.
     */
    function updateShoutoutForm(form) {
        const summary = form.querySelector('[data-shoutout-summary]');
        const value = function (name) { return parseInt((form.querySelector('[data-shoutout-limit="' + name + '"]') || {}).value, 10) || 0; };
        const m = value('min_minutes');
        const v = value('min_viewers');
        const max = value('max_minutes');
        const fill = function (text, values) { let i = 0; return text.replace(/%(\d\$)?d/g, function (all, pos) { return String(pos ? values[parseInt(pos, 10) - 1] : values[i++]); }); };
        const maxField = form.querySelector('[data-shoutout-limit="max_minutes"]');
        const twitch = form.querySelector('[data-shoutout-twitch]');
        const wait = form.querySelector('[data-shoutout-wait]');
        const waitBox = form.querySelector('[data-shoutout-wait-box]');
        const warning = form.querySelector('[data-shoutout-wait-warning]');

        if (maxField) maxField.min = String(m);

        if (summary) {
            const d = summary.dataset;
            let text;
            if (!form.querySelector('[data-shoutout-enabled]').checked) text = d.off;
            else if (max < m) text = d.invalid;
            else if (v === 0 || max === m) text = m === 0 ? d.now : fill(d.time, [m]);
            else if (m === 0) text = fill(d.viewers, [v, max]);
            else text = fill(d.full, [m, v, max]);
            summary.textContent = text;
            summary.classList.toggle('is-invalid', max < m);
        }

        if (wait && twitch) wait.hidden = !twitch.checked;
        if (warning && waitBox) warning.hidden = !waitBox.checked;
    }

    ['input', 'change'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            const form = event.target.closest && event.target.closest('[data-shoutout-form]');
            if (form) updateShoutoutForm(form);
        });
    });

    /**
     * A stream's people list: "Timeline" opens, under the person's row, a
     * chart of the minutes they were in the chat and the messages they sent,
     * in the same slices as the stream's chart; a second click closes it.
     */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-viewer-timeline]');
        if (!button) return;

        const row = button.closest('tr');
        const table = button.closest('table');
        const next = row.nextElementSibling;

        if (next && next.classList.contains('viewer-timeline-row')) {
            next.remove();
            button.setAttribute('aria-expanded', 'false');
            return;
        }

        const info = JSON.parse(table.dataset.viewerTimelines || '{}');
        const present = new Array(info.count).fill(0);
        const messages = new Array(info.count).fill(0);
        const bits = button.dataset.present || '';
        const said = JSON.parse(button.dataset.said || '[]');

        for (let m = 0; m < bits.length; m++) {
            if (bits[m] === '1') present[Math.min(info.count - 1, Math.floor(m / info.step))]++;
        }

        for (let i = 0; i + 1 < said.length; i += 2) {
            messages[Math.min(info.count - 1, Math.floor(said[i] / info.step))] += said[i + 1];
        }

        const spec = {
            kind: 'category', height: 180, labels: info.labels,
            views: [{ name: '', series: [
                { name: info.present, values: present, type: 'bar', axis: 'left', color: 'ink', format: 'int' },
                { name: info.messages, values: messages, type: 'line', axis: 'right', color: 'purple', format: 'int' }
            ] }]
        };
        const extra = document.createElement('tr');
        const cell = document.createElement('td');
        const box = document.createElement('div');

        extra.className = 'editrow viewer-timeline-row';
        cell.colSpan = row.children.length;
        box.className = 'stats-chart';
        box.dataset.chart = JSON.stringify(spec);
        cell.append(box);
        extra.append(cell);
        row.after(extra);
        button.setAttribute('aria-expanded', 'true');
        if (window.StreamOrgCharts) window.StreamOrgCharts.draw(box);
    });

    /**
     * Dashboard: the "pick for today" window. A stream of today chosen in
     * it takes the content after its last one (the time is not asked);
     * "a new stream" uses the time. Opened from an undated row, it shows
     * only that content.
     */
    document.addEventListener('change', function (event) {
        const live = event.target.closest('[data-pick-live]');
        if (!live) return;
        const box = live.closest('.pick-today');
        box.querySelector('[data-pick-time-row]').hidden = !!live.value;
        const hint = box.querySelector('[data-pick-live-hint]');
        if (hint) hint.hidden = !live.value;
    });

    document.addEventListener('click', function (event) {
        const opener = event.target.closest('[data-modal-form="#pick-today"]');
        const box = opener && document.getElementById('pick-today');
        if (!box) return;
        const only = opener.dataset.pickOnly || '';
        box.querySelectorAll('[data-pick-id]').forEach(function (item) {
            item.closest('li').hidden = only !== '' && item.dataset.pickId !== only;
        });
        const live = box.querySelector('[data-pick-live]');
        if (live) live.dispatchEvent(new Event('change', { bubbles: true }));
    }, true);

    let relativeTimer = null;

    /** Dashboard: "in 1 h 20 min" / "due 5 min ago" under today's cards, refreshed every minute. */
    onPage(function () {
        clearInterval(relativeTimer);

        const grid = document.querySelector('[data-relative]');
        if (!grid) return;

        function span(minutes) {
            const h = Math.floor(minutes / 60);
            const m = minutes % 60;
            return (h ? h + ' h' : '') + (h && m ? ' ' : '') + (m || !h ? m + ' min' : '');
        }

        function tick() {
            if (!grid.isConnected) {
                clearInterval(relativeTimer);
                return;
            }

            const now = Date.now() / 1000;

            grid.querySelectorAll('[data-start]').forEach(function (el) {
                const diff = Math.round((parseInt(el.dataset.start, 10) - now) / 60);

                if (Math.abs(diff) < 1) {
                    el.textContent = grid.dataset.nowLabel;
                } else {
                    el.textContent = (diff > 0 ? grid.dataset.in : grid.dataset.ago).replace('%s', span(Math.abs(diff)));
                }

                el.classList.toggle('overdue', diff <= -1);
            });
        }

        tick();
        relativeTimer = setInterval(tick, 60000);
    });

    document.addEventListener('change', function (event) {
        const toggle = event.target.closest('[data-schedule-form] .schedule-toggle input');
        if (toggle) toggle.closest('.schedule-day').classList.toggle('on', toggle.checked);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeModal();
    });

    /** Banner: the hero art (or the store header), with the logo over it. */
    function artBanner(images, title) {
        images = images || {};
        const background = images.hero || images.header;
        if (!background) return null;

        const banner = document.createElement('div');
        const css = 'url("' + background.replace(/"/g, '%22') + '")';

        if (images.hero) {
            banner.className = 'detail-art';
            banner.style.backgroundImage = css;
        } else {
            banner.className = 'detail-art is-header';
            banner.style.setProperty('--art', css);

            const header = document.createElement('img');
            header.className = 'detail-art-header';
            header.src = background;
            header.alt = title || '';
            banner.append(header);
        }

        if (images.logo) {
            const logo = document.createElement('img');
            logo.className = 'detail-art-logo';
            logo.src = images.logo;
            logo.alt = title || '';
            banner.append(logo);
        }

        return banner;
    }

    /** Box art beside a block of details, when the game has one. */
    function withBoxArt(node, images, small) {
        images = images || {};
        const art = images.portrait || images.header;
        if (!art) return node;

        const wrap = document.createElement('div');
        wrap.className = 'detail-with-art' + (small ? ' small' : '');

        const img = document.createElement('img');
        img.className = 'detail-boxart' + (images.portrait ? '' : ' is-header');
        img.src = art;
        img.alt = '';
        img.loading = 'lazy';

        wrap.append(img, node);
        return wrap;
    }

    /** Builds a <dl> of label/value pairs, skipping empty values. */
    function definitionList(pairs) {
        const dl = document.createElement('dl');
        dl.className = 'detail';

        pairs.forEach(function (pair) {
            if (pair[1] === null || pair[1] === undefined || pair[1] === '') return;

            const dt = document.createElement('dt');
            dt.textContent = pair[0];
            const dd = document.createElement('dd');

            if (pair[2] === 'link' && /^https?:\/\//i.test(String(pair[1]))) {
                const a = document.createElement('a');
                a.href = pair[1];
                a.target = '_blank';
                a.rel = 'noopener';
                a.textContent = pair[1];
                dd.append(a);
            } else {
                dd.textContent = pair[1];
            }

            dl.append(dt, dd);
        });

        return dl;
    }

    function section(body, heading) {
        const h = document.createElement('h3');
        h.textContent = heading;
        body.append(h);
    }


    /**
     * Blocking confirmation in the modal. Resolves true only on confirm.
     * A plain one is a heads-up rather than a warning: neutral colours
     * and a primary button. Labels ({yes, no}) replace the buttons' words.
     */
    function confirmModal(title, message, plain, labels) {
        return new Promise(function (resolve) {
            const body = openModal(title);

            if (!body) { resolve(window.confirm(message)); return; }

            const warn = document.createElement('div');
            warn.className = plain ? 'confirm-message confirm-plain' : 'detail-problems confirm-message';
            message.split('\n').forEach(function (line) {
                const p = document.createElement('p');
                p.textContent = line;
                warn.append(p);
            });
            body.append(warn);

            const actions = document.createElement('div');
            actions.className = 'confirm-actions';

            const no = document.createElement('button');
            no.type = 'button';
            no.className = 'btn';
            no.textContent = (labels && labels.no) || (window.STREAMORG_L || {}).cancel || 'Cancel';

            const yes = document.createElement('button');
            yes.type = 'button';
            yes.className = plain ? 'btn primary' : 'btn danger-btn';
            yes.textContent = (labels && labels.yes) || (window.STREAMORG_L || {}).confirm_anyway || 'Confirm';

            let settled = false;
            const finish = function (value) {
                if (settled) return;
                settled = true;
                closeModal();
                resolve(value);
            };

            no.addEventListener('click', function () { finish(false); });
            yes.addEventListener('click', function () { finish(true); });
            modal.querySelectorAll('[data-close-modal]').forEach(function (el) {
                el.addEventListener('click', function () { finish(false); }, { once: true });
            });

            actions.append(no, yes);
            body.append(actions);
            no.focus();
        });
    }

    /**
     * Two streams would overlap (see LivePlanner): the popup that says so
     * and asks what to do. On top, the change as asked, the overlap
     * hatched; below, each way out with its own picture of the result and
     * what it does in words (or why it cannot be taken). Nothing changes
     * until one is picked and applied. Resolves with the choice
     * (push_earlier, push_later, join_earlier, join_later) or null when the
     * creator keeps things as they were, however the popup is closed. The
     * options are a radio group: arrow keys move between the ones that
     * can be taken.
     */
    function liveConflictModal(conflict, round) {
        return new Promise(function (resolve) {
            const L = window.STREAMORG_L || {};
            const body = openModal(conflict.title || '', true);
            if (!body) { resolve(null); return; }

            const wrap = document.createElement('div');
            wrap.className = 'live-conflict';

            const lead = document.createElement('p');
            lead.className = 'live-conflict-lead';
            lead.textContent = conflict.message || '';
            wrap.append(lead);

            const range = liveConflictRange(conflict);
            const roles = { earlier: conflict.earlier.id, later: conflict.later.id };

            const asked = document.createElement('figure');
            asked.className = 'live-conflict-asked';
            const askedCaption = document.createElement('figcaption');
            askedCaption.textContent = (round ? L.conflict_asked_again : L.conflict_asked) || '';
            asked.append(askedCaption, liveTimeline(conflict.asked, range, roles, { overlap: conflict.overlap, raise: conflict.changed, focus: conflict.focus, axis: true }));
            wrap.append(asked);

            const question = document.createElement('p');
            question.className = 'live-conflict-question';
            question.textContent = L.conflict_choose || '';
            wrap.append(question);

            const list = document.createElement('div');
            list.className = 'live-conflict-options';
            list.setAttribute('role', 'radiogroup');
            list.setAttribute('aria-label', L.conflict_choose || '');
            wrap.append(list);

            let picked = null;
            const apply = document.createElement('button');
            const uid = 'live-option-' + Date.now();

            (conflict.options || []).forEach(function (option, index) {
                const letter = String.fromCharCode(65 + index);
                const card = document.createElement(option.ok ? 'button' : 'div');
                card.className = 'live-option' + (option.ok ? '' : ' is-disabled');
                card.setAttribute('role', 'radio');
                card.setAttribute('aria-checked', 'false');
                card.tabIndex = -1;
                const head = document.createElement('span');
                head.className = 'live-option-title';
                head.id = uid + '-' + index;
                const mark = document.createElement('span');
                mark.className = 'live-option-mark';
                mark.textContent = letter;
                const name = document.createElement('strong');
                name.textContent = option.title;
                head.append(mark, name);
                card.append(head);
                card.setAttribute('aria-labelledby', head.id);

                if (!option.ok) {
                    card.setAttribute('aria-disabled', 'true');
                    const tag = document.createElement('span');
                    tag.className = 'live-option-tag';
                    tag.textContent = L.conflict_cannot || '';
                    head.append(tag);
                    const why = document.createElement('span');
                    why.className = 'live-option-reason';
                    why.id = head.id + '-why';
                    why.textContent = option.reason || '';
                    card.append(why);
                    card.setAttribute('aria-describedby', why.id);
                    list.append(card);
                    return;
                }

                card.type = 'button';
                const picture = liveTimeline(option.after, range, roles, { focus: conflict.focus, before: conflict.asked, axis: false });
                picture.setAttribute('aria-hidden', 'true');
                card.append(picture);

                const lines = document.createElement('ul');
                lines.className = 'live-option-lines';
                (option.lines || []).forEach(function (text) {
                    const li = document.createElement('li');
                    li.textContent = text;
                    lines.append(li);
                });
                lines.id = head.id + '-lines';
                card.append(lines);
                card.setAttribute('aria-describedby', lines.id);

                if (option.more) {
                    const more = document.createElement('span');
                    more.className = 'live-option-more';
                    more.textContent = L.conflict_more || '';
                    card.append(more);
                }

                card.addEventListener('click', function () {
                    picked = option.choice;
                    list.querySelectorAll('.live-option').forEach(function (other) {
                        other.classList.toggle('is-picked', other === card);
                        other.setAttribute('aria-checked', other === card ? 'true' : 'false');
                        if (!other.classList.contains('is-disabled')) other.tabIndex = other === card ? 0 : -1;
                    });
                    apply.disabled = false;
                    apply.textContent = (L.conflict_apply || '%s').replace('%s', letter);
                });
                list.append(card);
            });

            const takeable = Array.from(list.querySelectorAll('.live-option:not(.is-disabled)'));
            if (takeable[0]) takeable[0].tabIndex = 0;
            list.addEventListener('keydown', function (event) {
                const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[event.key];
                if (!step || !takeable.length) return;
                event.preventDefault();
                const at = takeable.indexOf(document.activeElement);
                const next = takeable[(at + step + takeable.length) % takeable.length];
                next.focus();
                next.click();
            });

            const actions = document.createElement('div');
            actions.className = 'confirm-actions';
            const keep = document.createElement('button');
            keep.type = 'button';
            keep.className = 'btn';
            keep.textContent = L.conflict_keep || L.cancel || 'Cancel';
            apply.type = 'button';
            apply.className = 'btn primary';
            apply.disabled = true;
            apply.textContent = L.conflict_pick || '';
            actions.append(keep, apply);
            wrap.append(actions);
            body.append(wrap);

            let settled = false;
            const opener = document.activeElement;
            const watch = new MutationObserver(function () {
                if (modal.classList.contains('hidden') || modal.classList.contains('closing') || !wrap.isConnected) finish(null);
            });
            const finish = function (value) {
                if (settled) return;
                settled = true;
                watch.disconnect();
                closeModal();
                if (opener && opener.isConnected && typeof opener.focus === 'function') opener.focus({ preventScroll: true });
                resolve(value);
            };

            keep.addEventListener('click', function () { finish(null); });
            apply.addEventListener('click', function () { if (picked) finish(picked); });
            watch.observe(modal, { attributes: true, attributeFilter: ['class'] });
            watch.observe(body, { childList: true });
            keep.focus({ preventScroll: true });
            modal.querySelector('.modal-panel').scrollTop = 0;
        });
    }

    /**
     * The stretch of time the conflict's pictures show, as wall-clock
     * milliseconds: the two streams and every stream any way out moves,
     * adds or removes, with a margin.
     */
    function liveConflictRange(conflict) {
        const ms = function (wall) { return Date.parse(wall.slice(0, 19) + 'Z'); };
        const before = {};
        (conflict.asked || []).forEach(function (live) { before[live.id] = live; });
        const ids = {};
        ids[conflict.earlier.id] = true;
        ids[conflict.later.id] = true;
        (conflict.options || []).forEach(function (option) {
            if (!option.ok) return;
            const after = {};
            option.after.forEach(function (live) {
                after[live.id] = live;
                const was = before[live.id];
                if (!was || was.start !== live.start || was.end !== live.end) ids[live.id] = true;
            });
            Object.keys(before).forEach(function (id) { if (!after[id]) ids[id] = true; });
        });

        let from = Infinity;
        let to = -Infinity;
        [conflict.asked].concat((conflict.options || []).filter(function (o) { return o.ok; }).map(function (o) { return o.after; })).forEach(function (lives) {
            lives.forEach(function (live) {
                if (!ids[live.id]) return;
                from = Math.min(from, ms(live.start));
                to = Math.max(to, ms(live.end));
            });
        });

        const pad = Math.max(30 * 60000, (to - from) * 0.06);
        return { from: from - pad, to: to + pad };
    }

    /**
     * One picture of streams on a line of time: each stream a bar with its
     * name and its contents inside; the earlier and the later stream of
     * the conflict keep their colours in every picture. In the "as asked"
     * picture the changed stream sits a little lower so both show, and the
     * overlap is hatched. In a way out, streams that moved or grew are
     * outlined.
     */
    function liveTimeline(lives, range, roles, opts) {
        const L = window.STREAMORG_L || {};
        const ms = function (wall) { return Date.parse(wall.slice(0, 19) + 'Z'); };
        const span = range.to - range.from;
        const pct = function (t) { return Math.max(0, Math.min(100, (t - range.from) / span * 100)); };
        const line = document.createElement('div');
        line.className = 'live-tl' + (opts.overlap ? ' has-lanes' : '');

        const place = function (el, from, to) {
            el.style.left = pct(from) + '%';
            el.style.width = Math.max(0.6, pct(to) - pct(from)) + '%';
        };

        const before = {};
        (opts.before || []).forEach(function (live) { before[live.id] = live; });
        lives.forEach(function (live) {
            const from = ms(live.start);
            const to = ms(live.end);
            if (to <= range.from || from >= range.to) return;

            const bar = document.createElement('div');
            bar.className = 'live-tl-bar' + (live.auto ? ' is-auto' : '')
                + (live.id === roles.earlier ? ' is-earlier' : (live.id === roles.later ? ' is-later' : ''))
                + (opts.overlap && live.id === opts.raise ? ' is-raised' : '');
            const was = before[live.id];
            if (opts.before && (!was || was.start !== live.start || was.end !== live.end)) {
                bar.classList.add('is-changed');
                if (was && was.start !== live.start) {
                    const ghost = document.createElement('div');
                    ghost.className = 'live-tl-was';
                    ghost.title = (L.conflict_was || '') + ' · ' + live.name;
                    place(ghost, ms(was.start), ms(was.end));
                    line.append(ghost);
                }
            }
            place(bar, from, to);

            (live.contents || []).forEach(function (item) {
                const a = Math.max(ms(item.start), from);
                const b = Math.min(ms(item.end), to);
                if (b <= a) return;
                const block = document.createElement('span');
                block.className = 'live-tl-item' + (item.id === opts.focus ? ' is-focus' : '') + (item.status !== 'planned' ? ' is-fixed' : '');
                block.style.left = (a - from) / (to - from) * 100 + '%';
                block.style.width = Math.max(1.5, (b - a) / (to - from) * 100) + '%';
                block.title = item.title + ' · ' + item.start.slice(11, 16) + '–' + item.end.slice(11, 16);
                bar.append(block);
            });

            const label = document.createElement('span');
            label.className = 'live-tl-name';
            label.textContent = live.name;
            bar.title = live.name + ' · ' + live.start.slice(11, 16) + '–' + live.end.slice(11, 16);
            bar.append(label);
            line.append(bar);
        });

        if (opts.overlap) {
            const zone = document.createElement('div');
            zone.className = 'live-tl-overlap';
            place(zone, ms(opts.overlap[0]), ms(opts.overlap[1]));
            zone.title = L.conflict_overlap || '';
            line.append(zone);
        }

        if (opts.axis !== false) {
            const axis = document.createElement('div');
            axis.className = 'live-tl-axis';
            const steps = [30, 60, 120, 180, 360, 720, 1440, 2880, 4320, 10080].map(function (m) { return m * 60000; });
            const room = Math.max(3, Math.min(8, Math.floor(Math.min(window.innerWidth, 820) / 85)));
            const step = steps.find(function (s) { return span / s <= room; }) || steps[steps.length - 1];
            for (let t = Math.ceil(range.from / step) * step; t < range.to; t += step) {
                const tick = document.createElement('span');
                tick.className = 'live-tl-tick';
                tick.style.left = pct(t) + '%';
                const wall = new Date(t).toISOString();
                const day = L.conflict_day_first === false ? wall.slice(5, 7) + '/' + wall.slice(8, 10) : wall.slice(8, 10) + '/' + wall.slice(5, 7);
                tick.textContent = wall.slice(11, 16) === '00:00' ? (step >= 1440 * 60000 ? day : '00:00 · ' + day) : wall.slice(11, 16);
                if (wall.slice(11, 16) === '00:00') tick.classList.add('is-day');
                axis.append(tick);
            }
            line.append(axis);
        }

        return line;
    }

    /**
     * Asks about each overlap a save answers with (see liveConflictModal)
     * and sends it again with the choices so far, until it goes through,
     * fails otherwise, or the creator keeps things as they were
     * ({ ok: false, cancelled: true }).
     */
    async function settleConflicts(result, payload, send) {
        let round = 0;
        const before = result && !result.ok && result.conflict ? takeModal() : null;
        while (result && !result.ok && result.conflict) {
            const choice = await liveConflictModal(result.conflict, round++);
            if (!choice) {
                giveModal(before);
                return { ok: false, cancelled: true };
            }
            payload.append('resolve[]', choice);
            result = await send(payload);
        }
        giveModal(before);
        return result;
    }

    /**
     * Sets aside what the modal shows (a form being filled in, kept as
     * it is) so the overlap window can use the modal; giveModal puts it
     * back. Null when no modal is open.
     */
    function takeModal() {
        if (!modal || modal.classList.contains('hidden') || modal.classList.contains('closing')) return null;

        const body = modal.querySelector('#modal-body');
        const kept = {
            title: modal.querySelector('#modal-title').textContent,
            wide: modal.querySelector('.modal-panel').classList.contains('modal-form'),
            nodes: Array.prototype.slice.call(body.childNodes),
            hostedNode: hostedNode,
            hostedHome: hostedHome,
        };

        kept.nodes.forEach(function (node) { node.remove(); });
        hostedNode = null;
        hostedHome = null;
        return kept;
    }

    function giveModal(kept) {
        if (!kept) return;

        const body = openModal(kept.title, kept.wide);
        if (!body) return;

        kept.nodes.forEach(function (node) { body.append(node); });
        hostedNode = kept.hostedNode;
        hostedHome = kept.hostedHome;
    }

    /**
     * New content form: a dry run first. When the content would make two
     * streams meet, the overlap window asks what to do; the answers go
     * along with the real submit. Cancelling keeps the form as it is.
     */
    document.addEventListener('submit', async function (event) {
        const form = event.target;
        if (form.id !== 'add-content' || form.dataset.liveChecked) return;

        event.preventDefault();
        const submitter = event.submitter;
        form.querySelectorAll('input[name="resolve[]"]').forEach(function (input) { input.remove(); });

        const payload = new URLSearchParams(new FormData(form));
        payload.set('live_check', '1');
        const send = function (data) { return postJson('/content', data); };
        const result = await settleConflicts(await send(payload), payload, send);
        if (result && result.cancelled) return;

        payload.getAll('resolve[]').forEach(function (choice) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'resolve[]';
            input.value = choice;
            form.appendChild(input);
        });
        form.dataset.liveChecked = '1';
        form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        delete form.dataset.liveChecked;
    });

    document.addEventListener('submit', async function (event) {
        const form = event.target;
        const button = event.submitter;

        if (!button || !button.dataset.confirm || form.dataset.confirmed) return;

        event.preventDefault();

        if (await confirmModal(button.textContent.trim(), button.dataset.confirm)) {
            form.dataset.confirmed = '1';
            form.requestSubmit(button);
        }
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.content-detail');
        if (button) openContentDetail(button.dataset.id);
    });

    /** Also opened from the planner calendar, which has no row button. */
    async function openContentDetail(id) {
        const body = openModal('');
        if (!body) return;
        modalSkeleton(body);

        const response = await fetch(url('/content/show') + '?id=' + encodeURIComponent(id), {
            headers: { 'Accept': 'application/json' }
        });
        const data = await response.json().catch(function () { return { ok: false }; });

        if (!data.ok) {
            body.textContent = data.error || 'Error';
            return;
        }

        const c = data.content;
        modal.querySelector('#modal-title').textContent = c.title;

        const contentBanner = artBanner(data.images, c.title);
        if (contentBanner) body.append(contentBanner);

        const L = window.STREAMORG_L || {};

        if (data.problems.length) {
            const box = document.createElement('div');
            box.className = 'detail-problems';
            data.problems.forEach(function (text) {
                const p = document.createElement('p');
                p.textContent = text;
                box.append(p);
            });
            body.append(box);
        }

        body.append(definitionList([
            [L.status, c.status_label],
            [L.platform, c.platform_label],
            [L.scheduled, c.scheduled || L.undated],
            [L.deadline, c.deadline],
            [L.started, c.started],
            [L.ended, c.ended],
            [L.peak, c.peak],
            [L.avg, c.avg],
            [L.collab, c.collab],
            [L.vod, c.vod_url, 'link'],
            [L.notes, c.notes],
            [L.created, c.created],
            [L.updated, c.updated]
        ]));

        if (data.games.length) {
            section(body, L.games);

            data.games.forEach(function (g) {
                const card = document.createElement('div');
                card.className = 'detail-game';

                const h = document.createElement('strong');
                h.textContent = g.title;
                card.append(h);

                const pairs = [
                    [L.release, g.release_date],
                    [L.coverage, g.coverage],
                    [L.embargo, g.embargo],
                    [L.note, g.note]
                ];

                if (g.key) {
                    pairs.push(
                        [L.key, g.key.type + ' · ' + g.key.content + ' · ' + g.key.status],
                        [L.platform, g.key.platform],
                        [L.source, g.key.source],
                        [L.redeem_by, g.key.expires]
                    );
                }

                const info = document.createElement('div');
                info.className = 'detail-game-info';
                info.append(h, definitionList(pairs));
                card.replaceChildren(info);

                const images = g.images || {};
                const art = images.portrait || images.header;

                if (art) {
                    const img = document.createElement('img');
                    img.className = 'detail-game-art' + (images.portrait ? '' : ' is-header');
                    img.src = art;
                    img.alt = '';
                    img.loading = 'lazy';
                    card.classList.add('has-art');
                    if (!images.portrait) card.classList.add('wide-art');
                    card.prepend(img);
                }

                body.append(card);
            });
        }

        if (data.collaborators.length) {
            section(body, L.collaborators);
            body.append(definitionList(data.collaborators.map(function (p) {
                return [p.name, p.role + ' · ' + p.confirmation];
            })));
        }

        const actions = document.createElement('div');
        actions.className = 'card-actions detail-actions';

        const edit = document.createElement('button');
        edit.type = 'button';
        edit.className = 'btn primary';
        if (c.status === 'done' || c.status === 'cancelled') {
            edit.textContent = L.reopen || 'Reopen';
            edit.title = (c.status === 'done' ? L.reopen_done_hint : L.reopen_cancelled_hint) || '';
            edit.dataset.contentReopen = c.id;
        } else {
            edit.textContent = L.edit || 'Edit';
            edit.addEventListener('click', function () { editContent(c.id, c.title); });
        }
        actions.append(edit);
        body.append(actions);
    }

    /**
     * Opens a content's edit form: in place on the content page, which
     * holds every edit form, or on the content page from anywhere else
     * (the dashboard).
     */
    function editContent(id, title) {
        const form = document.getElementById('edit-content-' + id);

        if (!form) {
            window.location.href = url('/content') + '?edit=' + encodeURIComponent(id);
            return;
        }

        closeModal(true);

        const opener = document.createElement('button');
        opener.type = 'button';
        opener.hidden = true;
        opener.dataset.modalForm = '#edit-content-' + id;
        opener.dataset.modalTitle = title || '';
        document.body.append(opener);
        opener.click();
        opener.remove();
    }

    onPage(function () {
        const id = new URLSearchParams(window.location.search).get('edit');
        if (!id || !/^\d+$/.test(id) || !document.getElementById('edit-content-' + id)) return;

        history.replaceState(null, '', window.location.pathname + window.location.search.replace(/([?&])edit=\d+&?/, '$1').replace(/[?&]$/, ''));
        const row = document.querySelector('[data-modal-form="#edit-content-' + id + '"]');
        editContent(id, row ? row.dataset.modalTitle : '');
    });

    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('.inline-edit');
        if (!form) return;

        event.preventDefault();

        const output = form.querySelector('.edit-result');
        const submit = form.querySelector('button[type=submit]');
        const payload = new URLSearchParams(new FormData(form));
        payload.set('id', form.dataset.id);

        submit.disabled = true;
        output.textContent = '…';

        let result = await postJson(form.dataset.endpoint, payload);

        if (!result.ok && result.confirm) {
            submit.disabled = false;
            output.textContent = '';

            if (!await confirmModal(result.title || '', result.error || '')) return;

            payload.set('confirm', '1');
            submit.disabled = true;
            output.textContent = '…';
            result = await postJson(form.dataset.endpoint, payload);
        }

        result = await settleConflicts(result, payload, function (data) { return postJson(form.dataset.endpoint, data); });

        if (!result.ok && result.cancelled) {
            submit.disabled = false;
            output.textContent = '';
            return;
        }

        submit.disabled = false;
        output.textContent = (result.ok ? '✔ ' : '✗ ') + (result.message || result.error || '');

        if (result.ok) {
            setTimeout(function () {
                if (window.Turbo) {
                    window.Turbo.visit(window.location.href, { action: 'replace' });
                } else {
                    window.location.reload();
                }
            }, 450);
        }
    });

    function revealToggleEl() {
        return document.getElementById('reveal-toggle');
    }
    const REVEAL_KEY = 'streamorg.reveal';

    function readRevealState() {
        try {
            const raw = window.localStorage.getItem(REVEAL_KEY);
            if (!raw) return false;

            const saved = JSON.parse(raw);

            return !!saved && saved.on === true && saved.session === window.STREAMORG_SESSION;
        } catch (e) {
            return false;
        }
    }

    function writeRevealState(on) {
        try {
            window.localStorage.setItem(REVEAL_KEY, JSON.stringify({
                on: on,
                session: window.STREAMORG_SESSION,
            }));
        } catch (e) { }
    }

    let revealOn = readRevealState();

    /** The key fields the global reveal may fill: never a sealed key (received and never revealed). */
    function keyFields() {
        return Array.prototype.slice.call(document.querySelectorAll('.key-field:not([data-sealed])'));
    }

    function applyMask() {
        document.documentElement.classList.toggle('reveal-on', revealOn);

        keyFields().forEach(function (field) {
            field.classList.toggle('masked', !revealOn);
        });

        Array.prototype.forEach.call(document.querySelectorAll('.key-area'), function (area) {
            area.classList.toggle('masked', !revealOn);
        });

        const revealToggle = revealToggleEl();
        const usermenu = document.getElementById('usermenu');
        const badge = document.getElementById('keys-badge');

        if (usermenu) usermenu.classList.toggle('keys-on', revealOn);
        if (badge) badge.title = revealOn ? badge.dataset.on : badge.dataset.off;

        if (revealToggle) {
            revealToggle.setAttribute('aria-pressed', revealOn ? 'false' : 'true');
            revealToggle.classList.toggle('on', !revealOn);
        }
    }

    /** Fetches any codes not yet loaded, in one request. */
    async function loadCodes(fields) {
        const pending = fields.filter(function (f) { return !f.dataset.loaded && f.dataset.id; });

        if (!pending.length) return;

        const result = await postJson('/keys/reveal-bulk', {
            ids: pending.map(function (f) { return f.dataset.id; }).join(',')
        });

        if (!result.ok) {
            if (result.locked) alert(result.error);
            return;
        }

        pending.forEach(function (field) {
            if ((result.unreadable || []).indexOf(field.dataset.id) !== -1) {
                field.dataset.loaded = '1';
                field.placeholder = result.lost_label || '—';
                return;
            }

            const code = result.keys[field.dataset.id];
            if (code === undefined) return;
            field.dataset.loaded = '1';
            if (!field.value) field.value = code;
        });
    }

    onPage(function () {
        const revealToggle = revealToggleEl();

        revealOn = readRevealState();

        if (revealToggle) {
            revealToggle.addEventListener('click', async function () {
                revealOn = !revealOn;
                applyMask();
                writeRevealState(revealOn);

                if (revealOn) {
                    revealToggle.disabled = true;
                    await loadCodes(keyFields());
                    revealToggle.disabled = false;
                }
            });

            applyMask();

            if (revealOn) {
                loadCodes(keyFields());
            }
        }
    });

    /**
     * Key pickers ([data-key-pick], views/partials/key_pick.php): the
     * kind tabs (game keys, looks, custom prizes), the search (accents and
     * case ignored, every word must match), the filters and quick filters
     * (several keys, sealed), "only chosen", "all" per game, "clear" and
     * the count. A single-choice picker (data-single) keeps one choice
     * across keys and custom prizes, whose radios have different names.
     */
    function pickText(text) {
        return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
    }

    const PICK_INPUT = '[data-key-pick-item] input:is([type="checkbox"], [type="radio"])';

    function refreshKeyPick(box) {
        const words = pickText(box.querySelector('[data-key-pick-search]').value).split(' ').filter(Boolean);
        const onlyBox = box.querySelector('[data-key-pick-only]');
        const only = onlyBox ? onlyBox.checked : false;
        const kind = box.dataset.kind || 'games';
        const filters = Array.prototype.slice.call(box.querySelectorAll('[data-key-pick-filter]'))
            .filter(function (f) { return f.value; })
            .map(function (f) { return [f.dataset.keyPickFilter, f.value]; });
        const flags = Array.prototype.slice.call(box.querySelectorAll('[data-key-pick-flag]:checked'))
            .map(function (f) { return f.dataset.keyPickFlag; });
        let shown = 0;

        box.querySelectorAll('[data-key-pick-group]').forEach(function (group) {
            const inKind = (group.dataset.kind || 'games') === kind;

            group.querySelectorAll('[data-key-pick-item]').forEach(function (item) {
                item.dataset.plain = item.dataset.plain || pickText(item.dataset.search);
                const checked = item.querySelector('input').checked;
                const match = inKind && (!only || checked)
                    && words.every(function (w) { return item.dataset.plain.indexOf(w) !== -1; })
                    && flags.every(function (f) { return item.hasAttribute('data-' + f); })
                    && filters.every(function (f) { return (' ' + (item.getAttribute('data-' + f[0]) || '') + ' ').indexOf(' ' + f[1] + ' ') !== -1; });
                item.hidden = !match;
                if (match) shown++;
            });

            group.hidden = !group.querySelector('[data-key-pick-item]:not([hidden])');
        });

        box.querySelector('[data-key-pick-none]').hidden = shown > 0;

        box.querySelectorAll('[data-key-pick-tab]').forEach(function (tab) {
            tab.setAttribute('aria-checked', tab.dataset.keyPickTab === kind ? 'true' : 'false');
        });

        const count = box.querySelector('[data-key-pick-count]');
        const picked = box.querySelectorAll(PICK_INPUT + ':checked').length;
        count.textContent = count.dataset.template.replace('%d', picked);
        count.hidden = box.hasAttribute('data-single');
        box.querySelector('[data-key-pick-clear]').hidden = picked === 0;
    }

    /** Chooses one key or custom prize in a single-choice picker (the give form), showing its tab. */
    function keyPickChoose(box, name, value) {
        box.querySelectorAll(PICK_INPUT).forEach(function (i) { i.checked = i.name === name && i.value === String(value); });
        const chosen = box.querySelector(PICK_INPUT + ':checked');
        const group = chosen ? chosen.closest('[data-key-pick-group]') : null;
        if (group) box.dataset.kind = group.dataset.kind || 'games';
        refreshKeyPick(box);
        if (chosen) chosen.closest('[data-key-pick-item]').scrollIntoView({ block: 'nearest' });
    }

    onPage(function () {
        document.querySelectorAll('[data-key-pick]').forEach(function (box) {
            box.addEventListener('input', function () { refreshKeyPick(box); });
            box.addEventListener('change', function () { refreshKeyPick(box); });
            box.querySelector('[data-key-pick-search]').addEventListener('keydown', function (event) {
                if (event.key === 'Enter') event.preventDefault();
            });

            box.addEventListener('change', function (event) {
                if (!box.hasAttribute('data-single') || !event.target.matches(PICK_INPUT)) return;
                box.querySelectorAll(PICK_INPUT).forEach(function (i) { if (i !== event.target) i.checked = false; });
                refreshKeyPick(box);
            });

            box.addEventListener('click', function (event) {
                const all = event.target.closest('[data-key-pick-all]');
                const clear = event.target.closest('[data-key-pick-clear]');
                const tab = event.target.closest('[data-key-pick-tab]');

                if (tab) {
                    box.dataset.kind = tab.dataset.keyPickTab;
                    refreshKeyPick(box);
                }

                if (all) {
                    const inputs = all.closest('[data-key-pick-group]').querySelectorAll('[data-key-pick-item]:not([hidden]) input[type="checkbox"]');
                    const every = Array.prototype.every.call(inputs, function (i) { return i.checked; });
                    inputs.forEach(function (i) { i.checked = !every; });
                    refreshKeyPick(box);
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                }

                if (clear) {
                    box.querySelectorAll(PICK_INPUT).forEach(function (i) { i.checked = false; });
                    refreshKeyPick(box);
                    box.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            refreshKeyPick(box);
        });
    });

    /**
     * Keys → Add in batch: rows of games, each with its codes. A new row
     * copies the previous row's choices (not the game or the codes); the
     * batch is saved in one request, an embargo is confirmed first, and
     * the problems come back on their rows.
     */
    onPage(function () {
        const form = document.querySelector('[data-key-batch]');
        if (!form) return;

        const list = form.querySelector('[data-batch-rows]');
        const template = form.querySelector('[data-batch-template]');
        const total = form.querySelector('[data-batch-total]');
        const result = form.querySelector('[data-batch-result]');
        let next = 0;

        function codesOf(row) {
            return row.querySelector('textarea').value.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean).length;
        }

        function refresh() {
            const rows = list.querySelectorAll('[data-batch-row]');
            let codes = 0;

            rows.forEach(function (row, i) {
                const count = codesOf(row);
                const label = row.querySelector('[data-batch-count]');
                codes += count;
                row.querySelector('[data-batch-num]').textContent = String(i + 1);
                label.textContent = count ? label.dataset.template.replace('%d', count) : '';
                row.querySelector('[data-batch-remove]').hidden = rows.length === 1;
            });

            total.textContent = total.dataset.template.replace('%1$d', rows.length).replace('%2$d', codes);
        }

        function addRow(focus) {
            const previous = list.querySelector('[data-batch-row]:last-child');
            const holder = document.createElement('div');
            holder.innerHTML = template.innerHTML.replace(/__I__/g, String(next++));
            const row = holder.firstElementChild;

            if (previous) {
                previous.querySelectorAll('[data-batch-field]').forEach(function (field) {
                    const copy = row.querySelector('[data-batch-field="' + field.dataset.batchField + '"]');
                    if (copy) copy.value = field.value;
                });
            }

            row.querySelector('textarea').classList.toggle('masked', !revealOn);
            list.append(row);
            initPicker(row.querySelector('[data-batch-game]'));
            refresh();

            if (focus) {
                const game = row.querySelector('[data-batch-game]');
                if (game.tomselect) game.tomselect.focus();
                row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            }

            return row;
        }

        form.querySelector('[data-batch-add]').addEventListener('click', function () { addRow(true); });

        list.addEventListener('change', function (event) {
            if (!event.target.matches('[data-batch-game]') || !event.target.value) return;
            const row = event.target.closest('[data-batch-row]');
            if (event.target.value.indexOf('ext:') === 0) return;
            row.classList.remove('needs-game', 'new-game');
            row.querySelector('[data-batch-hint]').hidden = true;
        });

        const paste = form.querySelector('[data-batch-paste]');
        if (paste) {
            paste.querySelector('[data-batch-paste-go]').addEventListener('click', function () {
                fromList(paste);
            });
        }

        list.addEventListener('click', function (event) {
            const remove = event.target.closest('[data-batch-remove]');
            if (!remove) return;
            remove.closest('[data-batch-row]').remove();
            refresh();
        });

        list.addEventListener('input', function (event) {
            if (event.target.matches('textarea')) refresh();
        });

        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            if (form.querySelector('.picker-busy')) {
                result.textContent = (window.STREAMORG_L || {}).picker_adding || '…';
                return;
            }

            const submit = form.querySelector('button[type="submit"]');
            const pending = Array.prototype.slice.call(list.querySelectorAll('[data-batch-game]')).filter(function (s) { return s.value.indexOf('ext:') === 0; });

            if (pending.length) {
                submit.disabled = true;

                for (let i = 0; i < pending.length; i++) {
                    result.textContent = result.dataset.adding.replace('%1$d', i + 1).replace('%2$d', pending.length);
                    if (!await addExternalGame(pending[i].tomselect, pending[i].value)) {
                        submit.disabled = false;
                        result.textContent = '';
                        pending[i].closest('[data-batch-row]').scrollIntoView({ block: 'center', behavior: 'smooth' });
                        return;
                    }
                }

                submit.disabled = false;
            }

            const rows = Array.prototype.slice.call(list.querySelectorAll('[data-batch-row]'));
            const payload = new FormData(form);

            rows.forEach(function (row) {
                row.classList.remove('has-error');
                row.querySelector('[data-batch-error]').hidden = true;
            });

            submit.disabled = true;
            result.textContent = '…';
            let answer = await postJson(form.dataset.endpoint, payload);

            if (!answer.ok && answer.confirm) {
                result.textContent = '';
                if (await confirmModal(answer.title || '', answer.error || '')) {
                    payload.set('confirm', '1');
                    result.textContent = '…';
                    answer = await postJson(form.dataset.endpoint, payload);
                }
            }

            submit.disabled = false;

            if (answer.ok) {
                window.location.href = answer.redirect;
                return;
            }

            result.textContent = answer.confirm ? '' : '✗ ' + (answer.error || '');

            (answer.rows || []).forEach(function (problem) {
                const row = rows[problem.row];
                if (!row) return;
                row.classList.add('has-error');
                const box = row.querySelector('[data-batch-error]');
                box.textContent = problem.error;
                box.hidden = false;
            });

            const first = list.querySelector('.has-error');
            if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        });

        /** Lowercase letters and digits only, for comparing names: "Goblin Cleanup™ - Deluxe" -> "goblincleanupdeluxe". */
        function plain(text) {
            return String(text || '').toLowerCase().normalize('NFD').replace(/[^a-z0-9]/g, '');
        }

        /** A key code: groups like "J3FT8-DFW7Z-HNEPM", or one long run of letters and digits with a digit in it. */
        function isCode(word) {
            return /^[A-Z0-9]{3,}(?:-[A-Z0-9]{3,})+$/i.test(word) || (/^[A-Z0-9]{10,}$/i.test(word) && /\d/.test(word));
        }

        /** The source (origem) a header names, matched against the list's codes and labels; null when none fits. */
        function sourceFor(name, select) {
            const wanted = plain(name);
            if (!wanted) return null;
            const options = Array.prototype.slice.call(select.options);
            const exact = options.find(function (o) { return plain(o.value) === wanted || plain(o.textContent) === wanted; });
            const loose = options.find(function (o) {
                const v = plain(o.value), t = plain(o.textContent);
                return v.indexOf(wanted) === 0 || t.indexOf(wanted) === 0 || wanted.indexOf(v) === 0;
            });
            return (exact || loose || {}).value || null;
        }

        /**
         * Reads a pasted list: "origin:" headers set the source (and "OBS:"
         * the notes) for the lines under them; every other line is "Game
         * name CODE". Codes of the same game, source and notes become one row.
         */
        function readList(text, select) {
            const groups = [];
            const skipped = [];
            let source = null;
            let notes = '';

            text.split(/\r?\n/).forEach(function (raw) {
                const line = raw.trim();
                if (!line) return;

                const origin = line.match(/\b(?:origin|origem)\s*:\s*(.+?)(?=\s*(?:[.;|,]|\bobs\s*:|$))/i);
                const obs = line.match(/\b(?:obs|notes?|notas?)\s*:\s*(.+)$/i);

                if (origin || obs || /^(?:from here|a partir daqui)\b/i.test(line)) {
                    if (origin) {
                        const found = sourceFor(origin[1], select);
                        source = found || 'other';
                        notes = found ? '' : origin[1].trim();
                    }
                    if (obs) notes = (notes ? notes + ' · ' : '') + obs[1].trim();
                    return;
                }

                const parts = line.match(/^(.*\S)\s+(\S+)$/);
                if (!parts || !isCode(parts[2])) {
                    skipped.push(line);
                    return;
                }

                const title = parts[1].replace(/[\s:|–—-]+$/, '');
                const key = plain(title);
                const group = groups.find(function (g) { return g.key === key && g.source === source && g.notes === notes; });

                if (group) group.codes.push(parts[2]);
                else groups.push({ key: key, title: title, source: source, notes: notes, codes: [parts[2]] });
            });

            return { groups: groups, skipped: skipped };
        }

        /** Picks the catalog game with exactly this name; otherwise leaves the name for the picker and says so on the row. */
        async function findGame(row, title) {
            const select = row.querySelector('[data-batch-game]');
            const hint = row.querySelector('[data-batch-hint]');
            let item = null;

            try {
                const response = await fetch(url('/pickers/games') + '?' + new URLSearchParams({ q: title }), { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                item = data.ok ? data.items.find(function (g) { return plain(g.title) === plain(title); }) : null;
            } catch (e) {
                item = null;
            }

            if (item && select.tomselect) {
                rememberGame(item);
                select.tomselect.addOption(Object.assign({ group: 'catalog' }, item));
                select.tomselect.setValue(String(item.id));
                return 'catalog';
            }

            let found = null;
            try {
                const response = await fetch(url('/catalog/search') + '?' + new URLSearchParams({ q: title }), { headers: { 'Accept': 'application/json' } });
                const data = await response.json();
                found = data.ok ? data.results.find(function (r) { return plain(r.title) === plain(title); }) : null;
            } catch (e) {
                found = null;
            }

            if (found && select.tomselect) {
                const option = { id: 'ext:' + found.ref, ref: found.ref, title: found.title, cover: found.image || null, source: found.source || '', group: 'external', deferred: true };
                select.tomselect.addOption(option);
                select.tomselect.addItem(option.id, true);
                row.classList.add('new-game');
                hint.textContent = hint.dataset.newTemplate.replace('%s', found.source || '');
                hint.hidden = false;
                return 'new';
            }

            select.dataset.query = title;
            row.classList.add('needs-game');
            hint.textContent = hint.dataset.template.replace('%s', title);
            hint.hidden = false;
            return 'missing';
        }

        async function fromList(box) {
            const area = box.querySelector('[data-batch-paste-text]');
            const out = box.querySelector('[data-batch-paste-result]');
            const sample = list.querySelector('[data-batch-field="key_platform"]');
            const parsed = readList(area.value, sample);

            if (!parsed.groups.length) {
                out.textContent = out.dataset.none;
                return;
            }

            list.querySelectorAll('[data-batch-row]').forEach(function (row) {
                if (!codesOf(row) && !row.querySelector('[data-batch-game]').value) row.remove();
            });

            const rows = parsed.groups.map(function (group) {
                const row = addRow(false);
                if (group.source) row.querySelector('[data-batch-field="key_platform"]').value = group.source;
                row.querySelector('[data-batch-field="notes"]').value = group.notes;
                row.querySelector('textarea').value = group.codes.join('\n');
                return row;
            });

            refresh();
            area.value = '';
            out.textContent = '…';

            const found = await Promise.all(parsed.groups.map(function (group, i) { return findGame(rows[i], group.title); }));
            const count = function (kind) { return found.filter(function (k) { return k === kind; }).length; };

            out.textContent = out.dataset.done.replace('%1$d', parsed.groups.length).replace('%2$d', count('catalog'))
                .replace('%3$d', count('new')).replace('%4$d', count('missing'))
                + (parsed.skipped.length ? ' ' + out.dataset.skipped.replace('%d', parsed.skipped.length) : '');
            box.open = false;

            const first = list.querySelector('.needs-game');
            if (first) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }

        addRow(false);
    });

    /**
     * Keys → Transfers: the confirmation naming the creator and how many
     * keys go (a bundle counts all its keys) before sending. The key list
     * is a key picker ([data-key-pick]).
     */
    onPage(function () {
        const form = document.querySelector('[data-transfer-form]');
        if (!form) return;

        const handle = form.querySelector('[data-transfer-handle]');
        const submit = form.querySelector('[data-confirm-template]');

        function refresh() {
            let picked = 0;
            form.querySelectorAll('input[name="key_ids[]"]:checked').forEach(function (input) {
                picked += parseInt(input.dataset.keyCount || '1', 10);
            });
            const who = handle.value.trim().replace(/^@+/, '');

            submit.disabled = picked === 0;
            submit.dataset.confirm = submit.dataset.confirmTemplate.replace('%1$d', picked).replace('%2$s', '@' + who);
        }

        form.addEventListener('change', refresh);
        form.addEventListener('click', refresh);
        form.addEventListener('submit', refresh);
        handle.addEventListener('input', refresh);

        refresh();

        const first = form.querySelector('input[name="key_ids[]"]:checked');
        if (first && window.location.hash === '#send') handle.focus();
    });

    /**
     * Reveals a sealed key (received, never seen): the server first answers
     * with a warning, and only a confirmed second request shows the code,
     * which is then logged in the key's history for good.
     */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.key-unseal');
        if (!button) return;

        button.disabled = true;
        let result = await postJson('/keys/reveal', { id: button.dataset.id });

        if (!result.ok && result.sealed) {
            if (!await confirmModal(result.title || '', result.error || '')) {
                button.disabled = false;
                return;
            }

            result = await postJson('/keys/reveal', { id: button.dataset.id, confirm: '1' });
        }

        button.disabled = false;

        if (!result.ok) {
            alert(result.error || 'Error');
            return;
        }

        const cell = button.closest('.keycell');
        const keyfield = cell.querySelector('.keyfield');
        const field = keyfield.querySelector('.key-field');

        delete field.dataset.sealed;
        field.value = result.key_code;
        field.dataset.loaded = '1';
        field.classList.remove('masked');
        keyfield.hidden = false;
        button.closest('.keyseal').remove();
    });

    /**
     * "Activate on Steam" (or GOG) in the vault: a sealed key warns first
     * that activating reads its code. The store's tab is opened right
     * away, while the click still counts (so it is not blocked as a
     * pop-up), and pointed at the redeem page once the code arrives. The
     * vault then waits with a question: only a "yes" marks the key used.
     */
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.key-activate');
        if (!button) return;

        const L = window.STREAMORG_L || {};
        const store = button.dataset.store || '';
        const sealed = button.hasAttribute('data-sealed');

        if (sealed && !await confirmModal(L.activate_sealed_title || '', (L.activate_sealed || '').replace('%s', store))) return;

        const tab = window.open('', '_blank');
        button.disabled = true;
        const result = await postJson('/keys/reveal', { id: button.dataset.id, confirm: sealed ? '1' : '' });
        button.disabled = false;

        if (!result.ok) {
            if (tab) tab.close();
            alert(result.error || 'Error');
            return;
        }

        const url = (button.dataset.redeem || '').replace('%7Bcode%7D', encodeURIComponent(result.key_code));

        if (tab) {
            tab.opener = null;
            tab.location.href = url;
        } else if (!window.open(url, '_blank', 'noopener')) {
            alert(L.activate_blocked || '');
            return;
        }

        const done = await confirmModal(
            (L.activate_title || '').replace('%s', store),
            (L.activate_ask || '').replace('%s', store),
            true,
            { yes: L.activate_yes, no: L.activate_no }
        );

        if (done) {
            const saved = await postJson('/keys/status', { id: button.dataset.id, status: 'used', confirm: '1' });
            if (!saved.ok) alert(saved.error || 'Error');
        }

        if (sealed || done) {
            if (window.Turbo) window.Turbo.visit(location.href, { action: 'replace' });
            else location.reload();
        }
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.key-load');
        if (!button) return;

        const field = button.closest('.keyfield').querySelector('.key-field');
        button.disabled = true;
        await loadCodes([field]);
        button.disabled = false;
        field.classList.toggle('masked', !revealOn);
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.key-copy');
        if (!button) return;

        const field = button.closest('.keyfield').querySelector('.key-field');

        if (!field.value) {
            button.disabled = true;
            await loadCodes([field]);
            button.disabled = false;
        }

        if (!field.value) return;

        const done = function () {
            if (!button.dataset.icon) button.dataset.icon = button.innerHTML;
            button.textContent = '✔';
            clearTimeout(button._restore);
            button._restore = setTimeout(function () {
                button.innerHTML = button.dataset.icon;
                delete button.dataset.icon;
            }, 1200);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(field.value).then(done, function () {});
            return;
        }

        const wasMasked = field.classList.contains('masked');
        field.classList.remove('masked');
        field.select();
        try { document.execCommand('copy'); done(); } catch (e) { }
        field.classList.toggle('masked', wasMasked);
        window.getSelection().removeAllRanges();
    });

    function peekButton(event) {
        return event.target instanceof Element ? event.target.closest('.key-peek') : null;
    }

    function peekStart(event) {
        const button = peekButton(event);
        if (!button) return;

        const field = button.closest('.keyfield').querySelector('.key-field');
        if (!field) return;

        event.preventDefault();

        if (!field.value && field.dataset.id) {
            loadCodes([field]).then(function () {
                if (button.dataset.holding) field.classList.remove('masked');
            });
        }

        button.dataset.holding = '1';
        button.classList.add('peeking');
        field.classList.remove('masked');
    }

    function peekEnd(event) {
        const button = peekButton(event);
        if (!button || !button.dataset.holding) return;

        delete button.dataset.holding;
        button.classList.remove('peeking');

        const field = button.closest('.keyfield').querySelector('.key-field');
        if (field) field.classList.toggle('masked', !revealOn);
    }

    ['mousedown', 'touchstart'].forEach(function (type) {
        document.addEventListener(type, peekStart, { passive: false });
    });

    ['mouseup', 'mouseleave', 'touchend', 'touchcancel', 'blur'].forEach(function (type) {
        document.addEventListener(type, peekEnd, true);
    });

    window.addEventListener('blur', function () {
        document.querySelectorAll('.key-peek[data-holding]').forEach(function (button) {
            peekEnd({ target: button });
        });
    });

    function applyColumns(table, hidden) {
        table.querySelectorAll('[data-col]').forEach(function (cell) {
            cell.style.display = hidden.indexOf(cell.dataset.col) === -1 ? '' : 'none';
        });
        layoutRows(table);
    }

    /**
     * Rounds the last shown cell of each row, and lines up the game art of
     * rows that have it: the art starts at the first column after the
     * buttons and each cell shows its own slice of it.
     */
    function layoutRows(table) {
        if (!table.tBodies[0]) return;

        const rows = Array.prototype.filter.call(table.tBodies[0].rows, function (row) { return !row.classList.contains('editrow'); });
        if (!rows.length) return;

        const sample = rows[0];
        const xs = [];
        let artX = null;
        let lastShown = -1;

        Array.prototype.forEach.call(sample.cells, function (cell, i) {
            const visible = cell.style.display !== 'none' && cell.offsetWidth > 0;
            xs.push(cell.offsetLeft);
            if (!visible) return;
            lastShown = i;
            if (artX === null && !cell.classList.contains('rowactions') && !cell.classList.contains('no-art')) artX = cell.offsetLeft;
        });

        table.style.setProperty('--art-x', (artX || 0) + 'px');

        rows.forEach(function (row) {
            if (row.cells.length !== xs.length) return;
            const art = row.hasAttribute('data-row-art');

            Array.prototype.forEach.call(row.cells, function (cell, i) {
                cell.classList.toggle('cell-last', i === lastShown);
                if (art) cell.style.setProperty('--cell-x', xs[i] + 'px');
            });
        });
    }

    /**
     * Puts the columns in the user's order: cells with data-col move,
     * cells without one (the row's buttons) keep their place at the start.
     * Columns missing from the order stay after the ordered ones.
     */
    function applyOrder(table, order) {
        if (!order.length) return;

        const rank = function (col) {
            const i = order.indexOf(col);
            return i === -1 ? order.length : i;
        };

        Array.prototype.forEach.call(table.rows, function (row) {
            const cells = Array.prototype.filter.call(row.cells, function (cell) { return cell.dataset.col; });
            if (cells.length < 2) return;

            cells
                .map(function (cell, i) { return { cell: cell, i: i }; })
                .sort(function (a, b) { return rank(a.cell.dataset.col) - rank(b.cell.dataset.col) || a.i - b.i; })
                .forEach(function (item) { row.appendChild(item.cell); });
        });
        layoutRows(table);
    }

    /**
     * A giveaway's keyword, filled from its name while the person has not
     * typed one: the first word that says something (not "giveaway", "the",
     * "de"...), without accents, cut to 20 characters, with _2, _3... when
     * an active giveaway already uses it. Typing in the field stops it;
     * emptying it starts it again.
     * The examples in the field's help follow what it holds.
     */
    function keywordFrom(title, skip, taken) {
        const words = title.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ').trim().split(' ')
            .filter(function (w) { return w !== '' && skip.indexOf(w) === -1 && !/^(19|20)\d\d$/.test(w); });
        if (!words.length) return '';
        let word = words[0].length < 3 && words[1] ? words[0] + '_' + words[1] : words[0];
        word = word.slice(0, 20);
        if (word.length < 2) return '';
        let candidate = word;
        for (let n = 2; taken.indexOf(candidate) !== -1 && n < 100; n++) candidate = word.slice(0, 20 - String(n).length - 1) + '_' + n;
        return candidate;
    }

    onPage(function () {
        document.querySelectorAll('input[data-keyword]').forEach(function (field) {
            const form = field.form;
            const source = form && form.querySelector('[data-keyword-source]');
            const skip = (field.dataset.keywordWords || '').split(',').map(function (w) { return w.trim(); });
            let taken = [];
            try { taken = JSON.parse(field.dataset.keywordTaken || '[]'); } catch (e) { taken = []; }

            const showExample = function () {
                const value = field.value.trim();
                if (!value) return;
                form.querySelectorAll('[data-keyword-example]').forEach(function (span) { span.textContent = value; });
            };

            if (source) {
                source.addEventListener('input', function () {
                    if (!field.hasAttribute('data-keyword-auto')) return;
                    field.value = keywordFrom(source.value, skip, taken);
                    showExample();
                });
            }
            field.addEventListener('input', function () {
                field.value = field.value.toLowerCase().replace(/[^a-z0-9_]/g, '');
                if (field.value === '') field.setAttribute('data-keyword-auto', ''); else field.removeAttribute('data-keyword-auto');
                showExample();
            });
        });
    });

    /**
     * Column chooser: tick the columns to show, and put them in any order,
     * by dragging or with the arrows. Saved per user and table.
     */
    onPage(function () {
        document.querySelectorAll('table[data-table]').forEach(function (table) {
            const name = table.dataset.table;
            const prefKey = 'columns.' + name;
            const orderKey = prefKey + '.order';
            const prefs = window.STREAMORG_PREFS || {};
            const L = window.STREAMORG_L || {};
            const headers = Array.prototype.slice.call(table.querySelectorAll('thead th[data-col]'));
            if (!headers.length) return;

            let hidden = Array.isArray(prefs[prefKey]) ? prefs[prefKey].slice()
                : headers.filter(function (th) { return th.hasAttribute('data-col-off'); }).map(function (th) { return th.dataset.col; });
            let order = Array.isArray(prefs[orderKey]) ? prefs[orderKey].slice() : [];

            const labels = {};
            const defaults = headers.map(function (th) {
                labels[th.dataset.col] = th.textContent.trim() || th.dataset.col;
                return th.dataset.col;
            });

            applyOrder(table, order);
            applyColumns(table, hidden);

            const current = function () {
                return Array.prototype.map.call(table.querySelectorAll('thead th[data-col]'), function (th) { return th.dataset.col; });
            };

            const wrap = document.createElement('details');
            wrap.className = 'columns-picker';

            const summary = document.createElement('summary');
            summary.textContent = L.columns || 'Columns';
            wrap.append(summary);

            const list = document.createElement('div');
            list.className = 'columns-list';

            const hint = document.createElement('p');
            hint.className = 'columns-hint';
            hint.textContent = L.columns_hint || '';

            const items = document.createElement('ol');
            items.className = 'columns-items';

            const reset = document.createElement('button');
            reset.type = 'button';
            reset.className = 'btn small ghost columns-reset';
            reset.textContent = L.columns_reset || 'Reset';

            const save = function (key, value) {
                postJson('/preferences', { key: key, value: JSON.stringify(value) });
            };

            const commitOrder = function () {
                order = Array.prototype.map.call(items.children, function (li) { return li.dataset.col; });
                applyOrder(table, order);
                applyColumns(table, hidden);
                save(orderKey, order);
                refreshArrows();
            };

            const refreshArrows = function () {
                Array.prototype.forEach.call(items.children, function (li, i) {
                    li.querySelector('[data-col-up]').disabled = i === 0;
                    li.querySelector('[data-col-down]').disabled = i === items.children.length - 1;
                });
            };

            const arrow = function (label, glyph, attr) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'col-move';
                button.setAttribute(attr, '');
                button.setAttribute('aria-label', label);
                button.title = label;
                button.textContent = glyph;
                return button;
            };

            const build = function () {
                items.innerHTML = '';

                current().forEach(function (col) {
                    const li = document.createElement('li');
                    li.dataset.col = col;
                    li.draggable = true;

                    const grip = document.createElement('span');
                    grip.className = 'col-grip';
                    grip.setAttribute('aria-hidden', 'true');
                    grip.textContent = '⋮⋮';

                    const label = document.createElement('label');
                    label.className = 'inline';
                    const box = document.createElement('input');
                    box.type = 'checkbox';
                    box.checked = hidden.indexOf(col) === -1;
                    const text = document.createElement('span');
                    text.textContent = labels[col];
                    label.append(box, text);

                    box.addEventListener('change', function () {
                        hidden = box.checked
                            ? hidden.filter(function (c) { return c !== col; })
                            : hidden.concat([col]);
                        applyColumns(table, hidden);
                        save(prefKey, hidden);
                    });

                    const up = arrow((L.move_up || 'Move up') + ': ' + labels[col], '↑', 'data-col-up');
                    const down = arrow((L.move_down || 'Move down') + ': ' + labels[col], '↓', 'data-col-down');

                    up.addEventListener('click', function () {
                        if (li.previousElementSibling) items.insertBefore(li, li.previousElementSibling);
                        commitOrder();
                        up.disabled ? down.focus() : up.focus();
                    });

                    down.addEventListener('click', function () {
                        if (li.nextElementSibling) items.insertBefore(li.nextElementSibling, li);
                        commitOrder();
                        down.disabled ? up.focus() : down.focus();
                    });

                    li.addEventListener('dragstart', function (event) {
                        li.classList.add('dragging');
                        event.dataTransfer.effectAllowed = 'move';
                        event.dataTransfer.setData('text/plain', col);
                    });

                    li.addEventListener('dragend', function () {
                        li.classList.remove('dragging');
                        commitOrder();
                    });

                    li.append(grip, label, up, down);
                    items.append(li);
                });

                refreshArrows();
            };

            items.addEventListener('dragover', function (event) {
                const dragging = items.querySelector('.dragging');
                if (!dragging) return;
                event.preventDefault();

                const after = Array.prototype.find.call(items.children, function (li) {
                    if (li === dragging) return false;
                    const box = li.getBoundingClientRect();
                    return event.clientY < box.top + box.height / 2;
                });

                if (after) items.insertBefore(dragging, after);
                else items.append(dragging);
            });

            reset.addEventListener('click', function () {
                hidden = [];
                order = defaults.slice();
                applyOrder(table, order);
                applyColumns(table, hidden);
                save(prefKey, hidden);
                save(orderKey, []);
                order = [];
                build();
            });

            build();
            list.append(hint, items, reset);
            wrap.append(list);

            const card = table.closest('.card');
            const head = card ? card.querySelector('.card-head') : null;
            const target = table.closest('.table-wrap') || table;

            if (head) {
                head.append(wrap);
            } else {
                target.parentNode.insertBefore(wrap, target);
            }
        });
    });

    /**
     * Sortable tables (data-sortable): a click on a column title sorts by
     * it, a second click the other way round, a third goes back to the
     * page's own order. Empty cells always stay at the bottom. A cell can
     * give its own value in data-sort (dates as numbers); a select sorts
     * by its chosen option. Rows of an inline edit form travel with their
     * row. The choice is remembered per table in this browser.
     */
    function sortValue(cell) {
        if (!cell) return '';
        if (cell.dataset.sort !== undefined) return cell.dataset.sort;

        const select = cell.querySelector('select');
        if (select && select.selectedIndex >= 0) return select.options[select.selectedIndex].text.trim();

        const text = cell.textContent.replace(/\s+/g, ' ').trim();
        return text === '—' ? '' : text;
    }

    function sortRows(table, index, dir) {
        const body = table.tBodies[0];
        if (!body) return;

        const groups = [];
        Array.prototype.forEach.call(body.rows, function (row) {
            if (row.classList.contains('editrow') && groups.length) groups[groups.length - 1].push(row);
            else groups.push([row]);
        });

        groups.forEach(function (group, i) {
            if (group[0].dataset.order === undefined) group[0].dataset.order = String(i);
        });

        const collator = new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
        const number = function (v) { return /^-?\d+([.,]\d+)?$/.test(v) ? parseFloat(v.replace(',', '.')) : NaN; };

        const keyed = groups.map(function (group) {
            return { group: group, order: Number(group[0].dataset.order), value: dir === 0 ? '' : sortValue(group[0].cells[index]) };
        });

        keyed.sort(function (a, b) {
            if (dir === 0) return a.order - b.order;
            if ((a.value === '') !== (b.value === '')) return a.value === '' ? 1 : -1;

            const na = number(a.value);
            const nb = number(b.value);
            const compared = !isNaN(na) && !isNaN(nb) ? na - nb : collator.compare(a.value, b.value);

            return compared * dir || a.order - b.order;
        });

        keyed.forEach(function (item) {
            item.group.forEach(function (row) { body.appendChild(row); });
        });

        pageRows(table);
    }

    const PAGE_SIZE = 50;

    /**
     * Long lists show their rows a page at a time: the first ones, then
     * more as the end of the list comes into view (or "Show more" is
     * pressed). Sorting still covers every row; a row the page points at
     * (just added) is always shown.
     */
    function pageRows(table, more) {
        const body = table.tBodies[0];
        if (!body) return;

        const rows = Array.prototype.filter.call(body.rows, function (row) { return !row.classList.contains('editrow'); });
        const wrap = table.closest('.table-wrap') || table;
        let bar = wrap.nextElementSibling && wrap.nextElementSibling.classList.contains('list-more') ? wrap.nextElementSibling : null;

        if (rows.length <= PAGE_SIZE) {
            if (bar) bar.remove();
            return;
        }

        const pinned = rows.findIndex(function (row) { return row.classList.contains('just-added') || row.matches(':target'); });
        let shown = Math.max(Number(table.dataset.shown || PAGE_SIZE) + (more ? PAGE_SIZE : 0), pinned + 1);
        shown = Math.min(shown, rows.length);
        table.dataset.shown = String(shown);

        rows.forEach(function (row, i) { row.classList.toggle('page-hidden', i >= shown); });

        const L = window.STREAMORG_L || {};

        if (!bar) {
            bar = document.createElement('div');
            bar.className = 'list-more';
            bar.innerHTML = '<span class="list-more-count"></span><button type="button" class="btn small"></button>';
            bar.querySelector('button').addEventListener('click', function () { pageRows(table, true); });
            wrap.after(bar);

            if (window.IntersectionObserver) {
                const watch = new IntersectionObserver(function (entries) {
                    if (entries.some(function (entry) { return entry.isIntersecting; }) && Number(table.dataset.shown) < table.tBodies[0].rows.length) {
                        pageRows(table, true);
                    }
                }, { rootMargin: '0px 0px 400px 0px' });
                watch.observe(bar);
                bar._watch = watch;
            }
        }

        bar.querySelector('.list-more-count').textContent = (L.list_showing || '%1$s / %2$s').replace('%1$s', shown).replace('%2$s', rows.length);
        bar.querySelector('button').textContent = L.list_more || '+';
        bar.classList.toggle('done', shown >= rows.length);
    }

    function storedSort(key) {
        try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) { return null; }
    }

    function storeSort(key, value) {
        try {
            if (value) localStorage.setItem(key, JSON.stringify(value));
            else localStorage.removeItem(key);
        } catch (e) { }
    }

    onPage(function () {
        document.querySelectorAll('table[data-sortable]').forEach(function (table, n) {
            if (table.dataset.sortReady) return;
            table.dataset.sortReady = '1';

            const key = 'sort.' + (table.dataset.table || location.pathname + '.' + n);
            const headers = Array.prototype.slice.call(table.tHead ? table.tHead.rows[0].cells : []);
            const L = window.STREAMORG_L || {};

            const show = function (active, dir) {
                headers.forEach(function (th) {
                    if (th.classList.contains('col-actions') || th.hasAttribute('data-nosort')) return;
                    th.setAttribute('aria-sort', th === active && dir ? (dir > 0 ? 'ascending' : 'descending') : 'none');
                });
            };

            headers.forEach(function (th, index) {
                if (th.classList.contains('col-actions') || th.hasAttribute('data-nosort') || !th.textContent.trim()) return;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'th-sort';
                button.title = (L.sort_by || 'Sort by %s').replace('%s', th.textContent.trim());
                while (th.firstChild) button.appendChild(th.firstChild);
                th.appendChild(button);

                button.addEventListener('click', function () {
                    const current = th.getAttribute('aria-sort');
                    const dir = current === 'ascending' ? -1 : current === 'descending' ? 0 : 1;

                    sortRows(table, th.cellIndex, dir);
                    show(th, dir);
                    storeSort(key, dir ? { col: th.dataset.col || null, index: index, dir: dir } : null);
                });
            });

            show(null, 0);

            const saved = storedSort(key);
            const target = saved && (saved.col
                ? table.tHead.querySelector('th[data-col="' + saved.col + '"]')
                : headers[saved.index]);

            if (target && target.querySelector('.th-sort')) {
                sortRows(table, target.cellIndex, saved.dir);
                show(target, saved.dir);
            }
        });

        document.querySelectorAll('.table-wrap').forEach(function (wrap) {
            if (wrap.dataset.edgeReady) return;
            wrap.dataset.edgeReady = '1';

            const edge = function () {
                const room = wrap.scrollWidth - wrap.clientWidth;
                wrap.classList.toggle('scrolled', wrap.scrollLeft > 2);
                wrap.classList.toggle('fade-left', room > 2 && wrap.scrollLeft > 2);
                wrap.classList.toggle('fade-right', room > 2 && wrap.scrollLeft < room - 2);
            };
            wrap.addEventListener('scroll', function () { edge(); closeRowMenus(); }, { passive: true });
            edge();

            const table = wrap.querySelector(':scope > table');
            if (table) {
                pageRows(table);
                layoutRows(table);
            }

            if (window.ResizeObserver) {
                const watch = new ResizeObserver(function () {
                    edge();
                    if (table) layoutRows(table);
                });
                watch.observe(wrap);
                if (table) watch.observe(table);
            }
        });

        document.querySelectorAll('table[data-sortable] td.rowactions').forEach(function (cell) {
            if (cell.dataset.menuReady) return;
            cell.dataset.menuReady = '1';

            const buttons = cell.querySelectorAll('.btn');
            if (buttons.length < 2) return;
            if (buttons.length <= 3 && Array.prototype.every.call(buttons, function (button) { return button.querySelector(':scope > .btn-label'); })) return;

            const menu = document.createElement('div');
            menu.className = 'rowactions-menu';
            menu.setAttribute('role', 'menu');
            while (cell.firstChild) menu.appendChild(cell.firstChild);

            const more = document.createElement('button');
            more.type = 'button';
            more.className = 'btn small row-more';
            more.setAttribute('aria-haspopup', 'menu');
            more.setAttribute('aria-expanded', 'false');
            more.setAttribute('aria-label', (window.STREAMORG_L || {}).more_actions || 'More actions');
            more.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';

            cell.classList.add('has-menu');
            cell.append(more, menu);
        });
    });

    /** Takes the sort buttons and row menus out again before Turbo keeps a copy of the page, whose listeners would be gone. */
    function undoTableExtras() {
        closeRowMenus();

        document.querySelectorAll('.columns-picker').forEach(function (picker) { picker.remove(); });

        document.querySelectorAll('th .th-sort').forEach(function (button) {
            const th = button.parentNode;
            while (button.firstChild) th.insertBefore(button.firstChild, button);
            button.remove();
        });

        document.querySelectorAll('td.rowactions.has-menu').forEach(function (cell) {
            const menu = cell.querySelector('.rowactions-menu');
            const more = cell.querySelector('.row-more');
            if (more) more.remove();
            if (menu) {
                while (menu.firstChild) cell.insertBefore(menu.firstChild, menu);
                menu.remove();
            }
            cell.classList.remove('has-menu');
        });

        document.querySelectorAll('.list-more').forEach(function (bar) {
            if (bar._watch) bar._watch.disconnect();
            bar.remove();
        });

        document.querySelectorAll('table[data-shown]').forEach(function (table) {
            delete table.dataset.shown;
            table.querySelectorAll('tr.page-hidden').forEach(function (row) { row.classList.remove('page-hidden'); });
        });

        document.querySelectorAll('[data-sort-ready], [data-menu-ready], [data-edge-ready]').forEach(function (node) {
            delete node.dataset.sortReady;
            delete node.dataset.menuReady;
            delete node.dataset.edgeReady;
        });
    }

    /** Marks a button as working: an icon button spins its icon, a text button shows "…" meanwhile. */
    function setBusy(button, on) {
        button.disabled = on;

        if (button.querySelector('.btn-label')) {
            button.classList.toggle('is-busy', on);
            return;
        }

        if (on) {
            button.dataset.busyLabel = button.textContent;
            button.textContent = '…';
        } else if (button.dataset.busyLabel !== undefined) {
            button.textContent = button.dataset.busyLabel;
            delete button.dataset.busyLabel;
        }
    }

    /** Tooltips of the icon buttons: the button's label, with its hint (its title) underneath. */
    const tooltip = { box: null, owner: null };

    function hideTip() {
        if (tooltip.box) tooltip.box.classList.remove('show');
        tooltip.owner = null;
    }

    function showTip(button) {
        const label = button.querySelector(':scope > .btn-label');
        if (!label || button.closest('td.menu-open')) return;

        if (button.hasAttribute('title')) {
            button.dataset.tipHint = button.getAttribute('title');
            button.removeAttribute('title');
        }

        if (!tooltip.box || !tooltip.box.isConnected) {
            tooltip.box = document.createElement('div');
            tooltip.box.className = 'tip';
            tooltip.box.setAttribute('aria-hidden', 'true');
            document.body.append(tooltip.box);
        }

        const box = tooltip.box;
        box.textContent = label.textContent.trim();

        if (button.dataset.tipHint) {
            const hint = document.createElement('small');
            hint.textContent = button.dataset.tipHint;
            box.append(hint);
        }

        tooltip.owner = button;
        box.classList.remove('below', 'show');
        box.style.left = '0px';
        box.style.top = '0px';

        const at = button.getBoundingClientRect();
        const width = box.offsetWidth;
        const height = box.offsetHeight;
        const left = Math.max(8, Math.min(at.left + at.width / 2 - width / 2, window.innerWidth - width - 8));
        let top = at.top - height - 9;

        if (top < 8) {
            top = at.bottom + 9;
            box.classList.add('below');
        }

        box.style.left = left + 'px';
        box.style.top = top + 'px';
        box.style.setProperty('--tip-arrow', Math.round(at.left + at.width / 2 - left) + 'px');
        requestAnimationFrame(function () { if (tooltip.owner === button) box.classList.add('show'); });
    }

    document.addEventListener('pointerover', function (event) {
        if (event.pointerType === 'touch') return;
        const button = event.target.closest('.btn');

        if (button && button !== tooltip.owner && button.querySelector(':scope > .btn-label')) {
            showTip(button);
        } else if (!button && tooltip.owner) {
            hideTip();
        }
    });

    document.addEventListener('pointerout', function (event) {
        if (tooltip.owner && !tooltip.owner.contains(event.relatedTarget)) hideTip();
    });

    document.addEventListener('focusin', function (event) {
        const button = event.target.closest && event.target.closest('.btn');
        if (button && button.matches(':focus-visible')) showTip(button);
    });

    document.addEventListener('focusout', hideTip);
    document.addEventListener('pointerdown', hideTip);
    document.addEventListener('scroll', hideTip, true);
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hideTip(); });

    /** The "⋮" of a row on small screens: opens that row's buttons in a small menu beside it. */
    function closeRowMenus() {
        document.querySelectorAll('td.rowactions.menu-open').forEach(function (cell) {
            cell.classList.remove('menu-open');
            const menu = cell.querySelector('.rowactions-menu');
            if (menu) menu.removeAttribute('style');
            const more = cell.querySelector('.row-more');
            if (more) more.setAttribute('aria-expanded', 'false');
        });
    }

    function openRowMenu(cell, more) {
        const menu = cell.querySelector('.rowactions-menu');
        cell.classList.add('menu-open');
        more.setAttribute('aria-expanded', 'true');

        const at = more.getBoundingClientRect();
        const height = menu.offsetHeight;
        const below = at.bottom + 6 + height <= window.innerHeight - 8;

        menu.style.left = Math.max(8, Math.min(at.left, window.innerWidth - menu.offsetWidth - 8)) + 'px';
        menu.style.top = (below ? at.bottom + 6 : Math.max(8, at.top - 6 - height)) + 'px';

        const first = menu.querySelector('.btn, a, button');
        if (first) first.focus({ preventScroll: true });
    }

    document.addEventListener('click', function (event) {
        const more = event.target.closest('.row-more');

        if (more) {
            const cell = more.closest('td.rowactions');
            const wasOpen = cell.classList.contains('menu-open');
            closeRowMenus();
            if (!wasOpen) openRowMenu(cell, more);
            return;
        }

        if (event.target.closest('.rowactions-menu')) {
            setTimeout(closeRowMenus, 0);
            return;
        }

        closeRowMenus();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeRowMenus();
    });

    window.addEventListener('resize', closeRowMenus);
    window.addEventListener('scroll', closeRowMenus, { passive: true });

    function detailKeyField(id) {
        const source = document.querySelector('tr[data-key-id="' + id + '"] .keycell .keyfield');
        if (!source || source.hidden) return null;

        const copy = source.cloneNode(true);
        const original = source.querySelector('.key-field');
        const field = copy.querySelector('.key-field');

        field.value = original.value;
        if (!field.value) delete field.dataset.loaded;
        field.classList.toggle('masked', !revealOn);

        return copy;
    }

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.key-detail');
        if (!button) return;

        const body = openModal('');
        if (!body) return;
        modalSkeleton(body);

        const response = await fetch(url('/keys/show') + '?id=' + encodeURIComponent(button.dataset.id), {
            headers: { 'Accept': 'application/json' }
        });
        const data = await response.json().catch(function () { return { ok: false }; });

        if (!data.ok) { body.textContent = data.error || 'Error'; return; }

        const k = data.key;
        const L = window.STREAMORG_L || {};
        modal.querySelector('#modal-title').textContent = k.game;

        const keyBanner = artBanner(k.images, k.game);
        if (keyBanner) body.append(keyBanner);

        if (data.embargo && data.embargo.active) {
            const box = document.createElement('div');
            box.className = 'detail-problems';
            const p = document.createElement('p');
            p.textContent = (L.under_embargo_until || 'Under embargo until %s.').replace('%s', data.embargo.lifts)
                + ' (' + data.embargo.kind + (data.embargo.label ? ' — ' + data.embargo.label : '') + ')';
            box.append(p);
            body.append(box);
        }

        const details = definitionList([
            [L.status, k.status],
            [L.key_type, k.key_type],
            [L.content_type, k.content_type],
            [L.platform, k.platform],
            [L.source, k.source],
            [L.region, k.region],
            [L.redeem_by, k.expires],
            [L.received, k.received],
            [L.activated, k.activated],
            [L.provenance, k.provenance],
            [L.notes, k.notes],
            [L.created, k.created],
            [L.updated, k.updated]
        ]);

        const keyField = detailKeyField(button.dataset.id);

        if (keyField) {
            const dt = document.createElement('dt');
            dt.textContent = L.key_code;
            const dd = document.createElement('dd');
            dd.append(keyField);
            details.prepend(dt, dd);
        }

        body.append(withBoxArt(details, k.images));

        section(body, L.games);
        body.append(definitionList([
            [L.publisher, k.publisher],
            [L.developer, k.developer],
            [L.release, k.release],
            [L.embargo, data.embargo
                ? data.embargo.lifts + ' (' + data.embargo.kind + ')'
                : null],
            [L.store_url, k.store_url, 'link']
        ]));

        if (data.negotiation) {
            section(body, L.negotiation);
            body.append(definitionList([
                [L.title, data.negotiation.subject],
                [L.status, data.negotiation.status]
            ]));
        }

        if (data.used_in.length) {
            section(body, L.used_in);
            body.append(definitionList(data.used_in.map(function (c) {
                return [c.title, c.status + (c.scheduled ? ' · ' + c.scheduled : '')];
            })));
        }

        if (data.chain) {
            section(body, data.chain.title);
            const chain = document.createElement('div');
            chain.className = 'key-chain';
            [[data.chain.holders_label, data.chain.holders], [data.chain.seen_label, data.chain.seen]].forEach(function (part) {
                const head = document.createElement('p');
                head.className = 'muted small';
                head.textContent = part[0];
                const list = document.createElement('ol');
                part[1].forEach(function (line) {
                    const li = document.createElement('li');
                    li.textContent = line;
                    list.append(li);
                });
                chain.append(head, list);
            });
            body.append(chain);
        }

        if (data.prize) {
            section(body, L.giveaway);
            body.append(definitionList([
                [L.title, data.prize.giveaway],
                [L.winner, data.prize.winner],
                [L.won_at, data.prize.won],
                [L.delivered, data.prize.delivered]
            ]));
        }
    });

    let topbarTicking = false;

    function syncTopbar() {
        const topbar = document.querySelector('.topbar');
        if (topbar) topbar.classList.toggle('scrolled', window.scrollY > 4);
        topbarTicking = false;
    }

    window.addEventListener('scroll', function () {
        if (topbarTicking) return;
        topbarTicking = true;
        window.requestAnimationFrame(syncTopbar);
    }, { passive: true });

    onPage(syncTopbar);

    onPage(function () {
        const twitchSearch = document.getElementById('twitch-search');

        if (twitchSearch) {
            const box = document.getElementById('twitch-results');
            let timer = null, sequence = 0;

            twitchSearch.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(async function () {
                    const term = twitchSearch.value.trim();
                    if (term.length < 2) { box.innerHTML = ''; return; }

                    const mine = ++sequence;
                    box.innerHTML = skeletonRows(3);

                    const res = await fetch(url('/streamers/search') + '?q=' + encodeURIComponent(term),
                                            { headers: { 'Accept': 'application/json' } });
                    const data = await res.json().catch(function () { return { ok: false }; });
                    if (mine !== sequence) return;

                    if (!data.ok) {
                        box.innerHTML = '';
                        const empty = document.createElement('p');
                        empty.className = 'empty';
                        empty.textContent = data.error || 'Error';
                        box.append(empty);
                        return;
                    }
                    if (!data.results.length) { box.innerHTML = '<p class="empty">—</p>'; return; }

                    box.innerHTML = '';

                    data.results.forEach(function (item) {
                        const row = document.createElement('div');
                        row.className = 'result';

                        const img = document.createElement('img');
                        img.alt = ''; img.loading = 'lazy';
                        img.className = 'avatar-lg';
                        if (item.avatar) img.src = item.avatar;

                        const title = document.createElement('span');
                        title.className = 'title';
                        title.textContent = item.name;

                        const handle = document.createElement('span');
                        handle.className = 'year';
                        handle.textContent = '@' + item.login + (item.live ? ' · live' : '');
                        if (item.on_streamorg) {
                            const badge = document.createElement('span');
                            badge.className = 'badge on-streamorg';
                            badge.textContent = (window.STREAMORG_L || {}).on_streamorg || 'StreamOrg';
                            badge.title = (window.STREAMORG_L || {}).on_streamorg_hint || '';
                            title.append(' ', badge);
                        }

                        const add = document.createElement('button');
                        add.type = 'button';
                        add.className = 'btn small';
                        add.textContent = '+';
                        add.addEventListener('click', async function () {
                            add.disabled = true; add.textContent = '…';
                            const result = await postJson('/streamers/import', { ref: item.ref });

                            if (!result.ok) {
                                add.disabled = false; add.textContent = '✗';
                                alert(result.error || 'Error');
                                return;
                            }

                            add.textContent = '✔';
                            row.classList.add('done');
                            title.textContent = item.name + ' — ' + result.message;
                            setTimeout(function () { window.location.reload(); }, 600);
                        });

                        row.append(img, title, handle, add);
                        box.append(row);
                    });
                }, 320);
            });
        }
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.streamer-refresh');
        if (!button) return;

        setBusy(button, true);
        const result = await postJson('/streamers/import', { ref: button.dataset.ref });
        setBusy(button, false);

        if (!result.ok) { alert(result.error || 'Error'); return; }
        window.location.reload();
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.row-delete');
        if (!button) return;

        const L = window.STREAMORG_L || {};
        const label = button.dataset.label || '';
        const message = label
            ? (L.confirm_delete_named || '%s').replace('%s', label)
            : (L.confirm_delete || '');

        if (!await confirmModal(L.confirm_delete_title || '', message)) return;

        const payload = { id: button.dataset.id };

        if (button.dataset.kind) {
            payload.kind = button.dataset.kind;
        }

        button.disabled = true;
        const result = await postJson(button.dataset.endpoint, payload);
        button.disabled = false;

        if (!result.ok) {
            const body = openModal(L.confirm_delete_title || '');

            if (body) {
                const box = document.createElement('div');
                box.className = 'detail-problems';
                const p = document.createElement('p');
                p.textContent = result.error || 'Error';
                box.append(p);
                body.append(box);
            } else {
                alert(result.error || 'Error');
            }

            return;
        }

        window.location.reload();
    });

    document.addEventListener('click', async function (event) {
        const button = event.target.closest('.collab-plan');
        if (!button) return;

        const target = url('/content') + '?collab=' + encodeURIComponent(button.dataset.id);

        if (window.Turbo) {
            window.Turbo.visit(target);
        } else {
            window.location.href = target;
        }
    });

    const CONFUSABLES = {
        'А':'A','В':'B','С':'C','Е':'E','Н':'H','К':'K','М':'M','О':'O','Р':'P','Т':'T','Х':'X',
        'а':'a','е':'e','о':'o','р':'p','с':'c','у':'y','х':'x',
        'Α':'A','Β':'B','Ε':'E','Η':'H','Ι':'I','Κ':'K','Μ':'M','Ν':'N','Ο':'O','Ρ':'P','Τ':'T','Υ':'Y','Χ':'X',
    };

    /** "Super Rare Originals" -> "#SuperRareOriginals" */
    function camelTag(name) {
        const words = String(name || '')
            .replace(/[^\x00-\x7F]/g, function (ch) { return CONFUSABLES[ch] || ch; })
            .normalize('NFD').replace(/[̀-ͯ]/g, '')
            .replace(/[^A-Za-z0-9 ]+/g, ' ')
            .trim().split(/\s+/).filter(Boolean);

        if (!words.length) return '';

        return '#' + words.map(function (w) {
            return /^[A-Z0-9]+$/.test(w) ? w : w.charAt(0).toUpperCase() + w.slice(1);
        }).join('');
    }

    /** "ft. @A, @B", with the user's own word for "ft.". */
    function featureText(names) {
        if (!names.length) return '';

        const word = typeof window.STREAMORG_COLLAB_PREFIX === 'string' ? window.STREAMORG_COLLAB_PREFIX : 'ft.';

        return (word ? word + ' ' : '') + names.map(function (n) {
            return '@' + String(n).replace(/\s+/g, '');
        }).join(', ');
    }

    function sponsorOf(code) {
        return (window.STREAMORG_SPONSORS || []).find(function (s) { return s.code === code; }) || null;
    }

    /**
     * A content form's title helper: choosing a game adds its
     * developer/publisher tags (and its own hashtag when the sponsor asks
     * for one), choosing a sponsor adds its tag and choosing a collab its
     * credit, each where the title order puts it. Changing a choice swaps
     * what the old one added. Works in the new form and in edit forms,
     * whose title already carries its tags.
     */
    function titleComposer(form) {
        const wrap = form.querySelector('[data-title-editor]');
        if (!wrap || !wrap._titleCtx) return;

        const input = wrap.querySelector('[data-title-input]');
        const ctx = wrap._titleCtx;
        const gameSelect = form.querySelector('[data-content-game]');
        const sponsorSelect = form.querySelector('[data-content-sponsor]');
        const collabSelect = form.querySelector('[data-content-collab]');
        const applied = { devpub: [], game: [], sponsor: [], collab: [] };
        let lastGame = gameSelect ? gameSelect.value : '';

        const has = function (text, piece) {
            return new RegExp('(^|\\s)' + escapeRegExp(piece) + '(\\s|$)', 'i').test(text);
        };
        const game = function (id) { return id ? (window.STREAMORG_GAMES || {})[id] || null : null; };
        const studioTags = function (g) {
            return g ? [camelTag(g.developer), camelTag(g.publisher)].filter(function (t, i, all) { return t && all.indexOf(t) === i; }) : [];
        };
        const sponsor = function () { return sponsorSelect && sponsorSelect.value ? sponsorOf(sponsorSelect.value) : null; };

        function set(part, pieces) {
            pieces = pieces.filter(Boolean);
            let text = removeFromTitle(input.value, applied[part].filter(function (p) { return pieces.indexOf(p) === -1; }));

            pieces.forEach(function (piece) {
                if (!has(text, piece)) text = placeInTitle(text, part, piece, ctx);
            });

            input.value = text;
            applied[part] = pieces;
            if (wrap._titleUpdate) wrap._titleUpdate();
        }

        /** In an edit form, what the saved game put in the title is only known once its details arrive. */
        function adopt(id) {
            const g = game(id);
            if (!g) return;
            if (!applied.devpub.length) applied.devpub = studioTags(g).filter(function (t) { return has(input.value, t); });
            if (!applied.game.length && g.hashtag && has(input.value, g.hashtag)) applied.game = [g.hashtag];
        }

        function applyGameTag() {
            const g = game(gameSelect && gameSelect.value);
            const s = sponsor();
            ctx.gameTags = g && g.hashtag ? [g.hashtag] : [];
            set('game', g && s && s.game_tag && g.hashtag ? [g.hashtag] : []);
        }

        function applyGame() {
            adopt(lastGame);
            lastGame = gameSelect.value;
            set('devpub', studioTags(game(gameSelect.value)));
            applyGameTag();
        }

        function applySponsor() {
            const s = sponsor();
            set('sponsor', s ? [camelTag(s.label)] : []);
            applyGameTag();
        }

        if (sponsorSelect && !sponsorSelect.value) {
            const found = (window.STREAMORG_SPONSORS || []).find(function (s) { return has(input.value, camelTag(s.label)); });
            if (found) sponsorSelect.value = found.code;
        }

        if (sponsor()) applied.sponsor = [camelTag(sponsor().label)].filter(function (t) { return has(input.value, t); });

        if (gameSelect) {
            gameSelect.addEventListener('change', applyGame);
            gameSelect.addEventListener('game-details', function () {
                adopt(gameSelect.value);
                const g = game(gameSelect.value);
                ctx.gameTags = g && g.hashtag ? [g.hashtag] : [];
                if (wrap._titleUpdate) wrap._titleUpdate();
            });
        }

        if (sponsorSelect) sponsorSelect.addEventListener('change', applySponsor);

        if (collabSelect) {
            const applyCollab = function () {
                const c = (window.STREAMORG_COLLABS || {})[collabSelect.value];

                if (!c) {
                    set('collab', []);
                    return;
                }

                if (!input.value.trim() && c.title) input.value = c.title;
                set('collab', [featureText(c.cast || [])]);

                const when = form.querySelector('input[name="scheduled_start"]');
                if (when && !when.value && c.at) {
                    when.value = c.at;
                    when.dispatchEvent(new Event('change', { bubbles: true }));
                }

                const plat = form.querySelector('select[name="platform"]');
                if (plat && c.platform) plat.value = c.platform;
            };

            collabSelect.addEventListener('change', applyCollab);

            const pre = window.STREAMORG_PRESELECT_COLLAB;

            if (pre && form.id === 'add-content') {
                collabSelect.value = String(pre);
                applyCollab();

                const opener = document.querySelector('[data-modal-form="#add-content"]');
                if (opener) opener.click();
            }
        }
    }

    onPage(function () {
        document.querySelectorAll('form').forEach(function (form) {
            if (form.querySelector('[data-title-editor] [data-title-input]') && form.querySelector('[data-content-game]')) titleComposer(form);
        });
    });

    function navToggleEl() {
        return document.getElementById('nav-toggle');
    }

    function setNavOpen(open) {
        const navToggle = navToggleEl();
        const backdrop = document.getElementById('nav-backdrop');

        document.body.classList.toggle('nav-open', open);
        if (navToggle) navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (backdrop) backdrop.hidden = !open;
    }

    /** The bell: its panel is fetched each time it opens, so it is never stale. */
    async function notifyMenu(open) {
        const button = document.getElementById('notify-button');
        const panel = document.getElementById('notify-panel');
        if (!button || !panel) return;

        const show = open === undefined ? panel.hidden : open;
        panel.hidden = !show;
        button.setAttribute('aria-expanded', show ? 'true' : 'false');

        if (!show) return;

        panel.innerHTML = '<div class="notify-loading"><span class="spinner"></span></div>';
        const response = await fetch(button.dataset.panel, { headers: { 'Accept': 'text/html' } }).catch(function () { return null; });
        if (response && response.ok && !panel.hidden) panel.innerHTML = await response.text();
    }

    function setNotifyCount(count) {
        const badge = document.getElementById('notify-count');
        if (!badge) return;

        badge.hidden = count <= 0;
        badge.textContent = count > 99 ? '99+' : String(count);
    }

    document.addEventListener('click', async function (event) {
        if (event.target.closest('#notify-button')) {
            userMenu(false);
            notifyMenu();
            return;
        }

        const reader = event.target.closest('[data-note-read]');

        if (reader && !event.ctrlKey && !event.metaKey && !event.shiftKey && event.button === 0) {
            event.preventDefault();
            notifyMenu(false);
            const body = openModal('', true);
            if (!body) return;

            body.innerHTML = '<div class="notify-loading"><span class="spinner"></span></div>';
            const response = await fetch(url('/notifications/read?id=' + encodeURIComponent(reader.dataset.noteRead)), { headers: { 'Accept': 'application/json' } }).catch(function () { return null; });
            const result = response ? await response.json().catch(function () { return { ok: false }; }) : { ok: false };

            if (!result.ok) {
                window.location.href = reader.href;
                return;
            }

            modal.querySelector('#modal-title').textContent = result.title;
            body.innerHTML = result.html;
            setNotifyCount(result.unread);
            return;
        }

        const readAll = event.target.closest('[data-notify-read-all]');

        if (readAll) {
            readAll.disabled = true;
            const result = await postJson('/notifications/read-all', {});

            if (result.ok) {
                setNotifyCount(0);
                document.querySelectorAll('#notify-panel .note.unread').forEach(function (n) { n.classList.remove('unread'); });
                document.querySelectorAll('#notify-panel .note-dot').forEach(function (d) { d.remove(); });
                readAll.remove();
            }
            return;
        }

        if (!event.target.closest('#notify-panel')) notifyMenu(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') notifyMenu(false);
    });

    /**
     * Login fields that suggest as they are typed ([data-lookup] = viewer,
     * account or channel): a list under the field, filled from the server
     * a moment after the typing stops.
     */
    onPage(function () {
        document.querySelectorAll('input[data-lookup]').forEach(function (input, n) {
            const list = document.createElement('datalist');
            list.id = 'lookup-' + n + '-' + input.dataset.lookup;
            input.after(list);
            input.setAttribute('list', list.id);
            let timer = null;
            let asked = '';

            input.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(async function () {
                    const q = input.value.trim().replace(/^@/, '');
                    if (q === '' || q === asked) return;
                    asked = q;

                    const response = await fetch(url('/admin/cosmetics/lookup?type=' + encodeURIComponent(input.dataset.lookup) + '&q=' + encodeURIComponent(q)), { headers: { 'Accept': 'application/json' } }).catch(function () { return null; });
                    const result = response ? await response.json().catch(function () { return null; }) : null;
                    if (!result || !result.ok || asked !== q) return;

                    list.replaceChildren.apply(list, result.items.map(function (item) {
                        const option = document.createElement('option');
                        option.value = item.value;
                        if (item.label) option.label = item.label;
                        return option;
                    }));
                }, 200);
            });
        });
    });

    /**
     * Giving looks to everybody who fits: the channel field only with the
     * subscribers criterion, and "check how many", whose count also goes
     * into the confirmation of "give now".
     */
    onPage(function () {
        const form = document.querySelector('[data-audience-form]');
        if (!form) return;

        const channel = form.querySelector('[data-audience-channel]');
        const sub = form.querySelector('[data-audience-sub]');
        const result = form.querySelector('[data-audience-result]');
        const give = form.querySelector('[data-audience-give]');
        const plain = give.dataset.confirm;

        const reset = function () {
            channel.hidden = !sub.checked;
            result.hidden = true;
            give.dataset.confirm = plain;
        };

        form.addEventListener('change', function (event) {
            if (event.target.name === 'criteria[]' || event.target.name === 'match' || event.target.name === 'channel') reset();
        });

        form.querySelector('[data-audience-check]').addEventListener('click', async function (event) {
            const button = event.currentTarget;
            button.disabled = true;
            const answer = await postJson('/admin/cosmetics/audience', new URLSearchParams(new FormData(form)));
            button.disabled = false;

            result.hidden = false;
            result.classList.toggle('error', !answer.ok);
            result.textContent = answer.ok ? answer.text : (answer.error || '');
            give.dataset.confirm = answer.ok ? give.dataset.confirmTemplate.replace('%d', answer.count) : plain;
        });
    });

    /** Admin composer: one tab per language (ticked once written) and the choice of recipients. */
    onPage(function () {
        const form = document.querySelector('[data-notify-compose]');
        if (!form) return;

        const tabs = form.querySelectorAll('[data-lang-tab]');

        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                tabs.forEach(function (t) {
                    const on = t === tab;
                    t.classList.toggle('active', on);
                    t.setAttribute('aria-selected', on ? 'true' : 'false');
                    form.querySelector('[data-lang-panel="' + t.dataset.langTab + '"]').hidden = !on;
                });
            });
        });

        form.addEventListener('input', function (event) {
            const panel = event.target.closest('[data-lang-panel]');
            if (!panel) return;

            const filled = panel.querySelector('input').value.trim() !== '';
            form.querySelector('[data-lang-tab="' + panel.dataset.langPanel + '"] .lang-filled').hidden = !filled;
        });

        const users = form.querySelector('[data-audience-users]');

        form.querySelectorAll('[data-audience]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                users.hidden = radio.value !== 'users' || !radio.checked;
                if (!users.hidden) users.querySelectorAll('select[data-picker]').forEach(initPicker);
            });
        });
    });

    /**
     * The notification text editor: toolbar buttons (and Ctrl+B / Ctrl+I /
     * Ctrl+K) that put NoteFormat's marks around the selection or at the
     * start of the selected lines, and a preview drawn by the server.
     */
    function richReplace(area, start, end, text, selectFrom, selectTo) {
        area.focus();
        area.setSelectionRange(start, end);
        if (!document.execCommand || !document.execCommand('insertText', false, text)) {
            area.setRangeText(text, start, end, 'end');
            area.dispatchEvent(new Event('input', { bubbles: true }));
        }
        area.setSelectionRange(start + selectFrom, start + selectTo);
    }

    function richWrap(area, mark, placeholder) {
        const start = area.selectionStart;
        const end = area.selectionEnd;
        const chosen = area.value.slice(start, end);
        const before = area.value.slice(Math.max(0, start - mark.length), start);
        const after = area.value.slice(end, end + mark.length);

        if (chosen && before === mark && after === mark) {
            richReplace(area, start - mark.length, end + mark.length, chosen, 0, chosen.length);
            return;
        }

        const inner = chosen || placeholder;
        richReplace(area, start, end, mark + inner + mark, mark.length, mark.length + inner.length);
    }

    function richLines(area, kind) {
        const value = area.value;
        const start = value.lastIndexOf('\n', area.selectionStart - 1) + 1;
        let end = value.indexOf('\n', area.selectionEnd);
        if (end === -1 || (area.selectionEnd > area.selectionStart && value[area.selectionEnd - 1] === '\n')) {
            end = end === -1 ? value.length : area.selectionEnd - 1;
        }

        const patterns = { heading: /^##\s+/, list: /^[-*•]\s+/, numbers: /^\d+[.)]\s+/, quote: /^>\s?/ };
        const lines = value.slice(start, end).split('\n');
        const all = lines.every(function (line) { return patterns[kind].test(line); });
        const result = lines.map(function (line, i) {
            const bare = line.replace(/^(##\s+|[-*•]\s+|\d+[.)]\s+|>\s?)/, '');
            if (all) return bare;
            const mark = kind === 'heading' ? '## ' : kind === 'list' ? '- ' : kind === 'numbers' ? (i + 1) + '. ' : '> ';
            return mark + bare;
        }).join('\n');

        richReplace(area, start, end, result, result.length, result.length);
    }

    function richLink(area) {
        const start = area.selectionStart;
        const end = area.selectionEnd;
        const chosen = area.value.slice(start, end);

        if (/^(https?:\/\/|\/)\S*$/.test(chosen)) {
            const words = area.dataset.linkWords || 'link';
            richReplace(area, start, end, '[' + words + '](' + chosen + ')', 1, 1 + words.length);
            return;
        }

        const words = chosen || area.dataset.linkWords || 'link';
        const text = '[' + words + '](https://)';
        richReplace(area, start, end, text, words.length + 3, text.length - 1);
    }

    /** Uploads a picture and puts it in the text on a line of its own. */
    function richImage(area) {
        const picker = document.createElement('input');
        picker.type = 'file';
        picker.accept = 'image/png,image/jpeg,image/webp,image/gif';

        picker.addEventListener('change', async function () {
            const file = picker.files[0];
            const error = area.closest('[data-rich-editor]').querySelector('[data-rich-error]');
            if (!file) return;

            error.hidden = true;
            area.classList.add('uploading');
            const body = new FormData();
            body.append('image', file);
            body.append('_token', csrf());

            let result;
            try {
                const response = await fetch(url('/admin/notifications/image'), { method: 'POST', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' }, body: body });
                result = await response.json();
            } catch (e) {
                result = { ok: false, error: e.message };
            }
            area.classList.remove('uploading');

            if (!result.ok) {
                error.textContent = result.error || '';
                error.hidden = false;
                return;
            }

            const start = area.selectionStart;
            const before = start > 0 && area.value[start - 1] !== '\n' ? '\n\n' : '';
            const text = before + '![](' + result.url + ')\n';
            richReplace(area, start, area.selectionEnd, text, text.length, text.length);
        });

        picker.click();
    }

    function richFormat(area, tool) {
        if (tool === 'image') richImage(area);
        else if (tool === 'bold') richWrap(area, '**', area.dataset.boldWords || 'bold');
        else if (tool === 'italic') richWrap(area, '*', area.dataset.italicWords || 'italic');
        else if (tool === 'strike') richWrap(area, '~~', area.dataset.strikeWords || 'text');
        else if (tool === 'code') richWrap(area, '`', 'code');
        else if (tool === 'link') richLink(area);
        else richLines(area, tool);
    }

    onPage(function () {
        document.querySelectorAll('[data-rich-editor]').forEach(function (editor) {
            const area = editor.querySelector('textarea');
            const preview = editor.querySelector('[data-rich-preview]');
            const tools = editor.querySelectorAll('[data-format]');

            tools.forEach(function (button) {
                button.addEventListener('mousedown', function (event) { event.preventDefault(); });
                button.addEventListener('click', function () { richFormat(area, button.dataset.format); });
            });

            area.addEventListener('keydown', function (event) {
                if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
                const tool = { b: 'bold', i: 'italic', k: 'link' }[event.key.toLowerCase()];
                if (!tool) return;
                event.preventDefault();
                richFormat(area, tool);
            });

            editor.querySelectorAll('[data-rich-mode]').forEach(function (tab) {
                tab.addEventListener('click', async function () {
                    const showing = tab.dataset.richMode === 'preview';
                    editor.querySelectorAll('[data-rich-mode]').forEach(function (t) { t.classList.toggle('active', t === tab); });
                    tools.forEach(function (b) { b.disabled = showing; });
                    area.hidden = showing;
                    preview.hidden = !showing;
                    if (!showing) {
                        area.focus();
                        return;
                    }

                    preview.innerHTML = '<span class="spinner"></span>';
                    const result = await postJson('/admin/notifications/preview', { text: area.value });
                    preview.innerHTML = result.ok ? result.html : '';
                    if (!result.ok) preview.textContent = result.error || '';
                });
            });
        });
    });

    /**
     * Screenshots for bug reports and replies ([data-shot-uploader]): chosen,
     * dropped or pasted (Ctrl+V anywhere on the page), shrunk in the browser
     * to at most 2560 pixels, uploaded right away and kept in the form as
     * images[]; a click on one opens it large to drop numbered pins on the
     * problem, each with a note (image_pins[<id>]).
     */
    function shotShrink(file) {
        return new Promise(function (resolve) {
            if (!/^image\/(png|jpeg|webp)$/.test(file.type) || !window.createImageBitmap) {
                resolve(file);
                return;
            }

            createImageBitmap(file).then(function (bitmap) {
                const scale = Math.min(1, 2560 / Math.max(bitmap.width, bitmap.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(function (blob) {
                    resolve(blob && blob.size < file.size ? blob : file);
                }, 'image/webp', 0.88);
            }, function () { resolve(file); });
        });
    }

    function shotUploader(box) {
        const form = box.closest('form');
        const input = box.querySelector('[data-shot-file]');
        const thumbs = box.querySelector('[data-shot-thumbs]');
        const board = box.querySelector('[data-shot-board]');
        const stage = box.querySelector('[data-shot-stage]');
        const pinList = box.querySelector('[data-shot-pins]');
        const error = box.querySelector('[data-shot-error]');
        const max = parseInt(box.dataset.max, 10) || 6;
        let open = null;

        const fail = function (message) {
            error.textContent = message || '';
            error.hidden = !message;
        };

        const count = function () { return thumbs.querySelectorAll('.shot-thumb').length; };

        const pinsOf = function (thumb) {
            try { return JSON.parse(thumb.querySelector('.shot-pins-input').value || '[]'); } catch (e) { return []; }
        };

        const savePins = function (thumb, pins) {
            thumb.querySelector('.shot-pins-input').value = JSON.stringify(pins);
            const badge = thumb.querySelector('.shot-thumb-pins');
            badge.textContent = pins.length ? String(pins.length) : '';
            badge.hidden = !pins.length;
        };

        const drawBoard = function () {
            if (!open) return;
            const pins = pinsOf(open);
            stage.innerHTML = '';
            pinList.innerHTML = '';

            const img = document.createElement('img');
            img.src = open.querySelector('img').src;
            img.alt = '';
            stage.append(img);

            pins.forEach(function (pin, i) {
                const dot = document.createElement('span');
                dot.className = 'shot-pin';
                dot.style.left = (pin.x * 100) + '%';
                dot.style.top = (pin.y * 100) + '%';
                dot.textContent = String(i + 1);
                stage.append(dot);

                const li = document.createElement('li');
                const note = document.createElement('input');
                note.type = 'text';
                note.maxLength = 200;
                note.placeholder = box.dataset.pinNote || '';
                note.value = pin.note || '';
                note.addEventListener('input', function () {
                    const current = pinsOf(open);
                    current[i].note = note.value;
                    savePins(open, current);
                });
                const drop = document.createElement('button');
                drop.type = 'button';
                drop.className = 'shot-pin-remove';
                drop.textContent = '×';
                drop.setAttribute('aria-label', box.dataset.remove || 'Remove');
                drop.addEventListener('click', function () {
                    const current = pinsOf(open);
                    current.splice(i, 1);
                    savePins(open, current);
                    drawBoard();
                });
                li.append(note, drop);
                pinList.append(li);
            });
        };

        stage.addEventListener('click', function (event) {
            if (!open || event.target.closest('.shot-pin')) return;
            const img = stage.querySelector('img');
            const rect = img.getBoundingClientRect();
            const pins = pinsOf(open);
            if (pins.length >= 12) return;
            pins.push({ x: Math.round((event.clientX - rect.left) / rect.width * 10000) / 10000, y: Math.round((event.clientY - rect.top) / rect.height * 10000) / 10000, note: '' });
            savePins(open, pins);
            drawBoard();
            const notes = pinList.querySelectorAll('input');
            if (notes.length) notes[notes.length - 1].focus();
        });

        const openBoard = function (thumb) {
            thumbs.querySelectorAll('.shot-thumb').forEach(function (t) { t.classList.toggle('open', t === thumb); });
            open = thumb;
            board.hidden = false;
            drawBoard();
        };

        const closeBoard = function () {
            open = null;
            board.hidden = true;
            thumbs.querySelectorAll('.shot-thumb').forEach(function (t) { t.classList.remove('open'); });
        };

        box.querySelector('[data-shot-close]').addEventListener('click', closeBoard);

        const add = async function (file) {
            if (!file || !/^image\//.test(file.type)) return;
            if (count() >= max) {
                fail(box.dataset.tooMany);
                return;
            }
            fail('');

            const thumb = document.createElement('div');
            thumb.className = 'shot-thumb uploading';
            thumb.title = box.dataset.uploading || '';
            const img = document.createElement('img');
            img.alt = '';
            const reader = new FileReader();
            reader.onload = function () { if (!thumb.dataset.id) img.src = reader.result; };
            reader.readAsDataURL(file);
            const pinsBadge = document.createElement('span');
            pinsBadge.className = 'shot-thumb-pins';
            pinsBadge.hidden = true;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'shot-thumb-remove';
            remove.textContent = '×';
            remove.setAttribute('aria-label', box.dataset.remove || 'Remove');
            const point = document.createElement('button');
            point.type = 'button';
            point.className = 'shot-thumb-point';
            point.textContent = box.dataset.point || '';
            thumb.append(img, pinsBadge, point, remove);
            thumbs.append(thumb);

            remove.addEventListener('click', function () {
                if (open === thumb) closeBoard();
                thumb.remove();
            });
            point.addEventListener('click', function () { openBoard(thumb); });
            img.addEventListener('click', function () { if (!thumb.classList.contains('uploading')) openBoard(thumb); });

            const blob = await shotShrink(file);
            const body = new FormData();
            body.append('image', blob, (file.name || 'screenshot').replace(/\.[a-z0-9]+$/i, '') + (blob.type === 'image/webp' ? '.webp' : ''));
            body.append('_token', csrf());

            let result;
            try {
                const response = await fetch(url('/support/images'), { method: 'POST', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' }, body: body });
                result = await response.json();
            } catch (e) {
                result = { ok: false, error: e.message };
            }

            if (!result.ok) {
                thumb.remove();
                fail(result.error);
                return;
            }

            thumb.classList.remove('uploading');
            thumb.title = '';
            thumb.dataset.id = result.id;
            img.src = result.url;
            const idField = document.createElement('input');
            idField.type = 'hidden';
            idField.name = 'images[]';
            idField.value = result.id;
            const pinField = document.createElement('input');
            pinField.type = 'hidden';
            pinField.name = 'image_pins[' + result.id + ']';
            pinField.className = 'shot-pins-input';
            pinField.value = '[]';
            thumb.append(idField, pinField);
        };

        box.querySelector('[data-shot-drop]').addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () {
            Array.prototype.forEach.call(input.files, add);
            input.value = '';
        });

        ['dragenter', 'dragover'].forEach(function (type) {
            box.addEventListener(type, function (event) {
                if (!event.dataTransfer || Array.prototype.indexOf.call(event.dataTransfer.types, 'Files') === -1) return;
                event.preventDefault();
                box.classList.add('dragging');
            });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            box.addEventListener(type, function () { box.classList.remove('dragging'); });
        });
        box.addEventListener('drop', function (event) {
            if (!event.dataTransfer || !event.dataTransfer.files.length) return;
            event.preventDefault();
            Array.prototype.forEach.call(event.dataTransfer.files, add);
        });

        box.shotAdd = add;

        if (form) {
            form.addEventListener('submit', function (event) {
                if (thumbs.querySelector('.uploading')) {
                    event.preventDefault();
                    fail(box.dataset.uploading);
                }
            });
        }
    }

    onPage(function () {
        document.querySelectorAll('[data-shot-uploader]').forEach(function (box) {
            if (box.dataset.ready) return;
            box.dataset.ready = '1';
            shotUploader(box);
        });
    });

    /** Pasting a picture anywhere on a page with a screenshot box adds it there (the one in focus, or the first). */
    document.addEventListener('paste', function (event) {
        const boxes = document.querySelectorAll('[data-shot-uploader]');
        if (!boxes.length || !event.clipboardData) return;

        const files = Array.prototype.filter.call(event.clipboardData.files || [], function (f) { return /^image\//.test(f.type); });
        if (!files.length) return;

        const active = document.activeElement && document.activeElement.closest('form');
        const box = (active && active.querySelector('[data-shot-uploader]')) || boxes[0];
        if (!box.shotAdd) return;

        event.preventDefault();
        files.forEach(box.shotAdd);
    });

    /**
     * The bug report form: steps added one per line (Enter adds the next),
     * and what the browser says about itself in the hidden fields.
     */
    onPage(function () {
        const form = document.querySelector('[data-bug-form]');
        if (!form || form.dataset.ready) return;
        form.dataset.ready = '1';

        const list = form.querySelector('[data-bug-steps]');

        const addStep = function (after) {
            const li = document.createElement('li');
            const field = document.createElement('input');
            field.type = 'text';
            field.name = 'steps[]';
            field.maxLength = 500;
            field.placeholder = list.dataset.placeholder || '';
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'bug-step-remove';
            remove.setAttribute('data-step-remove', '');
            remove.setAttribute('aria-label', list.dataset.remove || 'Remove');
            remove.textContent = '×';
            li.append(field, remove);
            if (after && after.nextSibling) list.insertBefore(li, after.nextSibling);
            else list.append(li);
            field.focus();
        };

        form.addEventListener('click', function (event) {
            if (event.target.closest('[data-step-add]')) addStep(null);
            const remove = event.target.closest('[data-step-remove]');
            if (remove) {
                const li = remove.closest('li');
                if (list.children.length > 1) li.remove();
                else li.querySelector('input').value = '';
            }
        });

        list.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || !event.target.matches('input')) return;
            event.preventDefault();
            const li = event.target.closest('li');
            const next = li.nextElementSibling;
            if (next && !next.querySelector('input').value) next.querySelector('input').focus();
            else addStep(li);
        });

        const root = document.documentElement;
        const env = {
            screen: window.screen ? window.screen.width + '×' + window.screen.height + ' @' + (window.devicePixelRatio || 1) + 'x' : '',
            viewport: window.innerWidth + '×' + window.innerHeight,
            language: navigator.language || '',
            timezone: (Intl.DateTimeFormat().resolvedOptions() || {}).timeZone || '',
            theme: [root.dataset.themeLight, root.dataset.themeDark, root.dataset.themeMode].filter(Boolean).join(' / '),
            platform: (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform || ''
        };

        form.querySelectorAll('[data-env]').forEach(function (field) { field.value = env[field.dataset.env] || ''; });
    });

    /** Answering a questionnaire: a bar and a count of the questions answered so far. */
    onPage(function () {
        const form = document.querySelector('[data-survey-form]');
        if (!form) return;

        const bar = form.querySelector('[data-survey-bar]');
        const label = form.querySelector('[data-survey-count]');
        const total = parseInt(form.dataset.total, 10) || 0;

        const update = function () {
            let done = 0;
            form.querySelectorAll('[data-question]').forEach(function (q) {
                const filled = Array.prototype.some.call(q.querySelectorAll('input, textarea, select'), function (field) {
                    if (field.type === 'radio' || field.type === 'checkbox') return field.checked;
                    return field.value.trim() !== '';
                });
                q.classList.toggle('is-answered', filled);
                if (filled) done++;
            });
            if (bar) bar.style.width = (total ? done * 100 / total : 0) + '%';
            if (label) label.textContent = (label.dataset.template || '%d/%d').replace('%d', done).replace('%d', total);
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        update();
    });

    /** Administration → a bug report: quick status buttons, the duplicate field, and the reply box's label (reply, note or fix message). */
    onPage(function () {
        const form = document.querySelector('[data-bug-manage]');
        if (!form) return;

        const status = form.querySelector('[data-bug-status]');
        const internal = form.querySelector('[data-bug-internal]');
        const label = form.querySelector('[data-body-label]');
        const body = form.querySelector('[data-bug-body]');
        const notice = form.querySelector('[data-bug-notice]');
        const duplicate = form.querySelector('[data-duplicate-field]');
        const original = status.value;

        const refresh = function () {
            const changed = status.value !== original;
            if (changed) internal.checked = false;
            internal.disabled = changed;
            label.textContent = status.value === 'fixed' && changed ? label.dataset.fixed : (internal.checked ? label.dataset.note : label.dataset.reply);
            notice.hidden = internal.checked && !changed;
            duplicate.hidden = status.value !== 'duplicate';
            form.classList.toggle('is-note', internal.checked && !changed);
        };

        form.addEventListener('click', function (event) {
            const quick = event.target.closest('[data-bug-quick]');
            if (!quick) return;
            status.value = quick.dataset.bugQuick;
            refresh();
            body.focus();
        });

        status.addEventListener('change', refresh);
        internal.addEventListener('change', refresh);
        refresh();
    });

    /**
     * The questionnaire builder: settings, and sections of questions drawn
     * from the page's JSON and edited in place — kind, question, hint,
     * required, choices or scale; add, move, copy, remove — then saved as
     * a whole (and opened for answers, if asked). Every text is kept per
     * language: the bar on top picks the language being written and counts
     * the texts still missing in each; an empty box shows the text of
     * another language as a hint.
     */
    onPage(function () {
        const root = document.querySelector('[data-survey-builder]');
        if (!root || root.dataset.ready) return;
        root.dataset.ready = '1';

        const state = JSON.parse(root.querySelector('[data-survey-data]').textContent);
        const S = JSON.parse(root.querySelector('[data-survey-strings]').textContent);
        const sections = root.querySelector('[data-survey-sections]');
        const langBar = root.querySelector('[data-survey-langs]');
        const stateLabel = root.querySelector('[data-survey-state]');
        const errorBox = root.querySelector('[data-survey-error]');
        const usersBox = root.querySelector('[data-survey-users]');
        const picker = root.querySelector('[data-survey-picker]');
        const CHOICE_TYPES = ['radio', 'checkbox', 'select'];
        const LOCALES = Object.keys(S.locales);
        let lang = LOCALES.indexOf(S.locale) !== -1 ? S.locale : LOCALES[0];
        let dirty = false;

        const asMap = function (value) {
            if (value && typeof value === 'object' && !Array.isArray(value)) return value;
            const map = {};
            if (typeof value === 'string' && value !== '') map[lang] = value;
            return map;
        };

        const normalize = function () {
            state.title = asMap(state.title);
            state.description = asMap(state.description);
            if (!state.groups || !state.groups.length) state.groups = [{ id: null, title: {}, description: {}, questions: [] }];
            state.groups.forEach(function (g) {
                g.title = asMap(g.title);
                g.description = asMap(g.description);
                g.questions.forEach(function (q) {
                    q.label = asMap(q.label);
                    q.help = asMap(q.help);
                    q.options = q.options && !Array.isArray(q.options) ? q.options : {};
                    if (Array.isArray(q.options.choices)) {
                        q.options.choices = q.options.choices.map(function (c) {
                            return c && typeof c === 'object' && !Array.isArray(c) ? { key: c.key || null, text: asMap(c.text) } : { key: null, text: asMap(c) };
                        });
                    }
                    if (q.type === 'scale') {
                        q.options.min_label = asMap(q.options.min_label);
                        q.options.max_label = asMap(q.options.max_label);
                    }
                });
            });
        };
        normalize();

        const filled = function (map) {
            return Object.keys(map).some(function (k) { return String(map[k] || '') !== ''; });
        };

        const missingCounts = function () {
            const counts = {};
            LOCALES.forEach(function (l) { counts[l] = 0; });
            const count = function (map) {
                if (!filled(map)) return;
                LOCALES.forEach(function (l) { if (!map[l]) counts[l]++; });
            };
            count(state.title);
            count(state.description);
            state.groups.forEach(function (g) {
                count(g.title);
                count(g.description);
                g.questions.forEach(function (q) {
                    count(q.label);
                    count(q.help);
                    (q.options.choices || []).forEach(function (c) { count(c.text); });
                    if (q.type === 'scale') { count(q.options.min_label); count(q.options.max_label); }
                });
            });
            return counts;
        };

        const drawLangBar = function () {
            const counts = missingCounts();
            langBar.innerHTML = '';
            LOCALES.forEach(function (l) {
                const button = document.createElement('button');
                button.type = 'button';
                button.setAttribute('role', 'tab');
                button.setAttribute('aria-selected', l === lang ? 'true' : 'false');
                button.className = l === lang ? 'active' : '';
                const name = document.createElement('span');
                name.textContent = S.locales[l];
                const badge = document.createElement('span');
                badge.className = 'lang-count' + (counts[l] ? ' missing' : '');
                badge.textContent = counts[l] ? String(counts[l]) : '✓';
                badge.title = counts[l] ? S.missing.replace('%d', counts[l]) : S.complete;
                button.append(name, badge);
                button.addEventListener('click', function () {
                    lang = l;
                    drawSettings();
                    draw();
                });
                langBar.append(button);
            });
        };

        const touch = function () {
            dirty = true;
            stateLabel.textContent = S.unsaved;
            drawLangBar();
        };

        const hintFor = function (map, base) {
            if (map[lang]) return base || '';
            const other = LOCALES.find(function (l) { return l !== lang && map[l]; });
            return other ? S.locales[other] + ': ' + map[other] : (base || '');
        };

        const bindText = function (field, map, base) {
            field.value = map[lang] || '';
            field.placeholder = hintFor(map, base);
            field.classList.toggle('untranslated', !map[lang] && filled(map));
            field.oninput = function () {
                if (field.value === '') delete map[lang];
                else map[lang] = field.value;
                field.placeholder = hintFor(map, base);
                field.classList.toggle('untranslated', !map[lang] && filled(map));
                touch();
            };
            return field;
        };

        const el = function (tag, attrs, children) {
            const node = document.createElement(tag);
            Object.keys(attrs || {}).forEach(function (key) {
                if (key === 'text') node.textContent = attrs[key];
                else if (key === 'className') node.className = attrs[key];
                else if (key.indexOf('on') === 0) node.addEventListener(key.slice(2), attrs[key]);
                else node.setAttribute(key, attrs[key]);
            });
            (children || []).forEach(function (child) { if (child) node.append(child); });
            return node;
        };

        const textBox = function (map, attrs, base) {
            return bindText(el(attrs.rows ? 'textarea' : 'input', attrs.rows ? attrs : Object.assign({ type: 'text' }, attrs)), map, base);
        };

        const iconButton = function (label, glyph, handler, extra) {
            return el('button', { type: 'button', className: 'builder-icon' + (extra ? ' ' + extra : ''), title: label, 'aria-label': label, text: glyph, onclick: handler });
        };

        const move = function (list, index, delta) {
            const target = index + delta;
            if (target < 0 || target >= list.length) return;
            const item = list.splice(index, 1)[0];
            list.splice(target, 0, item);
            touch();
            draw();
        };

        const freshQuestion = function () {
            return { id: null, type: 'radio', label: {}, help: {}, required: false, options: { choices: [{ key: null, text: {} }, { key: null, text: {} }] } };
        };

        const questionCard = function (group, q, qi) {
            const typeSelect = el('select', { 'aria-label': S.type, onchange: function () {
                q.type = typeSelect.value;
                if (CHOICE_TYPES.indexOf(q.type) !== -1 && !Array.isArray(q.options.choices)) q.options = { choices: [{ key: null, text: {} }, { key: null, text: {} }] };
                if (q.type === 'scale') q.options = { min: 1, max: 5, min_label: {}, max_label: {} };
                if (CHOICE_TYPES.indexOf(q.type) === -1 && q.type !== 'scale') q.options = {};
                touch();
                draw();
            } });
            Object.keys(S.types).forEach(function (type) {
                const option = el('option', { value: type, text: S.types[type] });
                if (type === q.type) option.selected = true;
                typeSelect.append(option);
            });

            const required = el('input', { type: 'checkbox', onchange: function () { q.required = required.checked; touch(); } });
            required.checked = !!q.required;

            let extra = null;

            if (CHOICE_TYPES.indexOf(q.type) !== -1) {
                const list = el('ol', { className: 'builder-choices' });
                q.options.choices.forEach(function (choice, ci) {
                    const field = textBox(choice.text, { maxlength: '200' }, S.choice + ' ' + (ci + 1));
                    field.addEventListener('keydown', function (event) {
                        if (event.key !== 'Enter') return;
                        event.preventDefault();
                        q.options.choices.splice(ci + 1, 0, { key: null, text: {} });
                        touch();
                        draw();
                        const fields = sections.querySelectorAll('[data-q="' + group.key + '-' + qi + '"] .builder-choices input');
                        if (fields[ci + 1]) fields[ci + 1].focus();
                    });
                    list.append(el('li', {}, [
                        el('span', { className: 'builder-choice-mark ' + q.type }),
                        field,
                        iconButton(S.remove, '×', function () { q.options.choices.splice(ci, 1); touch(); draw(); }, 'small'),
                    ]));
                });
                extra = el('div', { className: 'builder-options' }, [
                    el('span', { className: 'builder-sub', text: S.choices }),
                    list,
                    el('button', { type: 'button', className: 'btn small ghost', text: '+ ' + S.add_choice, onclick: function () { q.options.choices.push({ key: null, text: {} }); touch(); draw(); } }),
                ]);
            } else if (q.type === 'scale') {
                const from = el('select', { onchange: function () { q.options.min = parseInt(from.value, 10); touch(); } });
                [0, 1].forEach(function (n) { const o = el('option', { value: String(n), text: String(n) }); if (n === q.options.min) o.selected = true; from.append(o); });
                const to = el('select', { onchange: function () { q.options.max = parseInt(to.value, 10); touch(); } });
                [2, 3, 4, 5, 6, 7, 8, 9, 10].forEach(function (n) { const o = el('option', { value: String(n), text: String(n) }); if (n === q.options.max) o.selected = true; to.append(o); });
                extra = el('div', { className: 'builder-options builder-scale' }, [
                    el('label', {}, [el('span', { text: S.scale_from }), from]),
                    el('label', {}, [el('span', { text: S.scale_to }), to]),
                    el('label', { className: 'grow' }, [el('span', { text: S.scale_min_label }), textBox(q.options.min_label, { maxlength: '60' }, S.scale_min_label)]),
                    el('label', { className: 'grow' }, [el('span', { text: S.scale_max_label }), textBox(q.options.max_label, { maxlength: '60' }, S.scale_max_label)]),
                ]);
            }

            return el('article', { className: 'builder-question', 'data-q': group.key + '-' + qi }, [
                el('div', { className: 'builder-question-head' }, [
                    el('span', { className: 'builder-num', text: String(qi + 1) }),
                    typeSelect,
                    el('span', { className: 'builder-tools' }, [
                        iconButton(S.move_up, '↑', function () { move(group.questions, qi, -1); }),
                        iconButton(S.move_down, '↓', function () { move(group.questions, qi, 1); }),
                        iconButton(S.duplicate, '⧉', function () {
                            const copy = JSON.parse(JSON.stringify(q));
                            copy.id = null;
                            group.questions.splice(qi + 1, 0, copy);
                            touch();
                            draw();
                        }),
                        iconButton(S.remove, '🗑', function () { group.questions.splice(qi, 1); touch(); draw(); }, 'danger'),
                    ]),
                ]),
                textBox(q.label, { maxlength: '300', className: 'builder-question-label' }, S.question_label),
                textBox(q.help, { maxlength: '500', className: 'builder-help' }, S.help),
                extra,
                el('label', { className: 'inline builder-required' }, [required, el('span', { text: S.required })]),
            ]);
        };

        const draw = function () {
            sections.innerHTML = '';
            drawLangBar();

            state.groups.forEach(function (group, gi) {
                group.key = gi;

                const questions = el('div', { className: 'builder-questions' });
                group.questions.forEach(function (q, qi) { questions.append(questionCard(group, q, qi)); });
                if (!group.questions.length) questions.append(el('p', { className: 'muted small builder-empty', text: S.empty_section }));

                sections.append(el('section', { className: 'card builder-section' }, [
                    el('div', { className: 'builder-section-head' }, [
                        el('span', { className: 'builder-section-label', text: S.section + ' ' + (gi + 1) }),
                        el('span', { className: 'builder-tools' }, [
                            iconButton(S.move_up, '↑', function () { move(state.groups, gi, -1); }),
                            iconButton(S.move_down, '↓', function () { move(state.groups, gi, 1); }),
                            state.groups.length > 1 ? iconButton(S.remove_section, '🗑', function () {
                                if (group.questions.length && !window.confirm(S.remove_section_confirm)) return;
                                state.groups.splice(gi, 1);
                                touch();
                                draw();
                            }, 'danger') : null,
                        ]),
                    ]),
                    textBox(group.title, { maxlength: '140', className: 'builder-section-title' }, S.section_title),
                    textBox(group.description, { rows: '1', maxlength: '1000', className: 'builder-section-desc' }, S.section_desc),
                    questions,
                    el('button', { type: 'button', className: 'btn small', text: '+ ' + S.add_question, onclick: function () {
                        group.questions.push(freshQuestion());
                        touch();
                        draw();
                        const labels = sections.querySelectorAll('.builder-section')[gi].querySelectorAll('.builder-question-label');
                        if (labels.length) labels[labels.length - 1].focus();
                    } }),
                ]));
            });
        };

        const drawSettings = function () {
            root.querySelectorAll('[data-field][data-i18n]').forEach(function (field) {
                if (!field.dataset.base) field.dataset.base = field.placeholder;
                bindText(field, state[field.dataset.field], field.dataset.base);
            });
        };

        root.querySelectorAll('[data-field]:not([data-i18n])').forEach(function (field) {
            const key = field.dataset.field;
            if (field.type === 'radio') field.checked = state[key] === field.value;
            else field.value = state[key] || '';

            field.addEventListener(field.type === 'radio' ? 'change' : 'input', function () {
                if (field.type === 'radio' && !field.checked) return;
                state[key] = field.value;
                if (key === 'audience') usersBox.hidden = state.audience !== 'users';
                touch();
            });
        });

        usersBox.hidden = state.audience !== 'users';

        const preset = function () {
            if (!picker.tomselect) return;
            (state.users || []).forEach(function (u) {
                picker.tomselect.addOption({ id: u.id, name: u.name });
                picker.tomselect.addItem(String(u.id), true);
            });
            picker.tomselect.on('change', touch);
        };
        if (picker.tomselect) preset();
        else setTimeout(function () { initPicker(picker); preset(); }, 0);

        root.querySelector('[data-add-section]').addEventListener('click', function () {
            state.groups.push({ id: null, title: {}, description: {}, questions: [freshQuestion()] });
            touch();
            draw();
        });

        root.querySelectorAll('[data-survey-save]').forEach(function (button) {
            button.addEventListener('click', async function () {
                errorBox.hidden = true;
                const payload = JSON.parse(JSON.stringify(state));
                payload.users = picker.tomselect ? picker.tomselect.getValue().map(Number) : [];
                payload.groups.forEach(function (g) { delete g.key; });

                root.querySelectorAll('[data-survey-save]').forEach(function (b) { b.disabled = true; });
                stateLabel.textContent = S.saving;

                const result = await postJson('/admin/surveys/save', { survey: JSON.stringify(payload), status: button.dataset.status || '' });

                root.querySelectorAll('[data-survey-save]').forEach(function (b) { b.disabled = false; });

                if (!result.ok) {
                    errorBox.textContent = result.error || 'Error';
                    errorBox.hidden = false;
                    stateLabel.textContent = S.unsaved;
                    return;
                }

                dirty = false;
                if (window.Turbo) window.Turbo.visit(result.redirect, { action: 'replace' });
                else window.location.href = result.redirect;
            });
        });

        window.addEventListener('beforeunload', function (event) {
            if (!dirty || !document.body.contains(root)) return;
            event.preventDefault();
            event.returnValue = '';
        });

        drawSettings();
        draw();
    });

    /**
     * A giveaway form's badge gate ([data-badge-gate]): switching it on
     * shows the picker and loads the campaign badges of the user's Twitch
     * channel, by name and icon; the badges already chosen stay ticked.
     */
    async function loadBadges(picker) {
        const box = picker.querySelector('[data-badge-options]');
        const status = picker.querySelector('[data-badge-status]');
        const ticked = Array.from(box.querySelectorAll('input:checked')).map(function (input) { return input.value; });
        const kept = {};
        box.querySelectorAll('.badge-option').forEach(function (option) { kept[option.querySelector('input').value] = option; });

        status.hidden = false;
        status.textContent = picker.dataset.loading;

        let answer;
        try {
            answer = await (await fetch(picker.dataset.url, { headers: { 'Accept': 'application/json' } })).json();
        } catch (e) {
            answer = { ok: false };
        }

        if (!answer.ok) {
            status.textContent = answer.error || 'Error';
            return;
        }

        const seen = {};
        answer.badges.forEach(function (badge) {
            seen[badge.id] = true;
            if (kept[badge.id]) return;
            const option = el('label', 'badge-option');
            const input = el('input');
            input.type = 'checkbox';
            input.name = 'badges[]';
            input.value = badge.id;
            input.checked = ticked.indexOf(badge.id) !== -1;
            option.append(input);
            if (badge.image) {
                const img = el('img');
                img.src = badge.image;
                img.alt = '';
                img.width = 18;
                img.height = 18;
                option.append(img);
            }
            option.append(el('span', null, badge.title));
            box.append(option);
        });

        status.textContent = answer.badges.length === 0 ? picker.dataset.none : '';
        status.hidden = answer.badges.length !== 0;
        picker.dataset.loaded = '1';
    }

    document.addEventListener('change', function (event) {
        const gate = event.target.closest('[data-badge-gate]');
        if (!gate) return;
        const picker = gate.closest('form').querySelector('[data-badge-picker]');
        if (!picker) return;
        picker.hidden = !gate.checked;
        if (gate.checked && !picker.dataset.loaded) loadBadges(picker);
    });

    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-badge-load]');
        if (!button) return;
        loadBadges(button.closest('[data-badge-picker]'));
    });

    /**
     * Administration → E-mails, editing a message ([data-email-editor]):
     * the preview follows the typing (rendered by StreamOrg with sample
     * values, nothing saved), and switches between HTML and plain text.
     */
    onPage(function () {
        const editor = document.querySelector('[data-email-editor]');
        if (!editor) return;

        const form = editor.querySelector('[data-email-form]');
        const frame = editor.querySelector('[data-preview-html]');
        const text = editor.querySelector('[data-preview-text]');
        const subject = editor.querySelector('[data-preview-subject]');
        let timer = null;

        editor.querySelectorAll('[data-preview-show]').forEach(function (button) {
            button.addEventListener('click', function () {
                const html = button.dataset.previewShow === 'html';
                if (frame) frame.hidden = !html;
                if (text) text.hidden = html;
                editor.querySelectorAll('[data-preview-show]').forEach(function (b) { b.classList.toggle('active', b === button); });
            });
        });

        if (!form || !frame) return;

        form.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(async function () {
                const answer = await postJson('/admin/emails/preview', new FormData(form));
                if (!answer.ok) return;
                frame.srcdoc = answer.html;
                if (text) text.textContent = answer.text;
                if (subject) subject.textContent = answer.subject;
            }, 350);
        });
    });

    /** The sign-up form's time zone ([data-timezone-guess]): the browser's own, so dates read right from the start. */
    onPage(function () {
        document.querySelectorAll('[data-timezone-guess]').forEach(function (input) {
            if (input.value) return;
            try { input.value = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) { }
        });
    });

    /**
     * Items of a list put in another order by dragging their handle
     * ([data-drag-handle], mouse or touch), or with the arrow keys on it;
     * rows of a table, or cards of a grid. onChange runs after each move.
     */
    function dragSort(list, onChange) {
        let dragged = null;

        list.addEventListener('pointerdown', function (event) {
            const handle = event.target.closest('[data-drag-handle]');
            if (!handle || event.button > 0) return;
            dragged = Array.from(list.children).find(function (item) { return item.contains(handle); }) || null;
            if (!dragged) return;
            event.preventDefault();
            dragged.classList.add('dragging');
            handle.setPointerCapture(event.pointerId);
        });

        list.addEventListener('pointermove', function (event) {
            if (!dragged) return;
            const over = document.elementFromPoint(event.clientX, event.clientY);
            const item = over ? Array.from(list.children).find(function (child) { return child.contains(over); }) : null;
            if (!item || item === dragged) return;
            const box = item.getBoundingClientRect();
            const grid = getComputedStyle(list).display === 'grid';
            const after = grid ? event.clientX > box.left + box.width / 2 : event.clientY > box.top + box.height / 2;
            list.insertBefore(dragged, after ? item.nextSibling : item);
        });

        const drop = function () {
            if (!dragged) return;
            dragged.classList.remove('dragging');
            dragged = null;
            onChange();
        };

        list.addEventListener('pointerup', drop);
        list.addEventListener('pointercancel', drop);

        list.addEventListener('keydown', function (event) {
            const handle = event.target.closest('[data-drag-handle]');
            const earlier = event.key === 'ArrowUp' || event.key === 'ArrowLeft';
            const later = event.key === 'ArrowDown' || event.key === 'ArrowRight';
            if (!handle || (!earlier && !later)) return;
            event.preventDefault();
            const item = Array.from(list.children).find(function (child) { return child.contains(handle); });
            if (!item) return;

            if (earlier && item.previousElementSibling) list.insertBefore(item, item.previousElementSibling);
            if (later && item.nextElementSibling) list.insertBefore(item.nextElementSibling, item);
            handle.focus();
            onChange();
        });
    }

    /** A giveaway's prize order ([data-prize-order]): each change is saved, and the numbers follow. */
    onPage(function () {
        const body = document.querySelector('[data-prize-order]');
        if (!body) return;

        let saved = Array.from(body.rows).map(function (row) { return row.dataset.prize; }).join(',');

        dragSort(body, async function () {
            Array.from(body.rows).forEach(function (row, i) {
                const pos = row.querySelector('[data-prize-pos]');
                if (pos) pos.textContent = String(i + 1);
            });

            const order = Array.from(body.rows).map(function (row) { return row.dataset.prize; }).join(',');
            if (order === saved) return;

            const answer = await postJson('/giveaways/prizes/order', { id: body.dataset.id, order: order });
            if (answer.ok) {
                saved = order;
            } else if (window.Turbo) {
                window.Turbo.visit(window.location.href, { action: 'replace' });
            } else {
                window.location.reload();
            }
        });
    });

    /**
     * "Draw with a battle" in a giveaway with a prize set per winner
     * ([data-battle-round]): the prizes ticked for the round go along, in
     * the list's order; with none ticked, a confirmation that the prizes
     * follow the list.
     */
    document.addEventListener('click', async function (event) {
        const link = event.target.closest('[data-battle-round]');
        if (!link || event.button > 0 || event.ctrlKey || event.metaKey) return;
        event.preventDefault();

        const ids = Array.from(document.querySelectorAll('[data-round-prize]:checked')).map(function (box) { return box.value; });
        let href = link.href;

        if (ids.length > 0) {
            href += '&prizes=' + ids.join(',');
        } else if (!(await confirmModal(link.dataset.confirmTitle, link.dataset.confirmText, true))) {
            return;
        }

        if (window.Turbo) window.Turbo.visit(href);
        else window.location.href = href;
    });

    /**
     * A giveaway's draw by a hosted game ([data-game-draw]): speaks the
     * integration contract with the sandboxed frame (config on ready,
     * commands, settings), records the confirmed result as the giveaway's
     * winners and answers it with bossdraw:saved, and warns before leaving
     * while a draw is under way. The prizes listed can be dragged into the
     * order this battle gives them in (data-prizes, sent with the result);
     * a round chosen on the giveaway page (data-round) also sets the
     * number of winners.
     */
    onPage(function () {
        const root = document.querySelector('[data-game-draw]');
        if (!root) return;

        const frame = root.querySelector('[data-game-frame]');
        const S = readJson(root, '[data-game-draw-strings]', {});
        const contract = Number(root.dataset.contract);
        const badge = root.querySelector('[data-game-draw-phase]');
        const message = root.querySelector('[data-game-draw-message]');
        const form = root.querySelector('[data-game-draw-options]');
        const commands = root.querySelectorAll('[data-game-command]');
        const UNDER_WAY = ['open', 'running', 'showdown', 'result'];
        const COMMANDS = { open: ['idle', 'result', 'done'], reopen: ['result', 'done'], start: ['open'], reset: ['open', 'running', 'showdown', 'result', 'done'] };

        let config = readJson(root, '[data-game-draw-config]', {});
        let phase = null;
        let configured = false;
        let applying = false;
        let refreshed = null;

        const say = function (text, error) {
            message.textContent = text || '';
            message.hidden = !text;
            message.classList.toggle('error', !!error);
        };

        const send = function (data) {
            if (frame.contentWindow) frame.contentWindow.postMessage(Object.assign({ contract: contract }, data), '*');
        };

        const sendConfig = function () {
            send({ type: 'bossdraw:config', config: config });
        };

        const showPhase = function () {
            badge.textContent = configured ? ((S.phase || {})[phase || 'idle'] || phase) : S.waiting;
            commands.forEach(function (button) {
                button.disabled = !configured || (COMMANDS[button.dataset.gameCommand] || []).indexOf(phase || 'idle') === -1;
            });
        };

        const saveResult = async function (data) {
            if (typeof data.id !== 'string' || data.id.length > 64 || !data.result || typeof data.result !== 'object') return;

            let answer;
            try {
                answer = await postJson('/giveaways/battle/result', { id: root.dataset.id, prizes: root.dataset.prizes || '', result: JSON.stringify(data.result) });
            } catch (e) {
                answer = { ok: false, message: S.unreachable };
            }

            const text = answer.message || answer.error || S.unreachable;
            send({ type: 'bossdraw:saved', id: data.id, ok: !!answer.ok, message: text });
            say(text, !answer.ok);

            if (answer.ok && answer.config) refreshed = answer.config;
            if (answer.ok && Array.isArray(answer.round) && root.dataset.prizes) {
                const left = answer.round.map(String);
                root.querySelectorAll('[data-round-item]').forEach(function (item) {
                    item.classList.toggle('done', left.indexOf(item.dataset.roundItem) === -1);
                });
                root.dataset.prizes = left.join(',');
                if (root.dataset.round) root.dataset.round = left.join(',');
                numberRound();
            }
        };

        window.addEventListener('message', function (event) {
            if (event.source !== frame.contentWindow || !event.data || typeof event.data !== 'object') return;

            const data = event.data;
            if (typeof data.type !== 'string' || data.type.indexOf('bossdraw:') !== 0 || data.contract !== contract) return;

            switch (data.type) {
                case 'bossdraw:ready':
                    sendConfig();
                    break;
                case 'bossdraw:configured':
                    configured = true;
                    if (applying) say(S.applied);
                    applying = false;
                    showPhase();
                    break;
                case 'bossdraw:error':
                    say(data.detail === 'busy' ? S.busy : S.refused + (typeof data.detail === 'string' ? ' (' + data.detail.slice(0, 40) + ')' : ''), true);
                    applying = false;
                    break;
                case 'bossdraw:state':
                    if (!Object.prototype.hasOwnProperty.call(S.phase || {}, data.phase)) return;
                    phase = data.phase;
                    if (phase === 'idle' && refreshed) {
                        config = refreshed;
                        refreshed = null;
                        sendConfig();
                    }
                    showPhase();
                    break;
                case 'bossdraw:result':
                    saveResult(data);
                    break;
                case 'bossdraw:settings':
                    if (data.settings && typeof data.settings === 'object') {
                        postJson('/giveaways/battle/settings', { settings: JSON.stringify(data.settings) });
                    }
                    break;
            }
        });

        setTimeout(function () {
            if (!configured && document.body.contains(root)) say(S.noAnswer, true);
        }, 15000);

        const roundList = root.querySelector('[data-round-list]');

        const numberRound = function () {
            let n = 0;
            root.querySelectorAll('[data-round-item]').forEach(function (item) {
                const pos = item.querySelector('[data-round-pos]');
                if (pos) pos.textContent = item.classList.contains('done') ? '✓' : String(++n);
            });
        };

        if (roundList) {
            numberRound();
            dragSort(roundList, function () {
                const ids = Array.from(roundList.children).filter(function (item) { return !item.classList.contains('done'); })
                    .map(function (item) { return item.dataset.roundItem; });
                root.dataset.prizes = ids.join(',');
                const title = root.querySelector('[data-round-title]');
                if (title) title.textContent = title.dataset.chosen;
                numberRound();
            });
        }

        commands.forEach(function (button) {
            button.addEventListener('click', function () {
                if (button.dataset.confirmText && !window.confirm(button.dataset.confirmText)) return;
                say('');
                send({ type: 'bossdraw:command', action: button.dataset.gameCommand });
            });
        });

        root.querySelector('[data-game-fullscreen]').addEventListener('click', function () {
            if (frame.requestFullscreen) frame.requestFullscreen().catch(function () { });
            else if (frame.webkitRequestFullscreen) frame.webkitRequestFullscreen();
        });

        if (form) {
            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                const data = new FormData(form);
                data.set('id', root.dataset.id);
                data.set('prizes', root.dataset.round || '');
                const answer = await postJson('/giveaways/battle/options', data);

                if (!answer.ok || !answer.config) {
                    say(answer.message || answer.error || S.unreachable, true);
                    return;
                }

                config = answer.config;
                refreshed = null;
                applying = true;
                sendConfig();
            });
        }

        const underWay = function () {
            return document.body.contains(root) && UNDER_WAY.indexOf(phase) !== -1;
        };

        window.addEventListener('beforeunload', function (event) {
            if (!underWay()) return;
            event.preventDefault();
            event.returnValue = '';
        });

        document.addEventListener('turbo:before-visit', function (event) {
            if (underWay() && !window.confirm(S.leave)) event.preventDefault();
        });

        showPhase();
    });

    /** Error pages: "Back" shows only when there is a page of this site to go back to. */
    onPage(function () {
        document.querySelectorAll('[data-history-back]').forEach(function (button) {
            let sameSite = false;
            try { sameSite = document.referrer !== '' && new URL(document.referrer).origin === window.location.origin; } catch (e) { }
            button.hidden = !(sameSite && window.history.length > 1);
            button.onclick = function () { window.history.back(); };
        });
    });

    /**
     * "Add a streamer" inside a collab form ([data-cast-add]): a Twitch
     * search whose "+" adds the person to the streamers list and ticks them
     * in this collab's cast, without leaving the form; people who use
     * StreamOrg are marked (they can plan together).
     */
    document.addEventListener('click', function (event) {
        const toggle = event.target.closest('[data-cast-add-toggle]');
        if (!toggle) return;
        const panel = toggle.closest('[data-cast-add]').querySelector('[data-cast-add-panel]');
        panel.hidden = !panel.hidden;
        toggle.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        if (!panel.hidden) panel.querySelector('[data-cast-add-search]').focus();
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' && event.target.matches('[data-cast-add-search]')) event.preventDefault();
    });

    /**
     * Puts a streamer in a collab form's cast (once): a row with their
     * picture, name, role and a remove button, from the page's template.
     */
    function castAddRow(box, item, id) {
        const fieldset = box.closest('fieldset') || box.parentNode;
        const list = fieldset.querySelector('.cast-list');
        const existing = list.querySelector('.cast-row[data-cast-id="' + id + '"]');

        if (existing) {
            existing.scrollIntoView({ block: 'nearest' });
            existing.classList.remove('just-added');
            void existing.offsetWidth;
            existing.classList.add('just-added');
            return;
        }

        const template = document.querySelector('template[data-cast-template]');
        const holder = document.createElement('div');
        holder.innerHTML = template.innerHTML.replace(/__ID__/g, String(id));
        const row = holder.firstElementChild;
        row.querySelector('[data-cast-name]').textContent = item.name;

        if (item.avatar) {
            const img = document.createElement('img');
            img.className = 'cast-avatar';
            img.alt = '';
            img.referrerPolicy = 'no-referrer';
            img.src = item.avatar;
            row.querySelector('.cast-avatar').replaceWith(img);
        } else {
            row.querySelector('.cast-avatar').textContent = String(item.name || '?').charAt(0).toUpperCase();
        }

        if (item.on_streamorg || item.streamorg) {
            const badge = document.createElement('span');
            badge.className = 'badge on-streamorg';
            badge.textContent = (window.STREAMORG_L || {}).on_streamorg || 'StreamOrg';
            row.querySelector('.cast-name').append(' ', badge);
        }

        row.classList.add('just-added');
        list.append(row);

        const known = window.STREAMORG_CAST_STREAMERS || [];
        if (!known.some(function (s) { return String(s.id) === String(id); })) {
            known.push({ id: Number(id), name: item.name, avatar: item.avatar || null, streamorg: Boolean(item.on_streamorg) });
            window.STREAMORG_CAST_STREAMERS = known;
        }
    }

    document.addEventListener('click', function (event) {
        const remove = event.target.closest('[data-cast-remove]');
        if (remove) remove.closest('.cast-row').remove();
    });

    /** The collab form's own streamer search: the user's streamers by name, the ones not chosen yet. */
    function castPickResults(search) {
        const picker = search.closest('[data-cast-picker]');
        const results = picker.querySelector('[data-cast-pick-results]');
        const fieldset = picker.closest('fieldset');
        const chosen = new Set(Array.from(fieldset.querySelectorAll('.cast-row[data-cast-id]')).map(function (r) { return r.dataset.castId; }));
        const fold = function (t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
        const term = fold(search.value.trim());
        const matches = (window.STREAMORG_CAST_STREAMERS || [])
            .filter(function (s) { return !chosen.has(String(s.id)) && (term === '' || fold(s.name).indexOf(term) !== -1); })
            .slice(0, 8);

        results.replaceChildren();

        if (!matches.length) {
            if (term === '') { results.hidden = true; return; }
            const empty = document.createElement('p');
            empty.className = 'muted small';
            empty.textContent = (window.STREAMORG_L || {}).picker_none || '—';
            results.append(empty);
            results.hidden = false;
            return;
        }

        matches.forEach(function (s, i) {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'cast-pick-option' + (i === 0 ? ' active' : '');
            option.dataset.castPick = String(s.id);

            const pic = s.avatar ? document.createElement('img') : document.createElement('span');
            pic.className = 'cast-avatar';
            if (s.avatar) { pic.src = s.avatar; pic.alt = ''; pic.loading = 'lazy'; pic.referrerPolicy = 'no-referrer'; }
            else pic.textContent = String(s.name).charAt(0).toUpperCase();

            const name = document.createElement('span');
            name.textContent = s.name;
            option.append(pic, name);
            results.append(option);
        });

        results.hidden = false;
    }

    function castPick(search, id) {
        const s = (window.STREAMORG_CAST_STREAMERS || []).find(function (x) { return String(x.id) === String(id); });
        if (!s) return;
        castAddRow(search.closest('[data-cast-picker]'), s, s.id);
        search.value = '';
        castPickResults(search);
        search.focus();
    }

    document.addEventListener('input', function (event) {
        const search = event.target.closest('[data-cast-pick-search]');
        if (search) castPickResults(search);
    });

    document.addEventListener('focusin', function (event) {
        const search = event.target.closest('[data-cast-pick-search]');
        if (search) castPickResults(search);
    });

    document.addEventListener('keydown', function (event) {
        const search = event.target.closest('[data-cast-pick-search]');
        if (!search) return;

        const results = search.closest('[data-cast-picker]').querySelector('[data-cast-pick-results]');
        const options = Array.from(results.querySelectorAll('[data-cast-pick]'));
        const current = options.findIndex(function (o) { return o.classList.contains('active'); });

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (!options.length) return;
            const next = (current + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
            options.forEach(function (o, i) { o.classList.toggle('active', i === next); });
            options[next].scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (options[current]) castPick(search, options[current].dataset.castPick);
        }
    });

    /** Escape closes the streamer suggestions first, not the form's window. */
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        const search = event.target.closest('[data-cast-pick-search]');
        const results = search ? search.closest('[data-cast-picker]').querySelector('[data-cast-pick-results]') : null;
        if (!results || results.hidden) return;

        results.hidden = true;
        event.preventDefault();
        event.stopPropagation();
    }, true);

    document.addEventListener('mousedown', function (event) {
        const option = event.target.closest('[data-cast-pick]');
        if (option) {
            event.preventDefault();
            castPick(option.closest('[data-cast-picker]').querySelector('[data-cast-pick-search]'), option.dataset.castPick);
            return;
        }

        document.querySelectorAll('[data-cast-pick-results]').forEach(function (results) {
            if (!results.closest('[data-cast-picker]').contains(event.target)) results.hidden = true;
        });
    });

    document.addEventListener('input', function (event) {
        const search = event.target.closest('[data-cast-add-search]');
        if (!search) return;

        const box = search.closest('[data-cast-add]');
        const results = box.querySelector('[data-cast-add-results]');
        clearTimeout(search._timer);

        search._timer = setTimeout(async function () {
            const term = search.value.trim();
            if (term.length < 2) { results.innerHTML = ''; return; }

            const mine = (search._seq = (search._seq || 0) + 1);
            results.innerHTML = skeletonRows(2);
            const response = await fetch(url('/streamers/search') + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
            const data = await response.json().catch(function () { return { ok: false }; });
            if (mine !== search._seq) return;

            results.innerHTML = '';

            if (!data.ok || !data.results.length) {
                const empty = document.createElement('p');
                empty.className = 'muted small';
                empty.textContent = data.ok ? results.dataset.empty : (data.error || 'Error');
                results.append(empty);
                return;
            }

            data.results.slice(0, 8).forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'cast-add-result';

                const img = document.createElement('img');
                img.alt = '';
                img.loading = 'lazy';
                if (item.avatar) img.src = item.avatar;

                const name = document.createElement('span');
                name.className = 'cast-add-name';
                const strong = document.createElement('strong');
                strong.textContent = item.name;
                const login = document.createElement('small');
                login.className = 'muted';
                login.textContent = '@' + item.login;
                name.append(strong, ' ', login);

                if (item.on_streamorg) {
                    const badge = document.createElement('span');
                    badge.className = 'badge on-streamorg';
                    badge.textContent = results.dataset.streamorg;
                    badge.title = results.dataset.streamorgHint;
                    name.append(' ', badge);
                }

                const add = document.createElement('button');
                add.type = 'button';
                add.className = 'btn small';
                add.textContent = '+';
                add.addEventListener('click', async function () {
                    add.disabled = true;
                    add.textContent = '…';
                    const result = await postJson('/streamers/import', { ref: item.ref });

                    if (!result.ok) {
                        add.disabled = false;
                        add.textContent = '+';
                        window.alert(result.error || 'Error');
                        return;
                    }

                    add.textContent = '✓';
                    row.classList.add('done');
                    login.textContent = '@' + item.login + ' · ' + results.dataset.added;
                    castAddRow(box, item, result.id);
                });

                row.append(img, name, add);
                results.append(row);
            });
        }, 320);
    });

    function userMenu(open) {
        const button = document.getElementById('usermenu-button');
        const panel = document.getElementById('usermenu-panel');
        if (!button || !panel) return;

        const show = open === undefined ? panel.hidden : open;
        panel.hidden = !show;
        button.setAttribute('aria-expanded', show ? 'true' : 'false');
    }

    document.addEventListener('click', function (event) {
        if (event.target.closest('#usermenu-button')) {
            userMenu();
            return;
        }

        if (!event.target.closest('#usermenu-panel')) userMenu(false);

        if (event.target.closest('#nav-backdrop, [data-close-nav]')) setNavOpen(false);
    });

    /** Light / dark / auto from the user menu: applied at once, saved in the background. */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-set-mode]');
        if (!button) return;

        const mode = button.dataset.setMode;

        button.parentElement.querySelectorAll('[data-set-mode]').forEach(function (b) {
            b.setAttribute('aria-checked', b === button ? 'true' : 'false');
        });

        if (window.StreamOrgTheme) window.StreamOrgTheme.setMode(mode);

        const meta = document.querySelector('meta[name="streamorg-theme"]');
        if (meta) {
            const parts = meta.content.split(' ');
            parts[2] = mode;
            meta.content = parts.join(' ');
        }

        postJson('/profile/theme-mode', { mode: mode });
    });

    /**
     * Lists marked data-auto-refresh="<seconds>" (Stream tools → Events)
     * reload their own content in place while the tab is visible, without
     * moving the page.
     */
    let autoRefresh = null;

    onPage(function () {
        clearInterval(autoRefresh);
        const list = document.querySelector('[data-auto-refresh]');
        if (!list) return;

        const seconds = Math.max(10, parseInt(list.dataset.autoRefresh, 10) || 30);

        autoRefresh = setInterval(async function () {
            const current = document.querySelector('[data-auto-refresh]');
            if (!current) {
                clearInterval(autoRefresh);
                return;
            }
            if (document.hidden || document.body.classList.contains('modal-open')) return;

            const response = await fetch(location.href, { headers: { 'Accept': 'text/html' } }).catch(function () { return null; });
            if (!response || !response.ok) return;

            const fresh = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-auto-refresh]');
            if (fresh && fresh.innerHTML !== current.innerHTML) current.innerHTML = fresh.innerHTML;
        }, seconds * 1000);
    });

    /**
     * Page tabs (partials/tabs.php): the chosen panel shows at once, the
     * others hide, and the address keeps the choice. A calendar in a panel
     * that just appeared is told to measure itself again.
     */
    document.addEventListener('click', function (event) {
        const tab = event.target.closest('[data-tabs] [data-tab]');
        if (!tab) return;

        const key = tab.dataset.tab;
        tab.closest('[data-tabs]').querySelectorAll('[data-tab]').forEach(function (t) {
            const on = t === tab;
            t.classList.toggle('active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
        });

        document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
            panel.hidden = panel.dataset.tabPanel !== key;
        });

        const params = new URLSearchParams(window.location.search);
        params.set('tab', key);
        history.replaceState(history.state, '', window.location.pathname + '?' + params.toString() + window.location.hash);

        window.dispatchEvent(new Event('resize'));
    });

    /** Table or cards from the user menu: the lists change at once, saved in the background. */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-set-view]');
        if (!button) return;

        const view = button.dataset.setView;

        button.parentElement.querySelectorAll('[data-set-view]').forEach(function (b) {
            b.setAttribute('aria-checked', b === button ? 'true' : 'false');
        });

        document.documentElement.dataset.view = view;
        if (window.STREAMORG_PREFS) window.STREAMORG_PREFS['view.mode'] = [view];

        postJson('/preferences', { key: 'view.mode', value: JSON.stringify([view]) });
    });

    /** On phones, tabs that scroll sideways start with the current one in sight. */
    document.addEventListener('turbo:load', function () {
        document.querySelectorAll('.page-tabs, .bot-tabs, .form-tabs, .subnav').forEach(function (bar) {
            const active = bar.querySelector('.active');
            if (!active || bar.scrollWidth <= bar.clientWidth) return;

            const gap = active.getBoundingClientRect().left - bar.getBoundingClientRect().left;
            bar.scrollLeft += gap - (bar.clientWidth - active.offsetWidth) / 2;
        });
    });

    /** A page from the cache or the server shows the view chosen now, not when it was rendered. */
    document.addEventListener('turbo:load', function () {
        const view = document.documentElement.dataset.view;

        document.querySelectorAll('[data-set-view]').forEach(function (b) {
            b.setAttribute('aria-checked', b.dataset.setView === view ? 'true' : 'false');
        });
    });

    /**
     * Appearance tab: preview the chosen theme, mode and text size before
     * saving. Picking a style shows its colours and takes the one last
     * picked in it, else the colour in use if it has it, else its first.
     */
    document.addEventListener('change', function (event) {
        const form = event.target.closest('[data-appearance]');

        if (form) {
            if (event.target.matches('input[name="theme"]')) event.target.closest('[data-theme-colours]').dataset.last = event.target.value;

            if (event.target.matches('[data-theme-style]')) {
                const now = form.querySelector('input[name="theme"]:checked');
                const from = now && now.closest('[data-theme-colours]').dataset.themeColours;
                const colour = !now ? '' : (from === 'clean' ? now.value : now.value.slice(from.length + 1));
                const panels = form.querySelectorAll('[data-theme-colours]');

                panels.forEach(function (panel) { panel.classList.toggle('open', panel.dataset.themeColours === event.target.value); });

                const panel = form.querySelector('[data-theme-colours].open');
                const same = panel.dataset.themeColours === 'clean' ? colour : panel.dataset.themeColours + '-' + colour;
                const find = function (value) {
                    return Array.prototype.find.call(panel.querySelectorAll('input[name="theme"]'), function (input) { return input.value === value; });
                };
                (find(panel.dataset.last) || find(same) || panel.querySelector('input[name="theme"]')).checked = true;
            }

            const family = form.querySelector('input[name="theme"]:checked');
            const mode = form.querySelector('input[name="theme_mode"]:checked');
            const size = form.querySelector('input[name="text_size"]:checked');
            const root = document.documentElement;

            if (size) {
                root.dataset.textSize = size.value;
                if (window.StreamOrgTheme && window.StreamOrgTheme.navMode) window.StreamOrgTheme.navMode();
            }

            if (family) {
                root.dataset.themeLight = family.dataset.light;
                root.dataset.themeDark = family.dataset.dark;
            }

            if (mode) root.dataset.themeMode = mode.value;
            if (window.StreamOrgTheme) window.StreamOrgTheme.apply();
            return;
        }

        const file = event.target.closest('input[data-autosubmit-file]');
        if (file && file.files.length) file.form.requestSubmit();
    });

    function closeNavGroups(except) {
        document.querySelectorAll('.navgroup[data-open]').forEach(function (group) {
            if (group === except) return;
            delete group.dataset.open;
            const top = group.querySelector('.navtop');
            if (top) top.setAttribute('aria-expanded', 'false');
        });
    }

    document.addEventListener('click', function (event) {
        const top = event.target.closest('.navtop');

        if (top) {
            if (isDrawer()) return;

            const group = top.closest('.navgroup');
            const open = 'open' in group.dataset;

            closeNavGroups(group);

            if (open) {
                delete group.dataset.open;
                top.setAttribute('aria-expanded', 'false');
            } else {
                group.dataset.open = '';
                top.setAttribute('aria-expanded', 'true');
            }

            return;
        }

        if (!event.target.closest('.navmenu')) {
            closeNavGroups(null);
        }

        const navToggle = navToggleEl();

        if (navToggle && !event.target.closest('#mainnav') && !event.target.closest('#nav-toggle')
            && document.body.classList.contains('nav-open')) {
            setNavOpen(false);
        }
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('#nav-toggle')) return;

        setNavOpen(!document.body.classList.contains('nav-open'));
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;

        closeNavGroups(null);

        const panel = document.getElementById('usermenu-panel');

        if (panel && !panel.hidden) {
            userMenu(false);
            document.getElementById('usermenu-button').focus();
        }

        const navToggle = navToggleEl();

        if (navToggle && document.body.classList.contains('nav-open')) {
            setNavOpen(false);
            navToggle.focus();
        }
    });

    /** Whether the main menu is the drawer: a narrow screen, or a wider one at a larger text size. */
    function isDrawer() {
        return document.documentElement.classList.contains('nav-drawer') || window.matchMedia('(max-width: 900px)').matches;
    }

    window.matchMedia('(max-width: 900px)').addEventListener('change', function () {
        if (!isDrawer()) setNavOpen(false);
    });

    document.addEventListener('streamorg:navmode', function () {
        if (!isDrawer()) setNavOpen(false);
    });

    function applyDocumentMeta() {
        const theme = document.querySelector('meta[name="streamorg-theme"]');
        const lang  = document.querySelector('meta[name="streamorg-lang"]');
        const size  = document.querySelector('meta[name="streamorg-text-size"]');

        if (theme) {
            const parts = theme.content.split(' ');
            const root = document.documentElement;
            root.dataset.themeLight = parts[0];
            root.dataset.themeDark = parts[1];
            root.dataset.themeMode = parts[2];
            if (window.StreamOrgTheme) window.StreamOrgTheme.apply();
        }
        if (lang) document.documentElement.lang = lang.content;
        if (size) document.documentElement.dataset.textSize = size.content;
        if (window.StreamOrgTheme && window.StreamOrgTheme.navMode) window.StreamOrgTheme.navMode();
    }

    /** Stream-safe secret fields (overlay links): shown only while focused. */
    document.addEventListener('focusin', function (event) {
        const field = event.target.closest && event.target.closest('input[data-reveal-on-focus]');
        if (!field) return;
        field.type = 'text';
        field.select();
    });
    document.addEventListener('focusout', function (event) {
        const field = event.target.closest && event.target.closest('input[data-reveal-on-focus]');
        if (field) field.type = 'password';
    });

    let studioSound = null;
    let studioPlayback = null;

    /** Plays a sound (or a part of it) through the shared SoundLib, stopping the one before. */
    function studioPlay(src, options) {
        const Lib = typeof SoundLib === 'function' ? SoundLib : window.SoundLib;
        if (typeof Lib !== 'function') return null;
        if (!studioSound) studioSound = new Lib('');
        if (studioPlayback) studioPlayback.stop();
        studioPlayback = studioSound.play(src, options || {});
        return studioPlayback;
    }

    function studioStop() {
        if (studioPlayback) studioPlayback.stop();
        studioPlayback = null;
    }

    document.addEventListener('turbo:before-cache', studioStop);

    function readJson(root, selector, fallback) {
        const el = root.querySelector(selector);
        if (!el) return fallback;
        try { return JSON.parse(el.textContent); } catch (e) { return fallback; }
    }

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    function seconds(value) {
        const n = Math.max(0, Number(value) || 0);
        const m = Math.floor(n / 60);
        const s = n - m * 60;
        return m + ':' + (s < 10 ? '0' : '') + s.toFixed(2);
    }

    function megabytes(bytes) {
        return (bytes / 1048576).toFixed(1);
    }

    /** A sound file's length, measured in the browser before upload (null when it cannot be read). */
    async function soundLength(file) {
        const Context = window.AudioContext || window.webkitAudioContext;
        if (!Context) return null;

        try {
            const context = new Context();
            const decoded = await context.decodeAudioData(await file.arrayBuffer());
            context.close();
            return decoded.duration;
        } catch (e) {
            return null;
        }
    }

    /**
     * Media library: uploads (drop, paste a pick), and per asset a player,
     * rename, the sprite segment editor (start and end marked while
     * listening) and delete. Shared media in a user's library is read-only.
     */
    function mediaLibrary(box) {
        const S = readJson(box, '[data-media-strings]', {});
        const sharedLibrary = box.dataset.shared === '1';
        const list = box.querySelector('[data-media-list]');
        const empty = box.querySelector('[data-media-empty]');
        const input = box.querySelector('[data-media-input]');
        const drop = box.querySelector('[data-media-drop]');
        const error = box.querySelector('[data-media-error]');
        const usage = box.querySelector('[data-media-usage]');
        let assets = readJson(box, '[data-media-assets]', []);

        const fail = function (message) {
            error.textContent = message || '';
            error.hidden = !message;
        };

        const setUsage = function (bytes) {
            if (!usage || bytes === null || bytes === undefined) return;
            usage.textContent = (S.usage || '%s / %s MB').replace('%s', megabytes(bytes)).replace('%s', megabytes(parseInt(usage.dataset.quota, 10) || 0));
        };

        const segmentRow = function (segment, audio, rows, onChange) {
            const row = el('div', 'segment-row');
            row.dataset.key = segment.key || '';

            const name = el('input');
            name.type = 'text';
            name.maxLength = 40;
            name.value = segment.name || '';
            name.placeholder = S.segment_name;
            name.setAttribute('aria-label', S.segment_name);
            name.dataset.part = 'name';

            const timeField = function (value, label, part) {
                const wrap = el('span', 'segment-time');
                const field = el('input');
                field.type = 'number';
                field.min = '0';
                field.step = '0.01';
                field.value = Number(value || 0).toFixed(2);
                field.setAttribute('aria-label', label);
                field.dataset.part = part;
                const mark = el('button', 'btn small ghost', S.mark_short);
                mark.type = 'button';
                mark.title = S.mark + ' (' + label + ')';
                mark.addEventListener('click', function () {
                    field.value = audio.currentTime.toFixed(2);
                    onChange();
                });
                wrap.append(el('small', 'muted', label), field, mark);
                return wrap;
            };

            const start = timeField(segment.start, S.start, 'start');
            const end = timeField((segment.start || 0) + (segment.duration || 0), S.end, 'end');

            const play = el('button', 'btn small', '▶');
            play.type = 'button';
            play.title = S.play;
            play.addEventListener('click', function () {
                const from = Number(start.querySelector('input').value) || 0;
                const to = Number(end.querySelector('input').value) || 0;
                audio.pause();
                if (to > from) studioPlay(audio.currentSrc || audio.src, { start: from, duration: to - from });
            });

            const remove = el('button', 'btn small danger-btn', '×');
            remove.type = 'button';
            remove.title = S.remove;
            remove.addEventListener('click', function () {
                row.remove();
                onChange();
            });

            row.addEventListener('input', onChange);
            row.append(name, start, end, play, remove);
            rows.append(row);
        };

        const readSegments = function (rows) {
            return Array.prototype.map.call(rows.querySelectorAll('.segment-row'), function (row) {
                const start = Number(row.querySelector('[data-part="start"]').value) || 0;
                const end = Number(row.querySelector('[data-part="end"]').value) || 0;
                return { key: row.dataset.key, name: row.querySelector('[data-part="name"]').value, start: start, duration: Math.max(0, end - start) };
            });
        };

        const card = function (asset) {
            const editable = sharedLibrary || !asset.shared;
            const item = el('article', 'media-item kind-' + asset.kind);
            const head = el('div', 'media-head');

            if (asset.kind === 'image') {
                const img = el('img', 'media-thumb');
                img.src = asset.url;
                img.alt = '';
                img.loading = 'lazy';
                head.append(img);
            } else {
                const icon = el('span', 'media-icon', '♪');
                icon.setAttribute('aria-hidden', 'true');
                head.append(icon);
            }

            const titleBox = el('div', 'media-title');
            let nameField = null;

            if (editable) {
                nameField = el('input');
                nameField.type = 'text';
                nameField.maxLength = 80;
                nameField.value = asset.name;
                nameField.setAttribute('aria-label', S.name);
                titleBox.append(nameField);
            } else {
                titleBox.append(el('strong', '', asset.name));
            }

            const meta = [];
            if (asset.duration) meta.push(seconds(asset.duration));
            if (asset.width) meta.push(asset.width + '×' + asset.height);
            meta.push(megabytes(asset.bytes) + ' MB');
            const metaLine = el('small', 'muted', meta.join(' · '));
            if (asset.shared && !sharedLibrary) metaLine.prepend(el('span', 'badge', S.shared), ' ');
            titleBox.append(metaLine);
            head.append(titleBox);
            item.append(head);

            let rows = null;
            let audio = null;

            if (asset.kind === 'sound') {
                audio = el('audio', 'media-audio');
                audio.controls = true;
                audio.preload = 'none';
                audio.src = asset.url;
                item.append(audio);

                const details = el('details', 'media-segments');
                const summary = el('summary', '', S.segments + ' (' + asset.segments.length + ')');
                details.append(summary);
                rows = el('div', 'segment-rows');

                if (editable) {
                    details.append(el('p', 'muted small', S.segments_hint));
                    asset.segments.forEach(function (segment) { segmentRow(segment, audio, rows, changed); });
                    details.append(rows);
                    const add = el('button', 'btn small', '+ ' + S.add_segment);
                    add.type = 'button';
                    add.addEventListener('click', function () {
                        const at = audio.currentTime || 0;
                        segmentRow({ key: '', name: '', start: at, duration: Math.min(1, (asset.duration || at + 1) - at) }, audio, rows, changed);
                        changed();
                    });
                    details.append(add);
                } else {
                    asset.segments.forEach(function (segment) {
                        const row = el('div', 'segment-row readonly');
                        const play = el('button', 'btn small', '▶');
                        play.type = 'button';
                        play.addEventListener('click', function () { studioPlay(asset.url, { start: segment.start, duration: segment.duration }); });
                        row.append(play, el('span', '', segment.name), el('small', 'muted', seconds(segment.start) + ' – ' + seconds(segment.start + segment.duration)));
                        rows.append(row);
                    });
                    details.append(rows);
                }

                if (editable || asset.segments.length) item.append(details);
            }

            let save = null;

            function changed() {
                if (save) save.disabled = false;
            }

            if (editable) {
                const actions = el('div', 'card-actions');
                save = el('button', 'btn small primary', S.save);
                save.type = 'button';
                save.disabled = true;
                nameField.addEventListener('input', changed);

                save.addEventListener('click', async function () {
                    save.disabled = true;
                    const result = await postJson('/media-library/update', {
                        id: asset.id,
                        name: nameField.value,
                        segments: JSON.stringify(rows ? readSegments(rows) : [])
                    });

                    if (!result.ok) {
                        save.disabled = false;
                        fail(result.error);
                        return;
                    }

                    fail('');
                    assets = assets.map(function (a) { return a.id === asset.id ? result.asset : a; });
                    item.replaceWith(card(result.asset));
                });

                const remove = el('button', 'btn small danger-btn', S.delete);
                remove.type = 'button';
                remove.addEventListener('click', async function () {
                    if (!(await confirmModal(S.delete, S.delete_confirm))) return;
                    const result = await postJson('/media-library/delete', { id: asset.id });

                    if (!result.ok) {
                        fail(result.error);
                        return;
                    }

                    assets = assets.filter(function (a) { return a.id !== asset.id; });
                    item.remove();
                    if (!sharedLibrary) setUsage(result.usage);
                    empty.hidden = assets.length > 0;
                });

                actions.append(save, remove);
                item.append(actions);
            }

            return item;
        };

        const render = function () {
            list.replaceChildren.apply(list, assets.map(card));
            empty.hidden = assets.length > 0;
        };

        const upload = async function (file) {
            const pending = el('article', 'media-item uploading', S.uploading + ' ' + file.name);
            list.prepend(pending);
            empty.hidden = true;

            const body = new FormData();
            body.append('file', file, file.name);
            body.append('_token', csrf());
            if (sharedLibrary) body.append('shared', '1');

            if (/^audio\//.test(file.type) || /\.(mp3|ogg|wav)$/i.test(file.name)) {
                const length = await soundLength(file);
                if (length) body.append('duration', String(length));
            }

            let result;
            try {
                const response = await fetch(url('/media-library'), { method: 'POST', headers: { 'X-CSRF-Token': csrf(), 'Accept': 'application/json' }, body: body });
                result = await response.json();
            } catch (e) {
                result = { ok: false, error: e.message };
            }

            pending.remove();

            if (!result.ok) {
                fail(file.name + ': ' + result.error);
                empty.hidden = assets.length > 0;
                return;
            }

            fail('');
            assets.unshift(result.asset);
            list.prepend(card(result.asset));
            if (!sharedLibrary) setUsage(result.usage);
        };

        const uploadAll = async function (files) {
            for (const file of Array.prototype.slice.call(files)) {
                await upload(file);
            }
        };

        drop.addEventListener('click', function () { input.click(); });
        drop.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                input.click();
            }
        });
        input.addEventListener('change', function () {
            uploadAll(input.files);
            input.value = '';
        });
        ['dragenter', 'dragover'].forEach(function (type) {
            drop.addEventListener(type, function (event) {
                if (!event.dataTransfer || Array.prototype.indexOf.call(event.dataTransfer.types, 'Files') === -1) return;
                event.preventDefault();
                drop.classList.add('dragging');
            });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            drop.addEventListener(type, function () { drop.classList.remove('dragging'); });
        });
        drop.addEventListener('drop', function (event) {
            if (!event.dataTransfer || !event.dataTransfer.files.length) return;
            event.preventDefault();
            uploadAll(event.dataTransfer.files);
        });

        render();
    }

    onPage(function () {
        document.querySelectorAll('[data-media-library]').forEach(mediaLibrary);
    });

    /**
     * Tabs inside a form (the overlay's settings and its sounds per viewer):
     * every panel stays in the form, only one shows; the open tab is
     * remembered for the page while the browser tab lasts.
     */
    onPage(function () {
        document.querySelectorAll('[data-form-tabs]').forEach(function (tabs) {
            const form = tabs.closest('form');
            const show = function (name) {
                tabs.querySelectorAll('[data-form-tab]').forEach(function (tab) {
                    const on = tab.dataset.formTab === name;
                    tab.classList.toggle('active', on);
                    tab.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                form.querySelectorAll('[data-form-panel]').forEach(function (panel) { panel.hidden = panel.dataset.formPanel !== name; });
                try { sessionStorage.setItem(tabs.dataset.key, name); } catch (e) { }
            };

            tabs.addEventListener('click', function (event) {
                const tab = event.target.closest('[data-form-tab]');
                if (tab) show(tab.dataset.formTab);
            });

            let saved = null;
            try { saved = sessionStorage.getItem(tabs.dataset.key); } catch (e) { }
            if (saved && tabs.querySelector('[data-form-tab="' + saved + '"]')) show(saved);
        });
    });

    /**
     * Overlay settings page: the sound and image pickers, and the preview
     * (the overlay page in a frame, scaled down). Every change, in the
     * simple form or the advanced text and CSS, is read by StreamOrg as it
     * would be saved and sent to the preview, with what the text had
     * wrong; the preview's shoutout lookups go through this page. The
     * other test reaches the overlay open in OBS.
     */
    onPage(function () {
        const editor = document.querySelector('[data-overlay-editor]');
        if (!editor) return;

        const form = editor.querySelector('[data-overlay-form]');
        const frame = editor.querySelector('[data-preview]');
        const box = editor.querySelector('[data-preview-box]');
        const result = editor.querySelector('[data-test-result]');
        const unsaved = editor.querySelector('[data-unsaved]');
        const warningsBox = editor.querySelector('[data-ini-warnings]');
        const S = readJson(editor, '[data-overlay-strings]', {});
        const media = {};
        readJson(editor, '[data-overlay-media]', []).forEach(function (m) { media[m.id] = m; });

        let current = null;
        let pending = null;
        let asked = 0;

        const fillSegments = function (wrap) {
            const asset = media[wrap.querySelector('[data-sound-asset]').value];
            const select = wrap.querySelector('[data-sound-segment]');
            const chosen = select.value || select.dataset.chosen || '';
            const segments = asset ? asset.segments : [];
            select.replaceChildren(new Option(S.whole, ''));
            segments.forEach(function (s) { select.add(new Option(s.name + ' (' + seconds(s.start) + ')', s.key, false, s.key === chosen)); });
            select.dataset.chosen = '';
            wrap.querySelector('[data-sound-segment-wrap]').hidden = segments.length === 0;
        };

        const showThumb = function (wrap) {
            const asset = media[wrap.querySelector('[data-image-asset]').value];
            const img = wrap.querySelector('[data-image-thumb]');
            img.hidden = !asset;
            if (asset) img.src = asset.url;
        };

        const soundOf = function (field) {
            const asset = media[field.querySelector('[data-sound-asset]').value];
            if (!asset) return null;
            const key = field.querySelector('[data-sound-segment]').value;
            const segment = asset.segments.filter(function (s) { return s.key === key; })[0];
            return {
                url: asset.url,
                start: segment ? segment.start : 0,
                duration: segment ? segment.duration : null,
                volume: Number(field.querySelector('input[type="range"]').value)
            };
        };

        const send = function (message) {
            if (frame.contentWindow) frame.contentWindow.postMessage(message, '*');
        };

        const sendSettings = function () {
            if (current) send({ type: 'streamorg-preview-settings', settings: current.settings, css: current.css, channel: S.channel, channel_id: S.channel_id });
        };

        const showWarnings = function (warnings) {
            if (!warningsBox) return;
            const list = warningsBox.querySelector('ul');
            list.replaceChildren.apply(list, (warnings || []).map(function (w) {
                return el('li', '', (w.line > 0 ? S.line.replace('%d', w.line) + ': ' : '') + w.message);
            }));
            warningsBox.hidden = !(warnings || []).length;
        };

        /** Asks StreamOrg what the form or text gives now (the latest answer wins). */
        const refresh = async function () {
            const body = new URLSearchParams(new FormData(form));
            body.delete('switch_to');
            const ticket = ++asked;
            let answer;
            try { answer = await postJson('/overlays/preview', body); } catch (e) { return; }
            if (ticket !== asked || !answer.ok) return;
            current = answer;
            showWarnings(answer.warnings);
            sendSettings();
        };

        const scale = function () {
            const width = parseInt(box.dataset.width, 10) || 1920;
            frame.style.transform = 'scale(' + (box.clientWidth / width) + ')';
        };

        const initSound = function (field) {
            fillSegments(field);
            field.querySelector('[data-sound-asset]').addEventListener('change', function () { fillSegments(field); });
            field.querySelector('[data-sound-play]').addEventListener('click', function () {
                const sound = soundOf(field);
                if (sound) studioPlay(sound.url, { start: sound.start, duration: sound.duration, volume: sound.volume });
            });
        };

        editor.querySelectorAll('.kind-sound').forEach(initSound);

        editor.querySelectorAll('[data-rules]').forEach(function (rules) {
            const rows = rules.querySelector('[data-rule-rows]');
            const template = rules.querySelector('[data-rule-template]');
            let next = parseInt(rules.dataset.next, 10) || 0;

            rules.querySelector('[data-rule-add]').addEventListener('click', function () {
                const row = template.content.firstElementChild.cloneNode(true);
                const index = String(next++);
                row.querySelectorAll('[name]').forEach(function (input) { input.name = input.name.replace('__i__', index); });
                rows.append(row);
                row.querySelectorAll('.kind-sound').forEach(initSound);
                row.querySelector('input[type="text"]').focus();
                changed(60);
            });

            rules.addEventListener('click', function (event) {
                const remove = event.target.closest('[data-rule-remove]');
                if (!remove) return;
                remove.closest('[data-rule-row]').remove();
                changed(60);
            });
        });

        editor.querySelectorAll('.kind-image').forEach(function (field) {
            showThumb(field);
            field.querySelector('[data-image-asset]').addEventListener('change', function () { showThumb(field); });
        });

        const changed = function (delay) {
            unsaved.hidden = false;
            clearTimeout(pending);
            pending = setTimeout(refresh, delay);
        };

        form.addEventListener('input', function () { changed(300); });
        form.addEventListener('change', function () { changed(60); });

        frame.addEventListener('load', function () {
            if (current) sendSettings(); else refresh();
        });
        refresh();
        scale();
        if (window.ResizeObserver) new ResizeObserver(scale).observe(box);

        let previewVoice = null;
        window.addEventListener('message', async function (event) {
            if (event.source !== frame.contentWindow || !event.data) return;
            if (event.data.type === 'streamorg-preview-badges') {
                let badges = {};
                try {
                    badges = (await (await fetch(url('/overlays/badges?id=' + encodeURIComponent(editor.dataset.id)), { headers: { 'Accept': 'application/json' } })).json()).badges || {};
                } catch (e) { }
                send({ type: 'streamorg-preview-badges-result', badges: badges });
                return;
            }
            if (event.data.type === 'streamorg-preview-speech-stop') {
                if (previewVoice) previewVoice.pause();
                previewVoice = null;
                return;
            }
            if (event.data.type === 'streamorg-preview-speech') {
                const d = event.data;
                const query = new URLSearchParams({ id: editor.dataset.id, text: String(d.text || ''), voice: String(d.voice || ''), lang: String(d.lang || ''), rate: String(d.rate || 1) });
                const audio = new Audio(url('/overlays/speech?' + query.toString()));
                audio.volume = Math.max(0, Math.min(1, Number(d.volume ?? 1)));
                previewVoice = audio;
                let answered = false;
                const done = function (spoken) {
                    if (answered) return;
                    answered = true;
                    if (previewVoice === audio) previewVoice = null;
                    send({ type: 'streamorg-preview-speech-done', id: d.id, spoken: spoken });
                };
                audio.onended = function () { done(true); };
                audio.onpause = function () { done(true); };
                audio.onerror = function () { done(false); };
                audio.play().catch(function () { done(false); });
                return;
            }
            if (event.data.type !== 'streamorg-preview-lookup') return;
            let channel = null;
            try {
                const response = await fetch(url('/overlays/lookup?id=' + encodeURIComponent(editor.dataset.id) + '&login=' + encodeURIComponent(event.data.login)), { headers: { 'Accept': 'application/json' } });
                channel = (await response.json()).channel || null;
            } catch (e) { }
            send({ type: 'streamorg-preview-lookup-result', id: event.data.id, channel: channel });
        });

        const nameField = editor.querySelector('[data-test-user]');
        const testName = function () {
            const name = nameField ? nameField.value.trim().replace(/^@/, '') : '';
            return /^[A-Za-z0-9_]{1,25}$/.test(name) ? name : '';
        };
        const say = function (text) {
            result.textContent = text;
            result.hidden = !text;
        };

        /** A test in the preview, with the unsaved settings, for the name given (or the sample one). */
        const previewTest = function (event, name) {
            sendSettings();
            send({ type: 'streamorg-preview-test', payload: { event: event, user: name || S.sample, label: S.test_label } });
        };

        editor.querySelectorAll('[data-test-preview]').forEach(function (button) {
            button.addEventListener('click', function () { previewTest(button.dataset.testPreview, testName()); });
        });

        editor.querySelectorAll('[data-test-live]').forEach(function (button) {
            button.addEventListener('click', async function () {
                button.disabled = true;
                const answer = await postJson('/overlays/test', { id: editor.dataset.id, event: button.dataset.testLive, user: testName() });
                button.disabled = false;
                say(answer.ok ? S.sent : answer.error);
            });
        });

        const stop = editor.querySelector('[data-test-stop]');
        if (stop) {
            stop.addEventListener('click', async function () {
                studioStop();
                send({ type: 'streamorg-preview-stop' });
                say(S.stopped);

                if (stop.dataset.live === '1') {
                    const answer = await postJson('/overlays/stop', { id: editor.dataset.id });
                    if (!answer.ok) say(answer.error);
                }
            });
        }

        /** The per-viewer tab: "Test" shows that viewer's own alert in the preview. */
        editor.addEventListener('click', function (event) {
            const button = event.target.closest('[data-rule-test]');
            if (!button) return;

            const field = button.closest('[data-rule-row]').querySelector('.rule-login input');
            const name = field.value.trim().replace(/^@/, '');

            if (!/^[A-Za-z0-9_]{1,25}$/.test(name)) {
                say(S.name_first);
                field.focus();
                return;
            }

            if (nameField) nameField.value = name;
            previewTest(editor.dataset.type === 'watch_streak' ? 'streak_big' : (editor.querySelector('[data-test-preview]') || {}).dataset.testPreview, name);
            frame.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        });
    });

    /**
     * Twitch account picker ([data-twitch-pick], the giveaway winner): a
     * search showing picture, name and login; picking one puts its Twitch
     * id in the form, so the winner is that exact account. Typing again
     * drops the pick; a login typed without picking is looked up on save.
     * Also the creator picker of Keys → Transfers, whose results carry a
     * note in place of the login.
     */
    document.addEventListener('input', function (event) {
        const search = event.target.closest('[data-twitch-pick-search]');
        if (!search) return;

        const box = search.closest('[data-twitch-pick]');
        const results = box.querySelector('[data-twitch-pick-results]');
        box.querySelector('[data-twitch-pick-id]').value = '';
        box.querySelector('[data-twitch-pick-chosen]').hidden = true;
        clearTimeout(search._timer);

        search._timer = setTimeout(async function () {
            const term = search.value.trim();
            if (term.replace(/^@/, '').length < 2) { results.replaceChildren(); return; }

            const mine = (search._seq = (search._seq || 0) + 1);
            results.innerHTML = skeletonRows(2);

            let data;
            try {
                const response = await fetch(box.dataset.searchUrl + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                data = await response.json();
            } catch (e) {
                data = { ok: false };
            }
            if (mine !== search._seq) return;

            results.replaceChildren();

            if (!data.ok || !data.results.length) {
                const empty = document.createElement('p');
                empty.className = 'muted small';
                empty.textContent = data.ok ? box.dataset.empty : (data.error || 'Error');
                results.append(empty);
                return;
            }

            data.results.forEach(function (item) {
                const row = document.createElement('button');
                row.type = 'button';
                row.className = 'cast-add-result twitch-pick-option';

                let img = document.createElement('img');
                img.alt = '';
                img.loading = 'lazy';
                if (item.avatar) {
                    img.src = item.avatar;
                } else {
                    img = document.createElement('span');
                    img.className = 'cast-avatar';
                    img.textContent = item.login.charAt(0).toUpperCase();
                }

                const name = document.createElement('span');
                name.className = 'cast-add-name';
                const strong = document.createElement('strong');
                strong.textContent = item.name;
                const login = document.createElement('small');
                login.className = 'muted';
                login.textContent = item.note || '@' + item.login;
                name.append(strong, ' ', login);

                row.append(img, name);
                row.addEventListener('click', function () {
                    box.querySelector('[data-twitch-pick-id]').value = item.ref;
                    search.value = item.login;
                    const chosen = box.querySelector('[data-twitch-pick-chosen]');
                    const avatar = chosen.querySelector('[data-twitch-pick-avatar]');
                    avatar.hidden = !item.avatar;
                    if (item.avatar) avatar.src = item.avatar;
                    chosen.querySelector('[data-twitch-pick-name]').textContent = item.name;
                    chosen.querySelector('[data-twitch-pick-login]').textContent = item.note || '@' + item.login;
                    chosen.hidden = false;
                    search.closest('label').hidden = true;
                    results.replaceChildren();
                });
                results.append(row);
            });
        }, 300);
    });

    /** Opening the give form: the vault's Give button brings its key already chosen; otherwise nothing is. */
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-modal-form="#give-key"]');
        if (!button) return;

        const box = document.querySelector('#give-key [data-key-pick]');
        if (!box) return;

        setTimeout(function () { keyPickChoose(box, 'key_id', button.dataset.giveKey || ''); });
    }, true);

    document.addEventListener('click', function (event) {
        const change = event.target.closest('[data-twitch-pick-change]');
        if (!change) return;

        const box = change.closest('[data-twitch-pick]');
        const search = box.querySelector('[data-twitch-pick-search]');
        box.querySelector('[data-twitch-pick-id]').value = '';
        box.querySelector('[data-twitch-pick-chosen]').hidden = true;
        search.closest('label').hidden = false;
        search.focus();
        search.select();
    });

    /**
     * The loading cover: whenever Turbo's progress bar (under the menu bar)
     * shows, the page is dimmed, a loader shows and nothing under it can be
     * clicked or typed into; when the bar goes, so does the cover. Turbo
     * decides both, for every page load and form it sends (failed and
     * cancelled ones too), and the forms sent in the background show the
     * bar themselves. A filter bar's reload keeps the page usable. The
     * cover sits on <html>, so it survives Turbo swapping the body.
     */
    let busyCover = null;

    let loaderCount = 0;

    /**
     * The loader: three drops in the theme's colours circling one another,
     * melting together and pulling apart like liquid (a blur and an alpha
     * threshold), over the word "Loading…".
     */
    function loaderHtml() {
        const goo = 'busy-goo-' + (++loaderCount);

        return '<div class="page-busy-loader">'
            + '<svg class="busy-goo" viewBox="0 0 120 80" aria-hidden="true" focusable="false">'
            + '<defs><filter id="' + goo + '" x="-20%" y="-20%" width="140%" height="140%">'
            + '<feGaussianBlur in="SourceGraphic" stdDeviation="5" result="blur"/>'
            + '<feColorMatrix in="blur" mode="matrix" values="1 0 0 0 0  0 1 0 0 0  0 0 1 0 0  0 0 0 22 -9"/>'
            + '</filter></defs>'
            + '<g filter="url(#' + goo + ')">'
            + '<circle class="busy-drop busy-drop-core" cx="60" cy="40" r="13"/>'
            + '<g class="busy-orbit busy-orbit-a"><circle class="busy-drop busy-drop-a" cx="86" cy="40" r="10"/></g>'
            + '<g class="busy-orbit busy-orbit-b"><circle class="busy-drop busy-drop-b" cx="60" cy="18" r="8"/></g>'
            + '</g></svg>'
            + '<span class="page-busy-text"></span></div>';
    }

    /** A loader's markup with its line filled in. */
    function loaderElement(className) {
        const node = document.createElement('div');
        node.className = className;
        node.innerHTML = loaderHtml();
        node.querySelector('.page-busy-text').textContent = (window.STREAMORG_L || {}).loading_page || '…';
        return node;
    }

    /** Puts the loading cover over the whole page, or takes it away. */
    function setPageBusy(on) {
        const root = document.documentElement;

        if (on && !busyCover) {
            busyCover = loaderElement('page-busy');
        }

        if (on && !busyCover.isConnected) root.append(busyCover);

        root.classList.toggle('is-loading', on);
        if (document.body) document.body.inert = on;
    }

    /** Turbo's progress bar, or null without Turbo. */
    function progressBar() {
        const adapter = window.Turbo && window.Turbo.session && window.Turbo.session.adapter;
        return adapter && adapter.progressBar ? adapter.progressBar : null;
    }

    /** Makes the cover follow the progress bar (once). */
    function tieCoverToProgressBar() {
        const bar = progressBar();
        if (!bar || bar.coverTied) return;

        const show = bar.show.bind(bar);
        const hide = bar.hide.bind(bar);
        bar.coverTied = true;

        bar.show = function () {
            show();
            const adapter = window.Turbo.session.adapter;
            const going = adapter.location ? adapter.location.pathname : null;
            if (!modalSending && !(filterPath && going === filterPath)) setPageBusy(true);
        };

        bar.hide = function () {
            hide();
            setPageBusy(false);
        };
    }

    /** The page is set up: its content fades in. */
    function pageReady() {
        requestAnimationFrame(function () {
            document.documentElement.classList.remove('is-preparing');
        });
    }

    /** Set while a pop-up form is sent and its next page loads: the window shows the loading, not the whole page. */
    let modalSending = false;

    /**
     * Puts the pop-up window in its loading state: its content dims, the
     * loader shows over it, and it can be neither used nor closed until the
     * form is answered (and, when taken, until the next page shows).
     */
    function setModalSending(on) {
        modalSending = on;
        if (!modal) return;

        const panel = modal.querySelector('.modal-panel');
        let loader = modal.querySelector(':scope > .modal-busy');

        if (on && !loader) {
            loader = loaderElement('modal-busy');
            modal.append(loader);
        }

        modal.classList.toggle('is-sending', on);
        if (panel) panel.inert = on;
        if (!on && loader) loader.remove();
    }

    /** Shows why a form sent in the background was refused, at the top of the form. */
    function showFormError(form, message) {
        let box = form.querySelector(':scope > .form-error');

        if (!box) {
            box = document.createElement('div');
            box.className = 'flash flash-error form-error';
            box.setAttribute('role', 'alert');
            form.prepend(box);
        }

        box.textContent = message;
        box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /** Goes where a form sent in the background said, reloading even when that is this page (or this page with an anchor). */
    function followForm(location) {
        const to = new URL(location, window.location.href);

        if (to.origin !== window.location.origin || !window.Turbo) {
            window.location.assign(to.href);
            return;
        }

        const same = to.pathname === window.location.pathname && to.search === window.location.search;
        const anchor = to.hash.slice(1);
        to.hash = '';

        if (anchor) {
            document.addEventListener('turbo:load', function () {
                const target = document.getElementById(anchor);
                history.replaceState(history.state, '', '#' + anchor);
                if (target) target.scrollIntoView({ block: 'start' });
            }, { once: true });
        }

        window.Turbo.visit(to.href, { action: same ? 'replace' : 'advance' });
    }

    /**
     * Forms in pop-up windows are sent in the background: when the server
     * refuses them, the window stays open with everything typed and says
     * why; when it takes them, the page goes where it would have gone, its
     * success message waiting there. Forms with a handler of their own
     * (which stops the event first) are left to it; data-native-submit
     * opts a form out.
     */
    document.addEventListener('submit', async function (event) {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !modal || !modal.contains(form)) return;
        if ((form.getAttribute('method') || '').toLowerCase() !== 'post' || form.hasAttribute('data-native-submit') || form.dataset.turbo === 'false') return;

        event.preventDefault();
        if (form.dataset.sending) return;

        const L = window.STREAMORG_L || {};
        const submitter = event.submitter && event.submitter.form === form ? event.submitter : null;
        const body = new FormData(form, submitter || undefined);
        const buttons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        let result = null;

        const bar = progressBar();

        form.dataset.sending = '1';
        buttons.forEach(function (b) { b.disabled = true; });
        form.querySelectorAll(':scope > .form-error').forEach(function (box) { box.remove(); });
        setModalSending(true);

        if (bar) {
            bar.setValue(0);
            bar.show();
        } else {
            setPageBusy(true);
        }

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'X-StreamOrg-Form': '1', 'X-CSRF-Token': csrf(), 'Accept': 'application/json' },
                body: body,
            });
            result = await response.json();
        } catch (e) {
            result = null;
        }

        if (result && result.ok) {
            if (window.Turbo && window.Turbo.cache) window.Turbo.cache.clear();
            followForm(result.location || window.location.href);
            return;
        }

        delete form.dataset.sending;
        buttons.forEach(function (b) { b.disabled = false; });
        setModalSending(false);
        if (bar) bar.hide(); else setPageBusy(false);
        showFormError(form, (result && result.error) || L.form_failed || 'Error');
    });

    function runPageInits() {
        loadGlobals();
        applyDocumentMeta();
        pageInits.forEach(function (fn) {
            try {
                fn();
            } catch (e) {
                if (window.console) console.error(e);
            }
        });
        pageReady();
    }

    if (window.Turbo) {
        if (window.Turbo.config && window.Turbo.config.drive) {
            window.Turbo.config.drive.progressBarDelay = 150;
        }

        let firstPageDone = false;

        const firstPage = function () {
            firstPageDone = true;
            runPageInits();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', firstPage, { once: true });
        } else {
            firstPage();
        }

        document.addEventListener('turbo:load', function (event) {
            const timing = event.detail && event.detail.timing;
            const pageLoad = !timing || Object.keys(timing).length === 0;

            if (pageLoad && firstPageDone) return;
            runPageInits();
        });

        tieCoverToProgressBar();

        document.addEventListener('turbo:load', function () {
            filterPath = null;
            modalSending = false;
        });

        document.addEventListener('turbo:before-visit', function (event) {
            if (filterPath && new URL(event.detail.url, location.href).pathname !== filterPath) {
                filterPath = null;
                filterVisit = false;
            }
        });

        document.addEventListener('turbo:render', function () {
            setTimeout(pageReady, 150);
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                setPageBusy(false);
                pageReady();
            }
        });

        document.addEventListener('turbo:before-render', function () {
            const active = document.activeElement;

            if (filterVisit && active && active.matches && active.matches('form[data-filters] [data-filter-search]')) {
                typedMeanwhile = { name: active.name, value: active.value, caret: active.selectionStart };
            }

            if (!filterVisit) document.documentElement.classList.add('is-preparing');
            filterVisit = false;

            closeModal(true);
            destroyPlanner();
        });

        document.addEventListener('turbo:render', function () {
            loadGlobals();
            modal = document.getElementById('modal');
            hostedNode = null;
            hostedHome = null;
            applyDocumentMeta();
        });

        document.addEventListener('turbo:before-cache', function () {
            closeModal(true);
            destroyPlanner();

            document.querySelectorAll('select.tomselected').forEach(function (select) {
                if (select.tomselect) select.tomselect.destroy();
            });

            undoTableExtras();

            document.querySelectorAll('.key-field').forEach(function (field) {
                if (field.dataset.id) {
                    field.value = '';
                    delete field.dataset.loaded;
                }
                field.classList.add('masked');
            });
        });
    } else if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runPageInits);
    } else {
        runPageInits();
    }

    /**
     * Profile → Personal data: changing the e-mail asks for the current
     * password, so its field shows (and is required) only once the e-mail
     * differs from the saved one.
     */
    document.addEventListener('input', function (event) {
        const email = event.target.closest && event.target.closest('[data-email-was]');
        if (!email) return;

        const box = email.form && email.form.querySelector('[data-email-password]');
        if (!box) return;

        const changed = email.value.trim().toLowerCase() !== email.dataset.emailWas.trim().toLowerCase();
        box.hidden = !changed;
        box.querySelector('input').required = changed;
    });

    document.addEventListener('change', function (event) {
        if (!event.target.matches('.who-radio')) return;
        const flip = event.target.closest('.who-flip');
        if (flip) flip.classList.add('is-turned');
    });

    document.addEventListener('input', function (event) {
        if (!event.target.matches('[data-release-at]')) return;
        const give = event.target.form.querySelector('[data-audience-give]');
        if (give) give.textContent = event.target.value ? give.dataset.later : give.dataset.now;
    });
})();
