const liveScore = document.querySelector('[data-event-live-score]');

if (liveScore) {
    let refreshing = false;

    const refreshScore = async () => {
        if (refreshing) return;

        refreshing = true;

        try {
            const response = await fetch(liveScore.dataset.url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
            });
            if (!response.ok) return;

            const score = await response.json();
            if (!Number.isSafeInteger(score.home) || !Number.isSafeInteger(score.away)) return;

            liveScore.textContent = `${score.home}:${score.away}`;
        } catch {
            // The next refresh retries after a temporary connection failure.
        } finally {
            refreshing = false;
        }
    };

    window.setInterval(() => {
        if (!document.hidden) void refreshScore();
    }, 5000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) void refreshScore();
    });
    window.addEventListener('online', () => void refreshScore());
}
