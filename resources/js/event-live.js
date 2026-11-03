const events = [...document.querySelectorAll('[data-event-kickoff][data-event-status]')];

if (events.length) {
    const updateLiveIndicators = () => {
        const now = Date.now();

        events.forEach((event) => {
            const kickoff = Date.parse(event.dataset.eventKickoff);
            const isLive = event.dataset.eventStatus !== 'finished' && Number.isFinite(kickoff) && now >= kickoff;

            if (event.hasAttribute('data-event-live')) {
                event.dataset.eventLive = String(isLive);
            }

            event.querySelector('[data-event-live-label]')?.classList.toggle('hidden', !isLive);
            event.querySelector('[data-event-other-label]')?.classList.toggle('hidden', isLive);
        });
    };

    updateLiveIndicators();
    window.setInterval(updateLiveIndicators, 1000);
}
