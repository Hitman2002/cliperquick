const assignmentRoot = document.querySelector('[data-admin-event-assignment]');

if (assignmentRoot) {
    const storageKey = 'admin-selected-event-ids';
    const navigationType = performance.getEntriesByType('navigation')[0]?.type;
    if (assignmentRoot.dataset.assignmentSaved === 'true' || navigationType === 'reload') {
        sessionStorage.removeItem(storageKey);
    }
    let storedIds = [];
    try {
        storedIds = JSON.parse(sessionStorage.getItem(storageKey) ?? '[]');
    } catch {
        storedIds = [];
    }
    const selectedIds = new Set(Array.isArray(storedIds) ? storedIds.map(Number).filter(Number.isInteger) : []);
    const cards = [...assignmentRoot.querySelectorAll('[data-assign-event]')];
    const toolbar = assignmentRoot.querySelector('[data-assignment-toolbar]');
    const count = assignmentRoot.querySelector('[data-assignment-count]');
    const dialog = assignmentRoot.querySelector('[data-assignment-dialog]');
    const dialogCount = dialog.querySelector('[data-dialog-count]');
    const inputs = dialog.querySelector('[data-assignment-inputs]');

    const render = () => {
        cards.forEach((card) => {
            const selected = selectedIds.has(Number(card.dataset.eventId));
            card.setAttribute('aria-pressed', String(selected));
            card.classList.toggle('border-[#d5ff62]', selected);
            card.classList.toggle('bg-[#d5ff62]/10', selected);
            const check = card.querySelector('[data-assignment-check]');
            check.classList.toggle('hidden', !selected);
            check.classList.toggle('flex', selected);
        });
        count.textContent = String(selectedIds.size);
        toolbar.classList.toggle('hidden', selectedIds.size === 0);
        toolbar.classList.toggle('flex', selectedIds.size > 0);
        assignmentRoot.classList.toggle('pb-20', selectedIds.size > 0);
        sessionStorage.setItem(storageKey, JSON.stringify([...selectedIds]));
    };

    const toggle = (card) => {
        const eventId = Number(card.dataset.eventId);
        if (selectedIds.has(eventId)) selectedIds.delete(eventId);
        else selectedIds.add(eventId);
        render();
    };

    cards.forEach((card) => {
        let holdTimer;
        let longPressActivated = false;
        const cancelHold = () => window.clearTimeout(holdTimer);
        card.addEventListener('pointerdown', (event) => {
            if (event.pointerType === 'mouse' && event.button !== 0) return;
            cancelHold();
            longPressActivated = false;
            holdTimer = window.setTimeout(() => {
                longPressActivated = true;
                toggle(card);
            }, 550);
        });
        ['pointerup', 'pointerleave', 'pointercancel'].forEach(name => card.addEventListener(name, cancelHold));
        card.addEventListener('click', (event) => {
            if (longPressActivated) {
                longPressActivated = false;
                return;
            }
            if (event.detail > 1) return;
            toggle(card);
        });
    });

    assignmentRoot.querySelector('[data-assignment-clear]').addEventListener('click', () => {
        selectedIds.clear();
        render();
    });
    assignmentRoot.querySelector('[data-assignment-open]').addEventListener('click', () => {
        if (selectedIds.size === 0) return;
        inputs.replaceChildren();
        [...selectedIds].forEach((eventId) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'event_ids[]';
            input.value = String(eventId);
            inputs.append(input);
        });
        dialogCount.textContent = String(selectedIds.size);
        dialog.showModal();
    });
    assignmentRoot.querySelector('[data-assignment-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    render();
}
