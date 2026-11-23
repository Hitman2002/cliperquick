let openSelect = null;
let nextSelectIndex = 0;
const initializedSelects = new WeakSet();

const initializeSelect = (select) => {
    if (initializedSelects.has(select)) return;
    initializedSelects.add(select);
    const listeners = new AbortController();
    const signal = listeners.signal;
    const trigger = document.createElement('button');
    const label = document.createElement('span');
    const arrow = document.createElement('span');
    const menu = document.createElement('div');
    const search = document.createElement('input');
    const optionsList = document.createElement('div');
    const menuId = `operator-select-menu-${nextSelectIndex++}`;
    let visibleOptions = [];
    let activeIndex = -1;

    trigger.type = 'button';
    trigger.className = `${select.className} flex items-center justify-between gap-2 text-left`;
    trigger.style.background = '#21182f';
    trigger.style.borderColor = '#5a466e';
    trigger.style.color = '#f5f1fa';
    trigger.setAttribute('role', 'combobox');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-controls', menuId);
    trigger.setAttribute('aria-expanded', 'false');
    label.className = 'min-w-0 truncate';
    arrow.className = 'shrink-0 text-[#c8ff45]';
    arrow.setAttribute('aria-hidden', 'true');
    arrow.textContent = '⌄';
    trigger.append(label, arrow);

    menu.id = menuId;
    menu.hidden = true;
    menu.setAttribute('role', 'listbox');
    menu.className = 'fixed z-[200] max-h-72 overflow-y-auto rounded-xl border border-[#5a466e] bg-[#21182f] p-1.5 shadow-[0_18px_44px_rgba(0,0,0,0.65)]';
    search.type = 'search';
    search.autocomplete = 'off';
    search.placeholder = 'Pretraži…';
    search.setAttribute('aria-label', 'Pretraži opcije');
    search.className = 'mb-1 w-full rounded-lg border border-[#5a466e] bg-[#171120] px-3 py-2 text-sm text-white placeholder:text-[#a99abb] focus:border-[#c8ff45] focus:outline-none';
    optionsList.className = 'space-y-0.5';
    menu.append(search, optionsList);
    (select.closest('dialog') || document.body).append(menu);

    const labelText = [...(select.labels?.[0]?.childNodes || [])]
        .filter(node => node.nodeType === Node.TEXT_NODE)
        .map(node => node.textContent.trim())
        .filter(Boolean)
        .join(' ') || select.getAttribute('aria-label') || select.name;
    select.hidden = true;
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    select.insertAdjacentElement('afterend', trigger);

    const sync = () => {
        label.textContent = select.selectedOptions[0]?.textContent?.trim() || 'Izaberite…';
        trigger.setAttribute('aria-label', `${labelText}: ${label.textContent}`);
        trigger.disabled = select.disabled;
        trigger.classList.toggle('opacity-50', select.disabled);
        trigger.classList.toggle('cursor-not-allowed', select.disabled);
    };
    const position = () => {
        const rect = trigger.getBoundingClientRect();
        const width = Math.min(rect.width, window.innerWidth - 16);
        const left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
        const roomBelow = window.innerHeight - rect.bottom - 13;
        const roomAbove = rect.top - 13;
        const openAbove = roomBelow < 180 && roomAbove > roomBelow;
        const availableHeight = Math.max(80, openAbove ? roomAbove : roomBelow);
        const height = Math.min(288, availableHeight);
        menu.style.left = `${left}px`;
        menu.style.width = `${width}px`;
        menu.style.top = openAbove ? `${Math.max(8, rect.top - height - 5)}px` : `${rect.bottom + 5}px`;
        menu.style.maxHeight = `${height}px`;
    };
    const close = () => {
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        trigger.removeAttribute('aria-activedescendant');
        activeIndex = -1;
        if (openSelect?.menu === menu) openSelect = null;
    };
    const highlight = () => {
        visibleOptions.forEach((option, index) => {
            option.classList.toggle('bg-[#42305c]', index === activeIndex);
        });
        if (activeIndex >= 0) {
            trigger.setAttribute('aria-activedescendant', visibleOptions[activeIndex].id);
            visibleOptions[activeIndex].scrollIntoView({ block: 'nearest' });
        }
    };
    const choose = (option) => {
        select.value = option.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        sync();
        close();
        trigger.focus();
    };
    const renderOptions = () => {
        const query = search.value.trim().toLocaleLowerCase();
        optionsList.replaceChildren();
        activeIndex = -1;
        visibleOptions = [...select.options].filter(option => !option.hidden && !option.disabled && option.textContent.toLocaleLowerCase().includes(query));
        visibleOptions.forEach((option, index) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.id = `${menuId}-option-${index}`;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.selected));
            item.className = 'block w-full rounded-lg px-3 py-2.5 text-left text-sm text-[#f5f1fa] transition hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none aria-selected:text-[#c8ff45] disabled:opacity-40';
            item.textContent = option.textContent.trim();
            item.addEventListener('pointerdown', event => event.preventDefault());
            item.addEventListener('click', () => choose(option));
            optionsList.append(item);
        });
        if (!visibleOptions.length) {
            const empty = document.createElement('p');
            empty.className = 'px-3 py-2 text-xs text-[#a99abb]';
            empty.textContent = 'Nema rezultata.';
            optionsList.append(empty);
        }
    };
    const open = () => {
        if (select.disabled) return;
        openSelect?.close();
        openSelect = { menu, close };
        search.hidden = select.options.length <= 8;
        search.value = '';
        renderOptions();
        position();
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        if (!search.hidden) search.focus();
    };
    const onKeydown = (event) => {
        if (event.key === 'Escape') {
            close();
            trigger.focus();
            return;
        }
        if (event.key === 'Enter' && activeIndex >= 0 && !menu.hidden) {
            event.preventDefault();
            choose(visibleOptions[activeIndex]);
            return;
        }
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        event.preventDefault();
        if (menu.hidden) open();
        if (!visibleOptions.length) return;
        activeIndex = event.key === 'ArrowDown'
            ? (activeIndex + 1) % visibleOptions.length
            : (activeIndex - 1 + visibleOptions.length) % visibleOptions.length;
        highlight();
    };

    trigger.addEventListener('click', event => {
        event.preventDefault();
        if (menu.hidden) open();
        else close();
    });
    trigger.addEventListener('keydown', onKeydown);
    search.addEventListener('input', renderOptions);
    search.addEventListener('keydown', onKeydown);
    select.addEventListener('change', sync);
    select.addEventListener('invalid', event => {
        event.preventDefault();
        open();
        trigger.focus();
    });
    const observer = new MutationObserver(sync);
    observer.observe(select, { attributes: true, childList: true, subtree: true });
    select.closest('dialog')?.addEventListener('close', close);
    document.addEventListener('pointerdown', event => {
        if (!menu.hidden && !menu.contains(event.target) && !trigger.contains(event.target)) close();
    }, { signal });
    window.addEventListener('resize', () => { if (!menu.hidden) position(); }, { signal });
    window.addEventListener('scroll', event => {
        if (!menu.hidden && !menu.contains(event.target)) close();
    }, { capture: true, signal });
    select.addEventListener('operator-select-destroy', () => {
        close();
        listeners.abort();
        observer.disconnect();
        menu.remove();
    }, { once: true });
    sync();
};

export function initializeOperatorSelects(root) {
    root.querySelectorAll('select:not([multiple])').forEach((select) => {
        if (select.closest('#operator-shell')) initializeSelect(select);
    });
}
