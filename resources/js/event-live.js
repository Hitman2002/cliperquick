export function updateLiveIndicators(root = document) {
    const now = Date.now();

    root.querySelectorAll('[data-event-kickoff][data-event-status]').forEach((event) => {
        const kickoff = Date.parse(event.dataset.eventKickoff);
        const isLive = event.dataset.eventStatus !== 'finished' && Number.isFinite(kickoff) && now >= kickoff;

        if (event.hasAttribute('data-event-live')) {
            event.dataset.eventLive = String(isLive);
        }

        event.querySelector('[data-event-live-label]')?.classList.toggle('hidden', !isLive);
        event.querySelector('[data-event-other-label]')?.classList.toggle('hidden', isLive);
    });
}

if (document.querySelector('[data-events-list], [data-event-kickoff][data-event-status]')) {
    window.setInterval(updateLiveIndicators, 1000);
}
