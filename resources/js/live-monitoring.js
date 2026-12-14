import { attachHlsVideo, mediaPlayingDate } from './hls-video.js';

const formatTime = (seconds) => {
    if (!Number.isFinite(seconds) || seconds < 0) return '00:00';

    const total = Math.floor(seconds);
    const hours = Math.floor(total / 3600);
    const minutes = Math.floor((total % 3600) / 60);
    const remaining = total % 60;

    return hours > 0
        ? `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}`
        : `${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}`;
};

const monitorCards = [...document.querySelectorAll('[data-live-monitor-card]')];
const monitoring = document.querySelector('[data-live-monitoring]');
const previewClips = ['localhost', '127.0.0.1'].includes(window.location.hostname);
let incomingClips = [];
let selectedCard = null;
let heldSeekKey = null;
let seekTimer = null;

const stopHeldSeek = () => {
    window.clearInterval(seekTimer);
    seekTimer = null;
    heldSeekKey = null;
};

const runShortcut = (shortcut) => {
    const button = selectedCard?.querySelector(`[data-monitor-${shortcut}]`);
    if (button && !button.disabled) button.click();
};

const selectCard = (card) => {
    stopHeldSeek();
    selectedCard = card;

    monitorCards.forEach((monitorCard) => {
        const isSelected = monitorCard === card;
        const controls = monitorCard.querySelector('[data-monitor-controls]');

        controls.classList.toggle('hidden', !isSelected);
        controls.classList.toggle('flex', isSelected);
        monitorCard.classList.toggle('ring-2', isSelected);
        monitorCard.classList.toggle('ring-[#c8ff45]/80', isSelected);
        monitorCard.querySelector('[data-monitor-select]').setAttribute('aria-pressed', String(isSelected));
        if (!isSelected) monitorCard.querySelector('[data-monitor-video]').muted = true;
    });
};

document.addEventListener('keydown', async (event) => {
    if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
    if (event.target instanceof Element
        && event.target.closest('input, textarea, select, [contenteditable], [role="textbox"]')
        && !event.target.closest('[data-monitor-seek]')) return;

    const card = monitorCards.find((monitorCard) => monitorCard.dataset.monitorSlot === event.key);
    if (card) {
        event.preventDefault();
        if (document.fullscreenElement) {
            await document.exitFullscreen().catch(() => {});
        }
        selectCard(card);
        return;
    }

    if (!selectedCard) return;

    const shortcut = { ' ': 'play', a: 'back', d: 'forward', m: 'mute', x: 'point' }[event.key.toLowerCase()];
    if (!shortcut) return;

    event.preventDefault();
    if (shortcut === 'back' || shortcut === 'forward') {
        const key = event.key.toLowerCase();
        if (heldSeekKey === key) return;

        stopHeldSeek();
        heldSeekKey = key;
        runShortcut(shortcut);
        seekTimer = window.setInterval(() => {
            if (!selectedCard || document.hidden) {
                stopHeldSeek();
                return;
            }
            runShortcut(shortcut);
        }, 250);
        return;
    }

    if (shortcut === 'point') {
        if (!event.repeat) selectedCard.addPoint?.();
        return;
    }

    if (!event.repeat) runShortcut(shortcut);
});

document.addEventListener('keyup', (event) => {
    if (event.key.toLowerCase() === heldSeekKey) stopHeldSeek();
});
window.addEventListener('blur', stopHeldSeek);
document.addEventListener('visibilitychange', () => {
    if (document.hidden) stopHeldSeek();
});

