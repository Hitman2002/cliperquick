import { attachHlsVideo } from './hls-video.js';
import { afterVideoReady } from './media-ready.js';
import { initializeClipList } from './clip-list.js';
import { initializeEventList } from './event-list.js';
import './event-editor.js';
import { initializeEventForms } from './event-create.js';
import { updateLiveIndicators } from './event-live.js';
import './stream-list.js';
import { initializeOperatorSelects } from './operator-selects.js';
import { initializeStorageList } from './storage-box.js';
import './live-monitoring.js';
import './admin-live-monitoring.js';
import './admin-event-assignments.js';

const statusToast = document.querySelector('[data-status-toast]');
if (statusToast) {
    const dismissToast = () => {
        statusToast.classList.add('opacity-0', '-translate-y-2');
        window.setTimeout(() => statusToast.remove(), 300);
    };
    statusToast.querySelector('[data-status-toast-close]').addEventListener('click', dismissToast);
    window.setTimeout(dismissToast, 5000);
}

const togglePassword = document.querySelector('#toggle-password');

togglePassword?.addEventListener('click', () => {
    const password = document.querySelector('#password');
    const isHidden = password.type === 'password';

    password.type = isHidden ? 'text' : 'password';
    document.querySelector('#password-visible-icon')?.classList.toggle('hidden', isHidden);
    document.querySelector('#password-hidden-icon')?.classList.toggle('hidden', !isHidden);
    togglePassword.setAttribute('aria-label', isHidden ? 'Sakrij lozinku' : 'Prikaži lozinku');
    togglePassword.setAttribute('aria-pressed', String(isHidden));
});

const operatorShell = document.querySelector('#operator-shell');
const sidebarToggle = document.querySelector('#sidebar-toggle');

if (operatorShell && sidebarToggle) {
    const setCollapsed = (collapsed) => {
        operatorShell.classList.toggle('is-collapsed', collapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        sidebarToggle.setAttribute('aria-label', collapsed ? 'Proširi meni' : 'Skupi meni');
        sidebarToggle.title = collapsed ? 'Proširi meni' : 'Skupi meni';
    };

    try {
        setCollapsed(localStorage.getItem('kliper-sidebar-collapsed') === 'true');
    } catch {
        setCollapsed(false);
    }

    sidebarToggle.addEventListener('click', () => {
        const collapsed = !operatorShell.classList.contains('is-collapsed');
        setCollapsed(collapsed);

        try {
            localStorage.setItem('kliper-sidebar-collapsed', String(collapsed));
        } catch {
            // The menu still works when browser storage is unavailable.
        }
    });
}

const profileWrap = document.querySelector('#sidebar-profile-wrap');
const profileToggle = document.querySelector('#sidebar-profile-toggle');
const profileMenu = document.querySelector('#sidebar-profile-menu');

if (profileWrap && profileToggle && profileMenu) {
    const setProfileMenuOpen = (open) => {
        profileMenu.classList.toggle('hidden', !open);
        profileToggle.setAttribute('aria-expanded', String(open));
    };

    profileToggle.addEventListener('click', () => {
        setProfileMenuOpen(profileMenu.classList.contains('hidden'));
    });

    document.addEventListener('pointerdown', (event) => {
        if (!profileWrap.contains(event.target)) setProfileMenuOpen(false);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !profileMenu.classList.contains('hidden')) {
            setProfileMenuOpen(false);
            profileToggle.focus();
        }
    });

    sidebarToggle?.addEventListener('click', () => setProfileMenuOpen(false));
}

const prepareDialog = (dialog) => {
    initializeEventForms(dialog, true);
    initializeOperatorSelects(dialog, true);
};

const initializeModalTrigger = (trigger) => {
    trigger.addEventListener('click', async () => {
        let dialog = document.getElementById(trigger.dataset.openModal);
        if (!dialog && trigger.dataset.eventEditUrl) {
            trigger.disabled = true;
            try {
                const response = await fetch(trigger.dataset.eventEditUrl, { headers: { Accept: 'text/html' } });
                if (!response.ok || response.redirected) throw new Error('Unable to load event form');

                const html = await response.text();
                dialog = new DOMParser().parseFromString(html, 'text/html').querySelector('dialog');
                if (!dialog || dialog.id !== trigger.dataset.openModal || !trigger.isConnected) throw new Error('Missing event form');

                trigger.closest('[data-events-list]').append(dialog);
                initializeDialog(dialog);
            } catch {
                trigger.textContent = 'Pokušaj ponovo';
                return;
            } finally {
                trigger.disabled = false;
            }
        }

        if (dialog) prepareDialog(dialog);
        const parentDialog = trigger.closest('dialog');
        if (parentDialog && parentDialog !== dialog) parentDialog.close();
        dialog?.showModal();
        dialog?.dispatchEvent(new Event('clip-modal-open'));
    });
};

