export function initializeListRefresh({ selector, versionKey, refreshHeader, loadMoreSelector, refreshInterval = 10000, omitParams = [], initializeContent, destroyContent }) {
    let list = document.querySelector(selector);
    if (!list) return;

    let refreshing = false;
    let stopped = false;
    let request = null;
    const canRefresh = () => !stopped && !document.hidden && !document.querySelector('dialog[open]');
    const replaceList = (nextList) => {
        destroyContent(list);
        list.querySelectorAll('select').forEach((select) => select.dispatchEvent(new Event('operator-select-destroy')));
        list.replaceWith(nextList);
        list = nextList;
        initializeContent(list);
    };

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

            replaceList(nextList);
        } catch {
            // Keep the current list available and retry on the next poll.
        } finally {
            window.clearTimeout(timeout);
            request = null;
            refreshing = false;
        }
    };

    if (loadMoreSelector) {
        document.addEventListener('click', async (event) => {
            const link = event.target.closest(loadMoreSelector);
            if (!link || !list.contains(link) || refreshing) return;

            event.preventDefault();
            refreshing = true;
            link.setAttribute('aria-disabled', 'true');
            link.textContent = 'Učitavanje…';

            try {
                const response = await fetch(link.href, {
                    headers: { Accept: 'text/html', [refreshHeader]: 'true' },
                    cache: 'no-store',
                });
                if (!response.ok || response.redirected) throw new Error('Unable to load more results');

                const html = await response.text();
                const nextList = new DOMParser().parseFromString(html, 'text/html').querySelector(selector);
                if (!nextList) throw new Error('Missing results list');

                replaceList(nextList);
                window.history.replaceState(null, '', link.href);
            } catch {
                window.location.assign(link.href);
            } finally {
                refreshing = false;
            }
        });
    }

    let timer = window.setInterval(refresh, refreshInterval);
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
        timer = window.setInterval(refresh, refreshInterval);
        refresh();
    });
}