monitorCards.forEach((card) => {
    const sourceUrl = card.dataset.monitorUrl;
    const frame = card.querySelector('[data-monitor-frame]');
    const video = card.querySelector('[data-monitor-video]');
    const placeholder = card.querySelector('[data-monitor-placeholder]');
    const status = card.querySelector('[data-monitor-status]');
    const backButton = card.querySelector('[data-monitor-back]');
    const playButton = card.querySelector('[data-monitor-play]');
    const forwardButton = card.querySelector('[data-monitor-forward]');
    const muteButton = card.querySelector('[data-monitor-mute]');
    const soundWaves = card.querySelector('[data-monitor-sound-waves]');
    const soundOff = card.querySelector('[data-monitor-sound-off]');
    const fullscreenButton = card.querySelector('[data-monitor-fullscreen]');
    const seek = card.querySelector('[data-monitor-seek]');
    const handle = card.querySelector('[data-monitor-handle]');
    const markers = card.querySelector('[data-monitor-markers]');
    const ticks = [...card.querySelectorAll('[data-monitor-tick]')];
    const markerElements = new Map();
    const pointStorageKey = `live-monitor-points:${card.dataset.streamId}`;
    let manualPoints = [];
    if (card.dataset.streamId) {
        try {
            const storedPoints = JSON.parse(window.localStorage.getItem(pointStorageKey) ?? '[]');
            if (Array.isArray(storedPoints)) {
                manualPoints = storedPoints.filter((point) => Number.isFinite(point.media) && (point.epoch === null || Number.isFinite(point.epoch)));
            }
        } catch {
            manualPoints = [];
        }
    }
    let shouldAutoplay = true;
    let hls = null;
    let timeAnchor = null;
    const isLiveSource = () => sourceUrl?.includes('/live-preview/')
        || hls?.levels?.some((level) => level.details?.live === true) === true
        || video.duration === Infinity;

    const showStatus = (message = '') => {
        status.textContent = message;
        status.hidden = !message;
    };

    const seekableRange = () => {
        if (video.seekable.length) {
            const last = video.seekable.length - 1;
            return { start: video.seekable.start(0), end: video.seekable.end(last) };
        }

        if (Number.isFinite(video.duration) && video.duration > 0) {
            return { start: 0, end: video.duration };
        }

        return null;
    };

    const updateMarkers = (range) => {
        const showPreview = previewClips && card.dataset.monitorSlot === '1';
        const activeMarkers = new Set();
        const addMarker = (key, position, title, isManual = false) => {
            let marker = markerElements.get(key);
            if (!marker) {
                marker = document.createElement('span');
                marker.className = `pointer-events-auto absolute top-0 h-5 w-1.5 -translate-x-1/2 cursor-help rounded-sm border border-[#21172d] ${isManual ? 'bg-blue-500' : 'bg-orange-400'}`;
                marker.dataset.markerKind = isManual ? 'point' : 'clip';
                markers.append(marker);
                markerElements.set(key, marker);
            }
            marker.style.left = `${Math.min(99, Math.max(1, position))}%`;
            marker.title = title;
            activeMarkers.add(key);
        };
        const removeOldMarkers = () => {
            markerElements.forEach((marker, key) => {
                if (activeMarkers.has(key)) return;
                marker.remove();
                markerElements.delete(key);
            });
        };
        const addPreviewMarker = () => {
            if (!showPreview) return;
            addMarker('preview', 42, 'Gol (primer)');
        };

        if (!range || !card.dataset.streamId || range.end <= range.start) {
            addPreviewMarker();
            removeOldMarkers();
            return;
        }

        const playingDate = mediaPlayingDate(video, hls);
        if (playingDate) timeAnchor = { media: video.currentTime, epoch: playingDate.getTime(), precise: true };
        if (!timeAnchor?.precise && isLiveSource()) {
            timeAnchor = { media: range.end, epoch: Date.now(), precise: false };
        }

        const labels = [];
        incomingClips.filter((clip) => String(clip.streamId) === card.dataset.streamId).forEach((clip) => {
            let start;
            let end;

            if (timeAnchor && Number.isFinite(clip.startEpoch)) {
                start = timeAnchor.media + (clip.startEpoch - timeAnchor.epoch) / 1000;
                end = timeAnchor.media + (clip.endEpoch - timeAnchor.epoch) / 1000;
            } else if (clip.sourceUrl === sourceUrl && Number.isFinite(clip.startSeconds)) {
                start = clip.startSeconds;
                end = Number.isFinite(clip.endSeconds) ? clip.endSeconds : start + 1;
            } else {
                return;
            }

            if (!Number.isFinite(start) || !Number.isFinite(end) || end < range.start || start > range.end) return;

            const left = Math.max(0, ((start - range.start) / (range.end - range.start)) * 100);
            addMarker(`clip-${clip.id}`, left, clip.title);
            labels.push(clip.title);
        });

        manualPoints.forEach((point) => {
            const mediaTime = isLiveSource() && point.epoch !== null && timeAnchor
                ? timeAnchor.media + (point.epoch - timeAnchor.epoch) / 1000 : point.media;
            if (!Number.isFinite(mediaTime) || mediaTime < range.start || mediaTime > range.end) return;

            const position = ((mediaTime - range.start) / (range.end - range.start)) * 100;
            addMarker(`point-${point.id}`, position, `Point ${formatTime(mediaTime)}`, true);
            labels.push('ručni point');
        });

        addPreviewMarker();
        removeOldMarkers();
        markers.setAttribute('aria-label', labels.length || showPreview ? `Klipovi: ${[...labels, ...(showPreview ? ['primer klipa'] : [])].join(', ')}` : 'Nema klipova u prikazanom delu streama');
    };

    const updateTimeline = () => {
        const range = seekableRange();
        const ready = Boolean(sourceUrl) && video.readyState >= HTMLMediaElement.HAVE_METADATA;
        const canSeek = ready && range && range.end - range.start > 1;

        seek.disabled = !canSeek;
        backButton.disabled = !canSeek;
        forwardButton.disabled = !canSeek;
        playButton.disabled = !ready;
        muteButton.disabled = !ready;
        fullscreenButton.disabled = !ready;
        playButton.setAttribute('aria-label', video.paused ? 'Pusti stream' : 'Pauziraj stream');
        playButton.textContent = video.paused ? 'Play' : 'Pauza';
        const soundEnabled = !video.muted && video.volume > 0;
        muteButton.setAttribute('aria-label', soundEnabled ? 'Isključi zvuk' : 'Uključi zvuk');
        muteButton.setAttribute('title', soundEnabled ? 'Isključi zvuk' : 'Uključi zvuk');
        muteButton.setAttribute('aria-pressed', String(soundEnabled));
        muteButton.classList.toggle('text-[#c8ff45]', soundEnabled);
        soundWaves.classList.toggle('hidden', !soundEnabled);
        soundOff.classList.toggle('hidden', soundEnabled);
        fullscreenButton.setAttribute('aria-label', document.fullscreenElement === frame ? 'Izađi iz celog ekrana' : 'Prikaži preko celog ekrana');

        if (!range) {
            seek.value = 0;
            seek.setAttribute('aria-valuetext', '00:00 od 00:00');
            handle.style.left = '1%';
            ticks.forEach((tick) => { tick.textContent = '00:00'; });
            updateMarkers(null);
            return;
        }

        const current = Math.min(range.end, Math.max(range.start, video.currentTime));
        seek.value = canSeek ? Math.round(((current - range.start) / (range.end - range.start)) * 1000) : 0;
        seek.setAttribute('aria-valuetext', `${formatTime(current)} od ${formatTime(range.end)}`);
        handle.style.left = `${Math.min(99, Math.max(1, Number(seek.value) / 10))}%`;
        ticks.forEach((tick, index) => {
            tick.textContent = formatTime(range.start + ((range.end - range.start) * index) / (ticks.length - 1));
        });
        updateMarkers(range);
    };

    const loadSource = async () => {
        if (!sourceUrl) return;

        placeholder.classList.add('hidden');
        video.dataset.hlsUrl = sourceUrl;
        video.hidden = false;
        video.muted = true;
        hls = await attachHlsVideo(video, showStatus);
        video.play().catch(() => {});
    };

    const seekTo = (seconds) => {
        const range = seekableRange();
        if (!range) return;
        video.currentTime = Math.min(range.end, Math.max(range.start, seconds));
        updateTimeline();
    };

    card.addPoint = () => {
        if (!card.dataset.streamId || video.readyState < HTMLMediaElement.HAVE_METADATA || !seekableRange()) return;

        const playingDate = isLiveSource() ? mediaPlayingDate(video, hls) : null;
        const epoch = isLiveSource() ? (playingDate?.getTime() ?? (timeAnchor
            ? timeAnchor.epoch + (video.currentTime - timeAnchor.media) * 1000 : null)) : null;
        manualPoints.push({ id: crypto.randomUUID(), media: video.currentTime, epoch });
        try {
            window.localStorage.setItem(pointStorageKey, JSON.stringify(manualPoints));
        } catch {
            // The point remains visible for this session if browser storage is unavailable.
        }
        updateTimeline();
    };

    card.querySelector('[data-monitor-select]').addEventListener('click', () => {
        selectCard(selectedCard === card ? null : card);
    });
    backButton.addEventListener('click', () => seekTo(video.currentTime - 5));
    forwardButton.addEventListener('click', () => seekTo(video.currentTime + 5));
    playButton.addEventListener('click', () => {
        if (video.paused) {
            shouldAutoplay = true;
            video.play().catch(() => showStatus('Pokretanje videa nije uspelo.'));
        } else {
            shouldAutoplay = false;
            video.pause();
        }
    });
    muteButton.addEventListener('click', () => {
        if (video.muted || video.volume === 0) {
            monitorCards.forEach((monitorCard) => {
                if (monitorCard !== card) monitorCard.querySelector('[data-monitor-video]').muted = true;
            });
            video.volume = 1;
            video.muted = false;
            shouldAutoplay = true;
            if (video.paused) video.play().catch(() => showStatus('Pokretanje zvuka nije uspelo.'));
        } else {
            video.muted = true;
        }
        updateTimeline();
    });
    fullscreenButton.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement === frame) {
                await document.exitFullscreen();
            } else {
                await frame.requestFullscreen();
            }
        } catch {
            showStatus('Prikaz preko celog ekrana nije dostupan.');
        }
    });
    document.addEventListener('fullscreenchange', updateTimeline);

    seek.addEventListener('input', () => {
        const range = seekableRange();
        if (range) seekTo(range.start + ((range.end - range.start) * Number(seek.value)) / 1000);
    });

    ['loadedmetadata', 'durationchange', 'progress', 'timeupdate', 'seeked', 'play', 'pause', 'volumechange'].forEach((eventName) => {
        video.addEventListener(eventName, updateTimeline);
    });
    video.addEventListener('canplay', () => {
        if (shouldAutoplay && video.paused) video.play().catch(() => {});
    });
    video.addEventListener('error', () => showStatus('Stream trenutno nije dostupan.'));

    updateTimeline();
    loadSource();
    card.refreshClipMarkers = updateTimeline;
});

if (monitoring && monitorCards.length) {
    let refreshing = false;
    const refreshClips = async () => {
        if (refreshing || document.hidden) return;
        refreshing = true;
        try {
            const response = await fetch(monitoring.dataset.clipsUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const data = await response.json();
            incomingClips = Array.isArray(data.clips) ? data.clips : [];
            monitorCards.forEach((card) => card.refreshClipMarkers());
        } catch {
            // Keep the last markers when the connection is interrupted.
        } finally {
            refreshing = false;
        }
    };

    refreshClips();
    window.setInterval(refreshClips, 5000);
    window.addEventListener('online', refreshClips);
    document.addEventListener('visibilitychange', refreshClips);
}