const initializeDialog = (dialog) => {
    dialog.querySelectorAll('[data-close-modal]').forEach((closeButton) => {
        closeButton.addEventListener('click', () => dialog.close());
    });

    // Clicking the backdrop (the dialog element itself, outside its content) closes it.
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) {
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        dialog.querySelector('video')?.pause();
        const url = new URL(window.location.href);
        if (url.searchParams.get('clip') === dialog.id.match(/^clip-(\d+)-modal$/)?.[1]) {
            url.searchParams.delete('clip');
            window.history.replaceState(null, '', url);
        }
    });

    if (dialog.hasAttribute('data-auto-open')) {
        prepareDialog(dialog);
        dialog.showModal();
    }
};

const initializeClipEditor = (clipEditor) => {
    const video = clipEditor.querySelector('[data-editor-video]');
    const muteButton = clipEditor.querySelector('[data-clip-mute]');
    const volumeInput = clipEditor.querySelector('[data-clip-volume]');
    const thumbnailCanvas = clipEditor.querySelector('[data-thumbnail-canvas]');
    const thumbnailContext = thumbnailCanvas?.getContext('2d');
    const thumbnailFallback = clipEditor.querySelector('[data-thumbnail-fallback]');
    const teamSelect = clipEditor.querySelector('[data-team-select]');
    const playerInput = clipEditor.querySelector('[data-player-input]');
    const playerOptions = clipEditor.querySelector('[data-player-options]');
    const playerCombobox = clipEditor.querySelector('[data-player-combobox]');
    const playerStatus = clipEditor.querySelector('[data-player-status]');
    const tagsPanel = clipEditor.querySelector('[data-tags-url]');
    const tagsList = clipEditor.querySelector('[data-tags-list]');
    const tagsStatus = clipEditor.querySelector('[data-tags-status]');
    const ratingStars = clipEditor.querySelector('[data-rating-stars]');
    const ratingCount = clipEditor.querySelector('[data-rating-count]');
    const scrubber = clipEditor.querySelector('[data-scrubber]');
    const timeline = clipEditor.querySelector('[data-timeline]');
    const trimHandles = [...clipEditor.querySelectorAll('[data-trim-handle]')];
    const inInput = clipEditor.querySelector('[data-cut-in]');
    const outInput = clipEditor.querySelector('[data-cut-out]');
    const pivotInput = clipEditor.querySelector('[data-pivot-input]');
    const pivotMarker = clipEditor.querySelector('[data-pivot-marker]');
    const clipDurationInput = clipEditor.querySelector('[data-clip-duration]');
    const selection = clipEditor.querySelector('[data-selection]');
    const playhead = clipEditor.querySelector('[data-playhead]');
    const timeScale = clipEditor.querySelector('[data-time-scale]');
    const timelineTicks = clipEditor.querySelector('[data-timeline-ticks]');
    const contextStatus = clipEditor.querySelector('[data-context-status]');
    const formatTime = (seconds) => {
        const value = Math.max(0, Math.floor(Number(seconds) || 0));
        return String(Math.floor(value / 60)).padStart(2, '0') + ':' + String(value % 60).padStart(2, '0');
    };
    const setText = (selector, value) => { clipEditor.querySelector(selector).textContent = value; };
    const hasSource = () => clipEditor.dataset.hasSource === '1';
    let pivotMediaTime = pivotInput.value === '' ? null : (hasSource() ? Number(inInput.value) : 0) + Number(pivotInput.value) / 1000;
    const pivotInsideCut = () => pivotMediaTime === null || !hasSource()
        || (pivotMediaTime >= Number(inInput.value) && pivotMediaTime <= Number(outInput.value));
    const duration = () => Number.isFinite(video.duration)
        ? video.duration
        : video.seekable.length ? video.seekable.end(video.seekable.length - 1) : 0;
    let thumbnailTarget = null;
    let thumbnailSuppressed = false;
    let thumbnailDelayTimer = null;
    const updateThumbnail = () => {
        if (thumbnailSuppressed || !thumbnailContext || video.readyState < 2 || !video.videoWidth) return;
        const target = video.currentTime;
        if (thumbnailTarget !== null && Math.abs(target - thumbnailTarget) < 0.5) return;
        try {
            if (thumbnailCanvas.width !== 320) thumbnailCanvas.width = 320;
            const height = Math.round(320 * video.videoHeight / video.videoWidth);
            if (thumbnailCanvas.height !== height) thumbnailCanvas.height = height;
            thumbnailContext.drawImage(video, 0, 0, thumbnailCanvas.width, thumbnailCanvas.height);
            thumbnailTarget = target;
            thumbnailCanvas.classList.remove('hidden');
            thumbnailFallback.classList.add('hidden');
        } catch {
            // Keep the graphic fallback when this video cannot be seeked.
        }
    };
    video.addEventListener('loadeddata', updateThumbnail);
    video.addEventListener('seeked', updateThumbnail);
    const selectedRating = () => Number(ratingStars.querySelector('input[name="rating"]:checked')?.value || 0);
    const paintRating = (value) => {
        ratingStars.querySelectorAll('[data-rating-star]').forEach((star) => {
            star.classList.toggle('text-[#c8ff45]', Number(star.dataset.ratingStar) <= value);
            star.classList.toggle('text-[#756584]', Number(star.dataset.ratingStar) > value);
        });
        ratingCount.textContent = `${value}/10`;
    };
    ratingStars.querySelectorAll('input[name="rating"]').forEach((input) => {
        input.addEventListener('change', () => paintRating(selectedRating()));
    });
    ratingStars.querySelectorAll('[data-rating-star]').forEach((star) => {
        star.addEventListener('pointerenter', () => paintRating(Number(star.dataset.ratingStar)));
    });
    ratingStars.addEventListener('pointerleave', () => paintRating(selectedRating()));
    let playerRequest;
    let tagsRequest;
    let playerNames = [];
    let activePlayerIndex = -1;

    const clearTags = () => {
        tagsRequest?.abort();
        tagsList.replaceChildren();
        tagsStatus.textContent = '';
    };

    const loadTags = async (preserveSaved = false) => {
        tagsRequest?.abort();
        if (!preserveSaved) tagsList.replaceChildren();
        const team = teamSelect.value;
        if (!team) {
            tagsStatus.textContent = '';
            return;
        }

        const request = new AbortController();
        tagsRequest = request;
        tagsStatus.textContent = 'Učitavanje tagova…';

        try {
            const url = new URL(tagsPanel.dataset.tagsUrl, window.location.origin);
            url.searchParams.set('team', team);
            const player = playerInput.value.trim();
            if (player) url.searchParams.set('player', player);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Tags unavailable');

            const payload = await response.json();
            if (request.signal.aborted) return;
            tagsList.replaceChildren();
            (Array.isArray(payload.groups) ? payload.groups : []).forEach((group) => {
                if (typeof group.label !== 'string' || !Array.isArray(group.tags)) return;
                const section = document.createElement('section');
                section.dataset.tagGroup = group.key;
                section.setAttribute('aria-label', group.label);
                const heading = document.createElement('h4');
                heading.className = 'mb-1.5 text-[10px] font-bold uppercase tracking-wide text-[#a99abb]';
                heading.textContent = group.label;
                const details = document.createElement('dl');
                details.className = 'grid grid-cols-2 gap-1.5';
                group.tags.forEach((tag) => {
                    if (typeof tag.label !== 'string' || typeof tag.value !== 'string') return;
                    const item = document.createElement('div');
                    item.className = 'min-w-0 rounded-lg bg-[#302244] px-2 py-1.5 text-[11px]';
                    const label = document.createElement('dt');
                    label.className = 'text-[#b9abca]';
                    label.textContent = tag.label;
                    const value = document.createElement('dd');
                    value.className = 'mt-0.5 break-words font-semibold text-[#eee5f5]';
                    value.textContent = tag.value;
                    item.append(label, value);
                    details.append(item);
                });
                if (!details.childElementCount) return;
                section.append(heading, details);
                tagsList.append(section);
            });
            tagsStatus.textContent = tagsList.childElementCount ? '' : 'Nema dostupnih tagova.';
        } catch (error) {
            if (error.name === 'AbortError') return;
            tagsStatus.textContent = preserveSaved && tagsList.childElementCount
                ? 'Prikazani su dostupni podaci iz klipa; detalji trenutno nisu dostupni.'
                : 'Dodatni podaci trenutno nisu dostupni.';
        }
    };

    const closePlayerOptions = () => {
        playerOptions.hidden = true;
        playerInput.setAttribute('aria-expanded', 'false');
        playerInput.removeAttribute('aria-activedescendant');
        activePlayerIndex = -1;
    };

    const filteredPlayers = () => {
        const query = playerInput.value.trim().toLocaleLowerCase();
        return playerNames.filter((name) => name.toLocaleLowerCase().includes(query));
    };
    const isSavedSelection = (player) => player === (playerInput.dataset.savedPlayer || '').trim()
        && teamSelect.value === (playerInput.dataset.savedTeam || '');

    const choosePlayer = (name) => {
        playerInput.value = name;
        playerInput.setCustomValidity('');
        playerStatus.textContent = '';
        closePlayerOptions();
        playerInput.focus();
        loadTags();
    };

    const renderPlayerOptions = () => {
        playerOptions.replaceChildren();
        activePlayerIndex = -1;
        playerInput.removeAttribute('aria-activedescendant');
        const matches = filteredPlayers();
        if (!matches.length || document.activeElement !== playerInput) {
            closePlayerOptions();
            playerStatus.textContent = playerNames.length && playerInput.value.trim() && !matches.length
                ? 'Nema igrača za ovu pretragu.'
                : playerNames.length ? '' : playerStatus.textContent;
            return;
        }

        matches.forEach((name, index) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.id = `${playerOptions.id}-option-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'block w-full px-3 py-2 text-left text-sm font-medium text-white hover:bg-[#3b2a52] focus:bg-[#3b2a52] focus:outline-none';
            option.textContent = name;
            option.addEventListener('mousedown', (event) => event.preventDefault());
            option.addEventListener('click', () => choosePlayer(name));
            playerOptions.append(option);
        });
        playerOptions.hidden = false;
        playerInput.setAttribute('aria-expanded', 'true');
        playerStatus.textContent = '';
    };

    const loadPlayers = async (keepSelection = false) => {
        playerRequest?.abort();
        const team = teamSelect.value;
        const selected = keepSelection ? playerInput.value : '';
        playerInput.value = selected;
        playerInput.disabled = !team;
        playerInput.setCustomValidity('');
        playerNames = [];
        if (!keepSelection) clearTags();
        closePlayerOptions();
        playerStatus.textContent = '';
        if (!team) return;

        const request = new AbortController();
        playerRequest = request;
        playerStatus.textContent = 'Učitavanje igrača…';

        try {
            const url = new URL(playerInput.dataset.playersUrl, window.location.origin);
            url.searchParams.set('team', team);
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Players unavailable');

            const payload = await response.json();
            playerNames = Array.isArray(payload.players) ? payload.players.filter((name) => typeof name === 'string') : [];
            playerStatus.textContent = selected && !playerNames.includes(selected)
                ? (isSavedSelection(selected)
                    ? 'Sačuvani igrač je zadržan.'
                    : 'Igrač nije na spisku izabranog tima. Izaberite igrača pre čuvanja.')
                : (playerNames.length ? '' : 'Nema dostupnih igrača za ovaj tim.');
            if (document.activeElement === playerInput) renderPlayerOptions();
            loadTags(keepSelection && selected === playerInput.value && tagsList.childElementCount > 0);
        } catch (error) {
            if (error.name === 'AbortError') return;
            playerStatus.textContent = 'Spisak igrača trenutno nije dostupan.';
            tagsStatus.textContent = tagsList.childElementCount
                ? 'Prikazani su dostupni podaci iz klipa; detalji trenutno nisu dostupni.'
                : 'Dodatni podaci trenutno nisu dostupni.';
        }
    };

    playerInput.addEventListener('focus', () => {
        if (!playerRequest) loadPlayers(true);
        renderPlayerOptions();
    });
    playerInput.addEventListener('input', () => {
        playerInput.setCustomValidity('');
        clearTags();
        renderPlayerOptions();
        if (playerNames.includes(playerInput.value.trim())) loadTags();
    });
    playerInput.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closePlayerOptions();
            return;
        }
        if (event.key === 'Enter' && !playerOptions.hidden && activePlayerIndex >= 0) {
            event.preventDefault();
            choosePlayer(filteredPlayers()[activePlayerIndex]);
            return;
        }
        if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        if (playerOptions.hidden) renderPlayerOptions();
        const options = [...playerOptions.querySelectorAll('[role="option"]')];
        if (!options.length) return;
        activePlayerIndex = event.key === 'ArrowDown'
            ? (activePlayerIndex + 1) % options.length
            : (activePlayerIndex - 1 + options.length) % options.length;
        options.forEach((option, index) => option.setAttribute('aria-selected', String(index === activePlayerIndex)));
        playerInput.setAttribute('aria-activedescendant', options[activePlayerIndex].id);
        options[activePlayerIndex].scrollIntoView({ block: 'nearest' });
    });
    const closePlayerOptionsOutside = (event) => {
        if (!playerCombobox.contains(event.target)) closePlayerOptions();
    };
    document.addEventListener('pointerdown', closePlayerOptionsOutside);
    clipEditor.querySelector('[data-clip-form]').addEventListener('submit', (event) => {
        if (event.submitter?.value === 'approve' && clipEditor.dataset.proxyReady !== '1') {
            event.preventDefault();
            contextStatus.textContent = 'Sačekajte da se pripremi proxy snimak.';
            return;
        }
        if (!pivotInsideCut()) {
            event.preventDefault();
            clipEditor.querySelector('[data-pivot-label]').textContent = 'van reza';
            clipEditor.querySelector('[data-mark-pivot]').focus();
            return;
        }
        const player = playerInput.value.trim();
        if (player && playerNames.length && !playerNames.includes(player) && !isSavedSelection(player)) {
            event.preventDefault();
            playerInput.setCustomValidity('Izaberite igrača iz ponuđenog spiska.');
            playerInput.reportValidity();
            return;
        }
        if (event.submitter?.value === 'approve') {
            const offset = Number(clipEditor.dataset.cutOffset) || 0;
            inInput.value = String(Math.round(Number(inInput.value) + offset));
            outInput.value = String(Math.round(Number(outInput.value) + offset));
        }
    });

    teamSelect.addEventListener('change', () => loadPlayers());
    let hlsInstance = null;
    let playbackSession = null;
    let mp4Source = video.getAttribute('src');
    let contextLoading = false;
    let contextAttempts = 0;
    let contextTimer = null;
    const loadContext = async () => {
        if (!clipEditor.dataset.contextUrl || clipEditor.dataset.proxyReady === '1' || contextLoading) return;
        contextLoading = true;
        const session = playbackSession;
        contextAttempts += 1;
        contextStatus.textContent = 'Priprema dodatnog snimka…';
        try {
            const response = await fetch(clipEditor.dataset.contextUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': clipEditor.dataset.csrf },
                signal: session?.signal,
            });
            if (!response.ok) {
                const error = new Error('Context unavailable');
                error.retryable = (await response.json().catch(() => ({}))).retryable === true;
                throw error;
            }
            const context = await response.json();
            if (session !== playbackSession || session?.signal.aborted || !clipEditor.closest('dialog')?.open) return;
            video.pause();
            if (hlsInstance) { hlsInstance.destroy(); hlsInstance = null; }
            delete video.dataset.hlsUrl;
            video.removeAttribute('src');
            if (context.format === 'hls') {
                video.dataset.hlsUrl = context.url;
                const instance = await attachHlsVideo(video, () => {}, { signal: session?.signal });
                if (session !== playbackSession) { instance?.destroy(); return; }
                hlsInstance = instance;
            } else {
                mp4Source = context.url;
                video.src = context.url;
                video.load();
            }
            video.classList.remove('hidden');
            clipEditor.querySelector('[data-no-video]')?.classList.add('hidden');
            clipEditor.querySelector('[data-no-video-message]')?.classList.add('hidden');
            inInput.value = String(context.cutIn);
            outInput.value = String(context.cutOut);
            clipEditor.dataset.cutOffset = String(context.cutOffset);
            clipEditor.dataset.proxyReady = '1';
            pivotMediaTime = pivotInput.value === '' ? null : Number(context.cutIn) + Number(pivotInput.value) / 1000;
            clipEditor.dataset.hasSource = '1';
            clipEditor.dataset.contextReady = '1';
            contextStatus.textContent = '';
            thumbnailTarget = null;
            render();
        } catch (error) {
            if (error.name === 'AbortError' || session !== playbackSession) return;
            if (error.retryable && contextAttempts < 8 && clipEditor.closest('dialog')?.open) {
                contextStatus.textContent = 'Čeka se završetak snimka posle klipa…';
                contextTimer = window.setTimeout(loadContext, 5000);
            } else {
                contextStatus.textContent = 'Proxy snimak nije dostupan za ovaj klip.';
            }
        } finally {
            contextLoading = false;
        }
    };
    const loadClip = async () => {
        playbackSession?.abort();
        const session = new AbortController();
        playbackSession = session;
        video.preload = 'auto';
        if (!video.dataset.hlsUrl && !mp4Source) {
            loadPlayers(true);
            loadContext();
            return;
        }
        afterVideoReady(video, () => {
            if (!playerRequest) loadPlayers(true);
            loadContext();
        }, { signal: session.signal });
        if (video.dataset.hlsUrl && !hlsInstance) {
            const instance = await attachHlsVideo(video, (message) => { contextStatus.textContent = message; }, { signal: session.signal });
            if (session !== playbackSession) { instance?.destroy(); return; }
            hlsInstance = instance;
        }
        if (!video.dataset.hlsUrl && mp4Source) {
            video.src = mp4Source;
            video.load();
        }
    };
    clipEditor.closest('dialog')?.addEventListener('clip-modal-open', loadClip);
    clipEditor.closest('dialog')?.addEventListener('close', () => {
        if (contextTimer) window.clearTimeout(contextTimer);
        contextTimer = null;
        contextAttempts = 0;
        playbackSession?.abort();
        playerRequest?.abort();
        playerRequest = null;
        tagsRequest?.abort();
        hlsInstance = null;
        video.preload = 'none';
        video.removeAttribute('src');
        video.load();
    });
    if (clipEditor.closest('dialog')?.open) loadClip();

    let renderedScale = '';
    const renderTimeScale = (start, end) => {
        const width = timeScale.clientWidth;
        const intervals = Math.max(1, Math.min(10, Math.floor(width / 85)));
        const scaleKey = `${start}:${end}:${intervals}`;
        if (renderedScale === scaleKey) return;
        renderedScale = scaleKey;
        timeScale.replaceChildren();
        timelineTicks.replaceChildren();

        for (let index = 0; index <= intervals; index++) {
            const position = index / intervals * 100;
            const label = document.createElement('span');
            label.className = 'absolute top-0 whitespace-nowrap';
            label.style.left = `${position}%`;
            label.style.transform = index === 0 ? 'none' : index === intervals ? 'translateX(-100%)' : 'translateX(-50%)';
            label.textContent = formatTime(start + (end - start) * index / intervals);
            timeScale.append(label);

            const tick = document.createElement('span');
            tick.className = 'absolute inset-y-0 border-l border-white/15';
            tick.style.left = `${position}%`;
            timelineTicks.append(tick);
        }
    };

    let frozenWindow = null;
    const timelineWindow = () => {
        if (frozenWindow) return frozenWindow;
        const total = duration();
        const cutIn = Number(inInput.value) || 0;
        const cutOut = Number(outInput.value) || 0;
        const availableStart = video.seekable.length ? video.seekable.start(0) : 0;
        if (clipEditor.dataset.contextReady === '1') {
            const before = Number(clipEditor.dataset.contextBefore);
            const after = Number(clipEditor.dataset.contextAfter);
            return [Math.max(availableStart, cutIn - before), Math.min(total || cutOut + after, cutOut + after)];
        }
        if (hasSource()) return [Math.max(availableStart, cutIn - 30), Math.min(total || cutOut + 30, cutOut + 30)];
        return [0, total];
    };
    const render = () => {
        const total = duration();
        const cutIn = Number(inInput.value) || 0;
        const cutOut = Number(outInput.value) || 0;
        updateThumbnail();
        if (hasSource() && cutOut > cutIn) clipDurationInput.value = String(cutOut - cutIn);
        if (!hasSource()) clipDurationInput.value = clipEditor.dataset.clipDuration;
        const [windowStart, windowEnd] = timelineWindow();
        const span = Math.max(1, windowEnd - windowStart);
        renderTimeScale(windowStart, windowEnd);
        const percent = (time) => Math.max(0, Math.min(100, (time - windowStart) / span * 100));
        selection.style.left = hasSource() ? percent(cutIn) + '%' : '0%';
        selection.style.width = hasSource() ? Math.max(0, percent(cutOut) - percent(cutIn)) + '%' : '100%';
        playhead.style.left = percent(video.currentTime || 0) + '%';
        pivotMarker.hidden = pivotMediaTime === null || pivotMediaTime < windowStart || pivotMediaTime > windowEnd;
        if (!pivotMarker.hidden) pivotMarker.style.left = percent(pivotMediaTime) + '%';
        if (pivotMediaTime !== null) {
            pivotInput.value = pivotInsideCut() ? String(Math.round((pivotMediaTime - (hasSource() ? cutIn : 0)) * 1000)) : '';
        }
        setText('[data-pivot-label]', pivotMediaTime === null ? '--:--' : (pivotInsideCut() ? formatTime(pivotMediaTime - (hasSource() ? cutIn : 0)) : 'van reza'));
        trimHandles.forEach((handle) => {
            const isStart = handle.dataset.trimHandle === 'in';
            const value = isStart ? cutIn : cutOut;
            handle.style.left = percent(value) + '%';
            handle.disabled = !hasSource() || !total;
            handle.setAttribute('aria-valuemin', String(isStart ? Math.ceil(windowStart) : cutIn + 1));
            handle.setAttribute('aria-valuemax', String(isStart ? cutOut - 1 : Math.floor(windowEnd)));
            handle.setAttribute('aria-valuenow', String(value));
            handle.setAttribute('aria-valuetext', formatTime(value));
        });
        scrubber.min = String(windowStart);
        scrubber.max = String(Math.max(windowStart + 1, windowEnd));
        scrubber.value = String(Math.max(windowStart, Math.min(windowEnd, video.currentTime || 0)));
        setText('[data-current-time]', formatTime(video.currentTime));
        setText('[data-total-time]', formatTime(total));
        setText('[data-in-label]', hasSource() ? formatTime(cutIn) : '--:--');
        setText('[data-out-label]', hasSource() ? formatTime(cutOut) : '--:--');
        setText('[data-play-label]', video.paused ? 'Pusti' : 'Pauziraj');
        clipEditor.querySelectorAll('[data-mark-in], [data-mark-out]').forEach((button) => { button.disabled = !hasSource() || !total; });
        clipEditor.querySelectorAll('[data-play-toggle], [data-step]').forEach((button) => { button.disabled = !total; });
        clipEditor.querySelector('[data-mark-pivot]').disabled = !total;
        scrubber.disabled = !total;
    };

    const resizeObserver = new ResizeObserver(render);
    resizeObserver.observe(timeScale);

    video.addEventListener('loadedmetadata', () => {
        if (hasSource()) {
            const total = Math.floor(duration());
            if (!video.dataset.hlsUrl) {
                if (!outInput.value || Number(outInput.value) > total) outInput.value = String(total);
                if (!inInput.value || Number(inInput.value) >= Number(outInput.value)) inInput.value = String(Math.max(0, Number(outInput.value) - 1));
            }
        }
        if (video.dataset.hlsUrl && video.seekable.length) {
            const earliest = video.seekable.start(0);
            const latest = video.seekable.end(video.seekable.length - 1);
            if (Number(inInput.value) >= earliest && Number(inInput.value) <= latest) {
                video.currentTime = Number(inInput.value);
            }
        }
        if (clipEditor.dataset.contextReady === '1' && Number(inInput.value) < duration()) {
            video.currentTime = Number(inInput.value);
        }
        if (clipEditor.dataset.directMp4Cut === '1' && Number(inInput.value) < duration()) {
            video.currentTime = Number(inInput.value);
        }
        render();
    });
    video.addEventListener('timeupdate', render);
    video.addEventListener('timeupdate', () => {
        if (clipEditor.dataset.directMp4Cut === '1' && !video.paused && outInput.value !== '' && video.currentTime >= Number(outInput.value)) {
            video.pause();
        }
    });
    video.addEventListener('play', render);
    video.addEventListener('pause', render);
    scrubber.addEventListener('input', () => { video.currentTime = Number(scrubber.value); render(); });
    let pendingPreviewTime = null;
    let previewSeekTimer = null;
    let lastPreviewSeek = 0;
    const flushPreview = (force = false) => {
        if (pendingPreviewTime === null || (video.seeking && !force)) return;
        const wait = 140 - (performance.now() - lastPreviewSeek);
        if (wait > 0 && !force) {
            if (!previewSeekTimer) previewSeekTimer = window.setTimeout(() => {
                previewSeekTimer = null;
                flushPreview();
            }, wait);
            return;
        }
        if (previewSeekTimer) window.clearTimeout(previewSeekTimer);
        previewSeekTimer = null;
        const target = pendingPreviewTime;
        pendingPreviewTime = null;
        lastPreviewSeek = performance.now();
        video.currentTime = target;
    };
    video.addEventListener('seeked', () => flushPreview());
    const setTrimPoint = (edge, value, duringDrag = false) => {
        const total = duration();
        const [windowStart, windowEnd] = timelineWindow();
        const rounded = Math.round(value);
        const next = edge === 'in'
            ? Math.max(Math.ceil(windowStart), Math.min(rounded, Number(outInput.value) - 1))
            : Math.min(Math.floor(Math.min(windowEnd, total)), Math.max(rounded, Number(inInput.value) + 1));
        if (!Number.isFinite(next)) return;
        (edge === 'in' ? inInput : outInput).value = String(next);
        pendingPreviewTime = Math.max(0, Math.min(total - 0.05, next));
        flushPreview(!duringDrag);
        render();
    };
    trimHandles.forEach((handle) => {
        const edge = handle.dataset.trimHandle;
        let dragging = false;
        let dragOffset = 0;
        const moveToPointer = (event) => {
            const [start, end] = timelineWindow();
            const rect = timeline.getBoundingClientRect();
            const ratio = Math.max(0, Math.min(1, (event.clientX - dragOffset - rect.left) / rect.width));
            setTrimPoint(edge, start + ratio * (end - start), true);
        };
        handle.addEventListener('pointerdown', (event) => {
            if (handle.disabled) return;
            event.preventDefault();
            video.pause();
            if (thumbnailDelayTimer) window.clearTimeout(thumbnailDelayTimer);
            thumbnailDelayTimer = null;
            thumbnailSuppressed = true;
            frozenWindow = timelineWindow();
            dragging = true;
            const rect = timeline.getBoundingClientRect();
            const current = Number(edge === 'in' ? inInput.value : outInput.value);
            dragOffset = event.clientX - (rect.left + (current - frozenWindow[0]) / Math.max(1, frozenWindow[1] - frozenWindow[0]) * rect.width);
            handle.setPointerCapture(event.pointerId);
        });
        handle.addEventListener('pointermove', (event) => {
            if (dragging) moveToPointer(event);
        });
        const finishDrag = () => {
            if (!dragging) return;
            dragging = false;
            const finalTime = Number(edge === 'in' ? inInput.value : outInput.value);
            pendingPreviewTime = Math.max(0, Math.min(duration() - 0.05, finalTime));
            flushPreview(true);
            frozenWindow = null;
            render();
            thumbnailDelayTimer = window.setTimeout(() => {
                thumbnailDelayTimer = null;
                thumbnailSuppressed = false;
                updateThumbnail();
            }, 180);
        };
        handle.addEventListener('pointerup', finishDrag);
        handle.addEventListener('pointercancel', finishDrag);
        handle.addEventListener('keydown', (event) => {
            const step = event.shiftKey ? 5 : 1;
            const current = Number(edge === 'in' ? inInput.value : outInput.value);
            let next;
            if (event.key === 'ArrowLeft') next = current - step;
            else if (event.key === 'ArrowRight') next = current + step;
            else if (event.key === 'Home') next = timelineWindow()[0];
            else if (event.key === 'End') next = timelineWindow()[1];
            else return;
            event.preventDefault();
            video.pause();
            setTrimPoint(edge, next);
        });
    });
    clipEditor.closest('dialog')?.addEventListener('close', () => {
        if (previewSeekTimer) window.clearTimeout(previewSeekTimer);
        if (thumbnailDelayTimer) window.clearTimeout(thumbnailDelayTimer);
        previewSeekTimer = null;
        thumbnailDelayTimer = null;
        pendingPreviewTime = null;
        thumbnailSuppressed = false;
    });
    let lastAudibleVolume = 0.3;
    video.controls = false;
    video.volume = lastAudibleVolume;
    video.muted = false;
    const updateVolumeControls = () => {
        if (video.volume > 0) lastAudibleVolume = video.volume;
        const audible = !video.muted && video.volume > 0;
        muteButton.setAttribute('aria-label', audible ? 'Isključi zvuk' : 'Uključi zvuk');
        muteButton.setAttribute('aria-pressed', String(!audible));
        muteButton.title = audible ? 'Isključi zvuk' : 'Uključi zvuk';
        muteButton.querySelector('[data-volume-wave]').classList.toggle('hidden', !audible);
        muteButton.querySelector('[data-volume-slash]').classList.toggle('hidden', audible);
        volumeInput.value = String(Math.round(video.volume * 100));
    };
    muteButton.addEventListener('click', () => {
        if (video.muted || video.volume === 0) {
            if (video.volume === 0) video.volume = lastAudibleVolume;
            video.muted = false;
        } else {
            video.muted = true;
        }
        updateVolumeControls();
    });
    volumeInput.addEventListener('input', () => {
        video.volume = Number(volumeInput.value) / 100;
        video.muted = video.volume === 0;
        updateVolumeControls();
    });
    video.addEventListener('volumechange', updateVolumeControls);
    updateVolumeControls();
    clipEditor.querySelector('[data-play-toggle]').addEventListener('click', () => {
        if (video.paused) video.play(); else video.pause();
    });
    clipEditor.querySelectorAll('[data-step]').forEach((button) => button.addEventListener('click', () => {
        video.currentTime = Math.max(0, Math.min(duration(), video.currentTime + Number(button.dataset.step)));
    }));
    const markCut = (edge) => {
        if (!hasSource() || !duration() || !Number.isFinite(video.currentTime)) return;
        const lastSecond = Math.floor(duration());
        if (lastSecond < 1) return;
        const next = edge === 'in'
            ? Math.min(lastSecond - 1, Math.max(0, Math.floor(video.currentTime)))
            : Math.min(lastSecond, Math.max(1, Math.ceil(video.currentTime)));
        if (edge === 'in') {
            inInput.value = String(next);
            if (next >= Number(outInput.value)) outInput.value = String(next + 1);
        } else {
            outInput.value = String(next);
            if (next <= Number(inInput.value)) inInput.value = String(Math.max(0, next - 1));
        }
        render();
    };
    clipEditor.querySelector('[data-mark-in]').addEventListener('click', () => markCut('in'));
    clipEditor.querySelector('[data-mark-out]').addEventListener('click', () => markCut('out'));
    const markPivot = () => {
        if (!duration() || !Number.isFinite(video.currentTime)) return;
        pivotMediaTime = video.currentTime;
        render();
    };
    clipEditor.querySelector('[data-mark-pivot]').addEventListener('click', markPivot);
    let playingMarkedCut = false;
    clipEditor.closest('dialog')?.addEventListener('close', () => { playingMarkedCut = false; });
    video.addEventListener('timeupdate', () => {
        if (!playingMarkedCut || video.paused || video.currentTime < Number(outInput.value)) return;
        playingMarkedCut = false;
        video.pause();
        video.currentTime = Number(outInput.value);
    });
    const markShortcut = (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey
            || ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)
            || document.activeElement?.isContentEditable || !clipEditor.closest('dialog')?.open) return;
        const key = event.key.toLowerCase();
        if (key === 'a' || key === 'd' || key === 'z' || key === 'x') {
            if (!duration()) return;
            event.preventDefault();
            if (key === 'z' || key === 'x') video.pause();
            const availableStart = video.seekable.length ? video.seekable.start(0) : 0;
            const step = key === 'a' ? -5 : key === 'd' ? 5 : key === 'z' ? -1 : 1;
            const next = key === 'z' || key === 'x'
                ? Math.round(video.currentTime * 50 + step) / 50
                : video.currentTime + step;
            video.currentTime = Math.max(availableStart, Math.min(duration(), next));
            render();
            return;
        }
        if (event.repeat) return;
        if (event.code === 'Space' || event.key === ' ') {
            event.preventDefault();
            clipEditor.querySelector('[data-play-toggle]').click();
            return;
        }
        if (key === 'w') {
            const start = Number(inInput.value);
            const end = Number(outInput.value);
            if (!hasSource() || !duration() || !Number.isFinite(start) || !Number.isFinite(end) || end <= start) return;
            event.preventDefault();
            playingMarkedCut = true;
            video.currentTime = start;
            video.play().catch(() => { playingMarkedCut = false; });
            return;
        }
        if (!['q', 'e', 'p'].includes(key)) return;
        event.preventDefault();
        if (key === 'p') markPivot();
        else markCut(key === 'q' ? 'in' : 'out');
    };
    document.addEventListener('keydown', markShortcut);
    clipEditor.addEventListener('clip-editor-destroy', () => {
        document.removeEventListener('keydown', markShortcut);
        document.removeEventListener('pointerdown', closePlayerOptionsOutside);
        resizeObserver.disconnect();
        playerRequest?.abort();
        tagsRequest?.abort();
        window.clearTimeout(contextTimer);
        window.clearTimeout(previewSeekTimer);
        window.clearTimeout(thumbnailDelayTimer);
        playbackSession?.abort();
        video.pause();
    }, { once: true });
    render();
};

const initializeWorkspaceContent = (root) => {
    initializeEventForms(root);
    root.querySelectorAll('[data-open-modal]').forEach(initializeModalTrigger);
    root.querySelectorAll('dialog').forEach(initializeDialog);
    root.querySelectorAll('[data-clip-editor]').forEach(initializeClipEditor);
    initializeOperatorSelects(root);
    updateLiveIndicators(root);
};

initializeWorkspaceContent(document);
initializeClipList(initializeWorkspaceContent);
initializeEventList(initializeWorkspaceContent);
initializeStorageList(initializeWorkspaceContent);
