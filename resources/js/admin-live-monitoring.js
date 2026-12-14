const adminMonitoring = document.querySelector('[data-admin-live-monitoring]');

if (adminMonitoring) {
    const eventButtons = [...adminMonitoring.querySelectorAll('[data-event-option]')];
    const selectedIds = [];
    const dialog = adminMonitoring.querySelector('[data-manager-dialog]');
    const selectionCount = adminMonitoring.querySelector('[data-selection-count]');
    const selectedEvents = adminMonitoring.querySelector('[data-selected-events]');
    const eventInputs = adminMonitoring.querySelector('[data-event-inputs]');
    let pressTimer = null;
    let longPressedButton = null;

    const updateSelection = () => {
        eventButtons.forEach((button) => {
            const selected = selectedIds.includes(button.dataset.eventId);
            button.setAttribute('aria-pressed', String(selected));
            button.classList.toggle('border-[#c8ff45]', selected);
            button.classList.toggle('bg-[#c8ff45]/10', selected);
            button.classList.toggle('ring-2', selected);
            button.classList.toggle('ring-[#c8ff45]/25', selected);
        });
        selectionCount.textContent = `Izabrano ${selectedIds.length} od 4`;
        selectedEvents.replaceChildren();
        eventInputs.replaceChildren();

        selectedIds.forEach((id, index) => {
            const button = eventButtons.find((item) => item.dataset.eventId === id);
            const listItem = document.createElement('li');
            listItem.className = 'flex items-center gap-3 rounded-lg border border-[#514762] bg-[#21172d] px-3 py-2';
            const number = document.createElement('span');
            number.className = 'flex size-6 shrink-0 items-center justify-center rounded-md bg-[#c8ff45]/15 text-xs font-bold text-[#c8ff45]';
            number.setAttribute('aria-hidden', 'true');
            number.textContent = String(index + 1);
            const match = document.createElement('span');
            match.className = 'min-w-0 text-sm font-medium';
            match.textContent = button.dataset.eventName;
            listItem.append(number, match);
            selectedEvents.append(listItem);

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'event_ids[]';
            input.value = id;
            eventInputs.append(input);
        });

        if (selectedIds.length === 4 && !dialog.open) dialog.showModal();
        if (selectedIds.length < 4 && dialog.open) dialog.close();
    };

    const toggleEvent = (button) => {
        const id = button.dataset.eventId;
        const index = selectedIds.indexOf(id);
        if (index >= 0) {
            selectedIds.splice(index, 1);
        } else if (selectedIds.length < 4) {
            selectedIds.push(id);
        }
        updateSelection();
    };

    eventButtons.forEach((button) => {
        button.addEventListener('pointerdown', (event) => {
            if (event.button !== 0) return;
            longPressedButton = null;
            window.clearTimeout(pressTimer);
            pressTimer = window.setTimeout(() => {
                longPressedButton = button;
                toggleEvent(button);
            }, 450);
        });
        ['pointerup', 'pointercancel', 'pointerleave'].forEach((name) => {
            button.addEventListener(name, () => window.clearTimeout(pressTimer));
        });
        button.addEventListener('click', (event) => {
            if (longPressedButton === button) {
                longPressedButton = null;
                return;
            }
            if (selectedIds.length || event.detail === 0) toggleEvent(button);
        });
    });

    adminMonitoring.querySelector('[data-clear-selection]').addEventListener('click', () => {
        selectedIds.length = 0;
        updateSelection();
    });
    adminMonitoring.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    const search = adminMonitoring.querySelector('[data-event-search]');
    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase();
        let visible = 0;
        eventButtons.forEach((button) => {
            const match = button.dataset.search.includes(query);
            button.hidden = !match;
            button.style.display = match ? '' : 'none';
            if (match) visible += 1;
        });
        adminMonitoring.querySelector('[data-search-empty]').hidden = visible !== 0 || eventButtons.length === 0;
    });
}
