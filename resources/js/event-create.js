const initializedForms = new WeakSet();

const initializeEventForm = (form) => {
    if (initializedForms.has(form)) return;
    initializedForms.add(form);
    const lifecycle = new AbortController();
    const { signal } = lifecycle;
    form.addEventListener('event-form-destroy', () => lifecycle.abort(), { once: true });
    const date = form.querySelector('[data-event-date]');
    const time = form.querySelector('[data-event-time]');
    const sport = form.querySelector('[data-event-sport]');
    const isBasketball = () => sport?.value === 'basketball';
    const srtSelect = form.querySelector('[data-srt-select]');
    const srtPath = form.querySelector('[data-srt-path-input]');
    srtSelect?.addEventListener('change', () => {
        srtPath.value = srtSelect.selectedOptions[0]?.dataset.srtPath ?? '';
    });
    const fields = [...form.querySelectorAll('[data-sports-field]')];
    const competition = fields.find(field => field.dataset.type === 'competition');
    const teamFields = fields.filter(field => field.dataset.type === 'club');
    const searchers = new Map();

    const enableTeams = (enabled) => {
        teamFields.forEach((field) => {
            const input = field.querySelector('[data-sports-input]');
            input.disabled = !enabled;
            if (!enabled) {
                input.value = '';
                field.querySelector('[data-sports-id]').value = '';
                searchers.get(field)?.hide();
            }
        });
    };

    const updateSequence = () => {
        time.disabled = !date.value;
        if (!date.value) time.value = '';
        const leagueInput = competition.querySelector('[data-sports-input]');
        leagueInput.disabled = !time.value;
        if (!time.value && form.dataset.mode === 'create') {
            leagueInput.value = '';
            competition.querySelector('[data-sports-id]').value = '';
            searchers.get(competition)?.hide();
            enableTeams(false);
        }
    };
    date.addEventListener('change', updateSequence);
    time.addEventListener('change', updateSequence);

    fields.forEach((field) => {
        const input = field.querySelector('[data-sports-input]');
        const id = field.querySelector('[data-sports-id]');
        const results = field.querySelector('[data-sports-results]');
        let timer;
        let controller;
        let options = [];
        let active = -1;
        signal.addEventListener('abort', () => {
            clearTimeout(timer);
            controller?.abort();
        }, { once: true });

        const hide = () => {
            results.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        searchers.set(field, {
            hide,
            cancel: () => { clearTimeout(timer); controller?.abort(); hide(); },
        });

        const choose = (item) => {
            input.value = item.name;
            id.value = String(item.id);
            input.setCustomValidity('');
            hide();
            if (field === competition) enableTeams(true);
        };

        const show = (items) => {
            options = items;
            results.replaceChildren();
            if (items.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'px-3 py-2 text-xs text-slate-500';
                empty.textContent = 'Nema predloga za ovaj unos.';
                results.append(empty);
            } else {
                items.forEach((item, index) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.id = `${results.id}-option-${index}`;
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    option.className = 'block w-full rounded-md px-3 py-2 text-left text-sm text-slate-700 hover:bg-[#e8efff] focus:bg-[#e8efff] focus:outline-none';
                    option.textContent = item.context ? `${item.name} · ${item.context}` : item.name;
                    option.addEventListener('click', () => choose(item));
                    results.append(option);
                });
            }
            results.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        };

        const highlight = (index) => {
            active = index;
            [...results.querySelectorAll('[role="option"]')].forEach((option, optionIndex) => {
                option.setAttribute('aria-selected', String(optionIndex === index));
                option.classList.toggle('bg-[#e8efff]', optionIndex === index);
            });
            if (index >= 0) input.setAttribute('aria-activedescendant', `${results.id}-option-${index}`);
        };

        const search = async () => {
            if (isBasketball()) { hide(); return; }
            const query = input.value.trim();
            if (query.length < 2) { hide(); return; }
            controller?.abort();
            controller = new AbortController();
            const url = new URL(form.dataset.searchUrl, window.location.origin);
            url.searchParams.set('type', field.dataset.type);
            url.searchParams.set('q', query);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error('Pretraga nije dostupna.');
                const payload = await response.json();
                if (!isBasketball() && input.value.trim() === query) show(payload.results ?? []);
            } catch (error) {
                if (error.name !== 'AbortError' && input.value.trim() === query) show([]);
            }
        };

        input.addEventListener('input', () => {
            id.value = '';
            input.setCustomValidity('');
            if (field === competition) enableTeams(isBasketball() && Boolean(input.value.trim()));
            controller?.abort();
            clearTimeout(timer);
            if (isBasketball()) { hide(); return; }
            timer = window.setTimeout(search, 300);
        });
        input.addEventListener('focus', () => { if (!isBasketball() && input.value.trim().length >= 2 && !id.value) search(); });
        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') { hide(); return; }
            if (results.hidden || options.length === 0) return;
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                highlight(active < 0
                    ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                    : (active + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length);
            } else if (event.key === 'Enter' && active >= 0) {
                event.preventDefault();
                choose(options[active]);
            }
        });
    });

    const updateSport = (resetFields = false) => {
        fields.forEach((field) => {
            const input = field.querySelector('[data-sports-input]');
            searchers.get(field)?.cancel();
            input.required = isBasketball();
            input.setCustomValidity('');
            if (isBasketball()) {
                input.removeAttribute('role');
                input.removeAttribute('aria-autocomplete');
            } else {
                input.setAttribute('role', 'combobox');
                input.setAttribute('aria-autocomplete', 'list');
            }
            if (resetFields) {
                input.value = '';
                field.querySelector('[data-sports-id]').value = '';
            }
        });
        updateSequence();
        const leagueInput = competition.querySelector('[data-sports-input]');
        enableTeams(Boolean(leagueInput.value.trim()) && (isBasketball() || Boolean(competition.querySelector('[data-sports-id]').value) || form.dataset.mode === 'edit'));
    };
    sport?.addEventListener('change', () => updateSport(true));
    updateSport();

    form.querySelectorAll('[data-mp4-combobox]').forEach((combobox) => {
        const input = combobox.querySelector('[data-mp4-input]');
        const results = combobox.querySelector('[data-mp4-results]');
        const options = [...combobox.querySelectorAll('[data-mp4-option]')];
        let visible = [];
        let active = -1;
        const hide = () => {
            results.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            active = -1;
        };
        const choose = (option) => {
            input.value = option.dataset.url;
            hide();
            input.focus();
        };
        const highlight = () => {
            visible.forEach((option, index) => option.setAttribute('aria-selected', String(index === active)));
            if (active >= 0) {
                input.setAttribute('aria-activedescendant', visible[active].id);
                visible[active].scrollIntoView({ block: 'nearest' });
            }
        };
        const show = () => {
            const query = input.value.trim().toLocaleLowerCase();
            visible = [];
            options.forEach((option, index) => {
                option.id = `${results.id}-option-${index}`;
                const matches = option.textContent.toLocaleLowerCase().includes(query);
                const display = matches && visible.length < 8;
                option.style.display = display ? '' : 'none';
                option.setAttribute('aria-selected', 'false');
                if (display) visible.push(option);
            });
            active = -1;
            results.hidden = visible.length === 0;
            input.setAttribute('aria-expanded', String(!results.hidden));
            input.removeAttribute('aria-activedescendant');
        };
        options.forEach(option => {
            option.addEventListener('pointerdown', event => event.preventDefault());
            option.addEventListener('click', () => choose(option));
        });
        input.addEventListener('focus', show);
        input.addEventListener('input', show);
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') { hide(); return; }
            if (event.key === 'Enter' && active >= 0 && !results.hidden) {
                event.preventDefault();
                choose(visible[active]);
                return;
            }
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            event.preventDefault();
            if (results.hidden) show();
            if (!visible.length) return;
            active = event.key === 'ArrowDown'
                ? (active + 1) % visible.length
                : (active - 1 + visible.length) % visible.length;
            highlight();
        });
        document.addEventListener('pointerdown', event => {
            if (!combobox.contains(event.target)) hide();
        }, { signal });
    });

    form.addEventListener('submit', (event) => {
        if (isBasketball()) return;
        for (const field of fields) {
            const input = field.querySelector('[data-sports-input]');
            const unchanged = form.dataset.mode === 'edit' && input.value.trim() === field.dataset.originalName;
            if (!field.querySelector('[data-sports-id]').value && !unchanged) {
                event.preventDefault();
                input.setCustomValidity('Izaberite jedan od ponuđenih rezultata.');
                input.reportValidity();
                return;
            }
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if (!form.contains(event.target)) fields.forEach(field => searchers.get(field)?.hide());
        else fields.filter(field => !field.contains(event.target)).forEach(field => searchers.get(field)?.hide());
    }, { signal });
};

export function initializeEventForms(root, includeClosedDialogs = false) {
    root.querySelectorAll('[data-event-form]').forEach((form) => {
        if (includeClosedDialogs || !form.closest('dialog:not([open])')) initializeEventForm(form);
    });
}
