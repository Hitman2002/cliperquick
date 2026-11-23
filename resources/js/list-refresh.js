export function initializeListRefresh({ selector, versionKey, refreshHeader, omitParams = [], initializeContent, destroyContent }) {
    let list = document.querySelector(selector);
    if (!list) return;

    let refreshing = false;
    let stopped = false;
    let request = null;
    const canRefresh = () => !stopped && !document.hidden && !document.querySelector('dialog[open]');

    const refresh = async () => {
        if (refreshing || !canRefresh()) return;

        refreshing = true;
        request = new AbortController();
        const timeout = window.setTimeout(() => request?.abort(), 10000);
        const url = new URL(window.location.href);
        omitParams.forEach((parameter) => url.searchParams.delete(parameter));

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html', [refreshHeader]: 'true' },
                cache: 'no-store',
                signal: request.signal,
            });
            if (!response.ok || response.redirected) return;

            const html = await response.text();
            if (!canRefresh()) return;

            const nextList = new DOMParser().parseFromString(html, 'text/html').querySelector(selector);
            if (!nextList || nextList.dataset[versionKey] === list.dataset[versionKey]) return;

            destroyContent(list);
            list.querySelectorAll('select').forEach((select) => select.dispatchEvent(new Event('operator-select-destroy')));
            list.replaceWith(nextList);
            list = nextList;
            initializeContent(list);
        } catch {
            // Keep the current list available and retry on the next poll.
        } finally {
            window.clearTimeout(timeout);
            request = null;
            refreshing = false;
        }
    };

    let timer = window.setInterval(refresh, 10000);
    document.addEventListener('visibilitychange', refresh);
    document.addEventListener('close', (event) => {
        if (event.target.matches('dialog')) refresh();
    }, true);
    window.addEventListener('pagehide', () => {
        stopped = true;
        window.clearInterval(timer);
        request?.abort();
    });
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        stopped = false;
        timer = window.setInterval(refresh, 10000);
        refresh();
    });
}
