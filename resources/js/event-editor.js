import { attachHlsVideo, mediaPlayingDate } from './hls-video.js';
import { afterVideoReady } from './media-ready.js';
import { contextCutRange, dvrClipRange } from './clip-dvr-range.js';
import { frameStepSeconds } from './media-engine-proxy-player.js';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const editor = document.querySelector('[data-event-editor]');
const form = document.querySelector('[data-manual-clip-form]');

if (editor && form) {
    const video = editor.querySelector('[data-event-video]');
    const previewWaiting = editor.querySelector('[data-preview-waiting]');
    const status = editor.querySelector('[data-stream-status]');
    const sourceInput = form.querySelector('[data-source-video-input]');
    const sourceSelector = document.querySelector('[data-source-selector]');
    const selectedSource = sourceSelector?.querySelector('[data-selected-source]');
    const sourceButtons = [...(sourceSelector?.querySelectorAll('[data-video-source]') ?? [])];
    const matchTimeline = editor.querySelector('[data-match-timeline]');
    const goLiveButton = editor.querySelector('[data-go-live]');
    const matchLiveLabel = editor.querySelector('[data-match-live-label]');
    const matchTrack = editor.querySelector('[data-match-track]');
    const matchRuler = editor.querySelector('[data-match-ruler]');
    const matchGrid = editor.querySelector('[data-match-grid]');
    const matchDvr = editor.querySelector('[data-match-dvr]');
    const matchPlayhead = editor.querySelector('[data-match-playhead]');
    const matchPlayButton = editor.querySelector('[data-match-play]');
    const matchStepButtons = [...editor.querySelectorAll('[data-match-step]')];
    const matchMuteButton = editor.querySelector('[data-match-mute]');
    const matchVolume = editor.querySelector('[data-match-volume]');
    const matchNotice = editor.querySelector('[data-match-notice]');
    const kickoffButton = editor.querySelector('[data-send-kickoff]');
    const kickoffStatus = editor.querySelector('[data-kickoff-status]');
    const scoreboardSyncButton = editor.querySelector('[data-scoreboard-sync]');
    const scoreboardSyncStatus = editor.querySelector('[data-scoreboard-sync-status]');
    const archiveDialog = editor.querySelector('[data-archived-clip-dialog]');
    const archiveVideo = editor.querySelector('[data-archived-clip-video]');
    const markers = [...editor.querySelectorAll('[data-match-marker]')];
    const approvedClipsPanel = document.querySelector('.event-detail-clips');
    const fineTrack = editor.querySelector('[data-fine-track]');
    const fineRuler = editor.querySelector('[data-fine-ruler]');
    const fineGrid = editor.querySelector('[data-fine-grid]');
    const fineSelection = editor.querySelector('[data-fine-selection]');
    const finePlayhead = editor.querySelector('[data-fine-playhead]');
    const finePivot = editor.querySelector('[data-fine-pivot]');
    const handles = { in: editor.querySelector('[data-fine-in]'), out: editor.querySelector('[data-fine-out]') };
    const inputs = { in: form.querySelector('[data-cut-in-input]'), out: form.querySelector('[data-cut-out-input]') };
    const preciseInputs = { in: form.querySelector('[data-cut-in-milliseconds-input]'), out: form.querySelector('[data-cut-out-milliseconds-input]') };
    const preciseEndEpoch = form.querySelector('[data-cut-end-epoch-milliseconds-input]');
    const occurredAt = form.querySelector('[data-occurred-at-input]');
    const syncedMinuteInput = form.querySelector('[data-synced-minute-input]');
    const replaceClipInput = form.querySelector('[data-replace-clip-input]');
    const pivotInput = form.querySelector('[data-pivot-input]');
    const submit = form.querySelector('[data-submit-cut]');
    const createClipAction = form.action;
    const selectClipType = (select, type, label) => {
        if (!select || !type) return;
        if (![...select.options].some(option => option.value === type)) {
            select.add(new Option(label || type, type));
        }
        select.value = type;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const editMethod = form.querySelector('[data-edit-method]');
    const editDecision = form.querySelector('[data-edit-decision]');
    const streamMinute = form.querySelector('[data-manual-stream-minute]');
    const scoreboardMinute = form.querySelector('[data-scoreboard-minute]');
    const teamSelect = form.querySelector('[data-manual-team]');
    const playerCombobox = form.querySelector('[data-manual-player-combobox]');
    const playerInput = form.querySelector('[data-manual-player]');
    const playerOptions = form.querySelector('[data-manual-player-options]');
    const playerStatus = form.querySelector('[data-manual-player-status]');
    let playerRequest = null;
    let playerNames = [];
    let visiblePlayers = [];
    let activePlayerIndex = -1;
    const closePlayerOptions = () => {
        playerOptions.hidden = true;
        playerInput.setAttribute('aria-expanded', 'false');
        playerInput.removeAttribute('aria-activedescendant');
        activePlayerIndex = -1;
    };
    const choosePlayer = (name) => {
        playerInput.value = name;
        closePlayerOptions();
        playerInput.focus();
    };
    const highlightPlayer = () => {
        [...playerOptions.children].forEach((option, index) => {
            option.setAttribute('aria-selected', String(index === activePlayerIndex));
        });
        if (activePlayerIndex >= 0) {
            const option = playerOptions.children[activePlayerIndex];
            playerInput.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }
    };
    const renderPlayerOptions = () => {
        const query = playerInput.value.trim().toLocaleLowerCase();
        visiblePlayers = playerNames.filter(name => name.toLocaleLowerCase().includes(query)).slice(0, 30);
        playerOptions.replaceChildren();
        activePlayerIndex = -1;
        visiblePlayers.forEach((name, index) => {
            const option = document.createElement('button');
            option.type = 'button';
            option.id = `${playerOptions.id}-option-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.className = 'block w-full rounded-lg px-3 py-2.5 text-left text-sm text-[#f5f1fa] transition hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none aria-selected:bg-[#c8ff45] aria-selected:text-[#171321]';
            option.textContent = name;
            option.addEventListener('pointerdown', event => event.preventDefault());
            option.addEventListener('click', () => choosePlayer(name));
            playerOptions.append(option);
        });
        playerOptions.hidden = visiblePlayers.length === 0;
        playerInput.setAttribute('aria-expanded', String(!playerOptions.hidden));
        playerInput.removeAttribute('aria-activedescendant');
    };
    const loadPlayers = async (keepSelection = false) => {
        playerRequest?.abort();
        if (!keepSelection) playerInput.value = '';
        playerNames = [];
        playerOptions.replaceChildren();
        closePlayerOptions();
        playerStatus.textContent = 'Učitavanje igrača…';
        const request = new AbortController();
        playerRequest = request;
        try {
            const url = new URL(playerInput.dataset.playersUrl, window.location.origin);
            url.searchParams.set('team', teamSelect.value);
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: request.signal });
            if (!response.ok) throw new Error('Players unavailable');
            const payload = await response.json();
            playerNames = Array.isArray(payload.players) ? payload.players.filter(name => typeof name === 'string') : [];
            playerStatus.textContent = playerNames.length ? '' : 'Nema dostupnih igrača za ovaj tim.';
            if (document.activeElement === playerInput) renderPlayerOptions();
        } catch (error) {
            if (error.name !== 'AbortError') playerStatus.textContent = 'Spisak igrača trenutno nije dostupan; ime možete uneti ručno.';
        }
    };
    teamSelect.addEventListener('change', () => loadPlayers());
    playerInput.addEventListener('focus', () => {
        if (!playerRequest) loadPlayers(true);
        renderPlayerOptions();
    });
    playerInput.addEventListener('input', renderPlayerOptions);
    playerInput.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closePlayerOptions();
            return;
        }
        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) return;
        if (event.key === 'Enter' && activePlayerIndex >= 0 && !playerOptions.hidden) {
            event.preventDefault();
            choosePlayer(visiblePlayers[activePlayerIndex]);
            return;
        }
        if (event.key === 'Enter') return;
        event.preventDefault();
        if (playerOptions.hidden) renderPlayerOptions();
        if (!visiblePlayers.length) return;
        activePlayerIndex = event.key === 'ArrowDown'
            ? (activePlayerIndex + 1) % visiblePlayers.length
            : (activePlayerIndex - 1 + visiblePlayers.length) % visiblePlayers.length;
        highlightPlayer();
    });
    document.addEventListener('pointerdown', event => {
        if (!playerCombobox.contains(event.target)) closePlayerOptions();
    });
    afterVideoReady(video, () => {
        if (!playerRequest) loadPlayers(true);
    });
    const ratingStars = [...form.querySelectorAll('[data-manual-rating-star]')];
    const updateRating = () => {
        const rating = Number(form.querySelector('input[name="rating"]:checked')?.value || 0);
        form.querySelector('[data-manual-rating-count]').textContent = `${rating}/10`;
        ratingStars.forEach(star => {
            star.classList.toggle('text-[#c8ff45]', Number(star.dataset.manualRatingStar) <= rating);
            star.classList.toggle('text-[#756584]', Number(star.dataset.manualRatingStar) > rating);
        });
    };
    const populateManualClipFields = (clip) => {
        selectClipType(form.elements.namedItem('type'), clip.clipType, clip.clipTypeLabel);
        teamSelect.value = clip.clipTeam;
        teamSelect.dispatchEvent(new Event('change', { bubbles: true }));
        playerInput.value = clip.clipPlayer || '';
        const rating = form.querySelector(`input[name="rating"][value="${clip.clipRating || '5'}"]`);
        if (rating) rating.checked = true;
        updateRating();
    };
    form.querySelectorAll('input[name="rating"]').forEach(input => input.addEventListener('change', updateRating));
    const showStreamError = (message) => {
        status.textContent = message;
        status.classList.remove('sr-only');
        status.classList.add('rounded-md', 'border', 'border-rose-400/30', 'bg-rose-400/10', 'px-3', 'py-2', 'text-xs', 'text-rose-200');
    };
    const kickoff = Date.parse(editor.dataset.kickoffAt);
    let hls = null;
    let sourceKind = editor.dataset.sourceKind;
    let sourceOffset = Number(editor.dataset.sourceOffset) || 0;
    let sourceUrl = sourceInput.value;
    const frameStep = frameStepSeconds(editor.dataset.proxyFrameRate) ?? 1 / 50;
    let previewReady = false;
    let previewChecking = false;
    let previewGeneration = 0;
    let archivedHls = null;
    let autoplayAttempted = false;
    let anchor = null;
    let synchronizingScoreboard = false;
    let scoreboardSync = editor.dataset.scoreboardSyncUtc && editor.dataset.scoreboardSyncSeconds !== ''
        ? { epoch: Date.parse(editor.dataset.scoreboardSyncUtc), seconds: Number(editor.dataset.scoreboardSyncSeconds) }
        : null;
    let fineCenter = null;
    let fineSpan = 60;
    let dragging = null;
    let fineActive = false;
    let pivotMediaTime = null;
    let selectedApprovedMarker = false;
    let visibleMarkerClipId = null;
    let editingClipId = null;
    let editingContext = null;
    let openClipRequest = 0;
    let rulerMax = null;
    let rulerWidth = null;
    let fineRulerKey = '';
    let savingRequest = false;
    const showMatchMarker = (clipId) => {
        visibleMarkerClipId = clipId;
        markers.forEach(marker => {
            marker.style.display = marker.dataset.clipId === visibleMarkerClipId ? '' : 'none';
        });
    };
    const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
    const format = (n) => {
        const s = Math.max(0, Math.floor(Number(n) || 0));
        return [Math.floor(s / 3600), Math.floor(s % 3600 / 60), s % 60].map(v => String(v).padStart(2, '0')).join(':');
    };
    const formatPrecise = (n) => `${format(n)}.${String(Math.round(((Number(n) || 0) % 1) * 100)).padStart(2, '0')}`;
    const formatPosition = (n) => {
        const seconds = Math.max(0, Math.floor(Number(n) || 0));
        return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
    };
    const seekWindow = () => video.seekable.length
        ? { start: video.seekable.start(0), end: video.seekable.end(video.seekable.length - 1) } : null;
    const rememberTime = () => {
        if (sourceKind !== 'hls') return;
        const date = mediaPlayingDate(video, hls);
        if (date instanceof Date && Number.isFinite(date.getTime())) {
            anchor = { media: video.currentTime, epoch: date.getTime() };
        }
    };
    const usesOffsetSource = () => sourceKind === 'mp4' || sourceKind === 'context';
    const epoch = (media) => usesOffsetSource() && Number.isFinite(kickoff)
        ? kickoff + (sourceOffset + media) * 1000
        : anchor
        ? anchor.epoch + (media - anchor.media) * 1000
        : Date.now() - Math.max(0, (seekWindow()?.end ?? media) - media) * 1000;
    const scoreboardTime = (media) => {
        if (!scoreboardSync || sourceKind !== 'hls' || !anchor || !Number.isFinite(scoreboardSync.epoch)) return null;
        const elapsed = (epoch(media) - scoreboardSync.epoch) / 1000;
        const seconds = scoreboardSync.seconds + (editor.dataset.eventSport === 'basketball' ? -elapsed : elapsed);
        const maximum = editor.dataset.eventSport === 'basketball' ? 20 * 60 : 130 * 60;
        return seconds >= 0 && seconds <= maximum ? seconds : null;
    };
    const usesStreamTime = () => sourceKind === 'hls' && sourceUrl.includes('/live-preview/');
    const matchTime = (media) => usesOffsetSource() ? sourceOffset + media
        : usesStreamTime() ? media
        : Number.isFinite(kickoff) && anchor ? (epoch(media) - kickoff) / 1000 : media;
    const mediaTime = (match) => usesOffsetSource() ? match - sourceOffset
        : usesStreamTime() ? match
        : Number.isFinite(kickoff) && anchor
        ? anchor.media + (kickoff + match * 1000 - anchor.epoch) / 1000 : match;
    const markerMatchTime = (marker) => {
        const startEpoch = Number(marker.dataset.startEpoch);
        if (usesStreamTime() && startEpoch > 0 && anchor) {
            return anchor.media + (startEpoch - anchor.epoch) / 1000;
        }
        return startEpoch > 0 && Number.isFinite(kickoff)
            ? (startEpoch - kickoff) / 1000
            : Number(marker.dataset.minute) * 60;
    };
    const markerMediaTime = (marker) => {
        if (anchor) return mediaTime(markerMatchTime(marker));
        if (marker.dataset.sourceUrl === sourceUrl && marker.dataset.seconds !== '') {
            return Number(marker.dataset.seconds);
        }
        return mediaTime(markerMatchTime(marker));
    };
    const markerEndMediaTime = (marker, start) => {
        const endEpoch = Number(marker.dataset.endEpoch);
        if (anchor && endEpoch > 0 && (usesStreamTime() || Number.isFinite(kickoff))) {
            return usesStreamTime() ? anchor.media + (endEpoch - anchor.epoch) / 1000
                : mediaTime((endEpoch - kickoff) / 1000);
        }
        if (marker.dataset.sourceUrl === sourceUrl && marker.dataset.cutOut !== '') {
            return Number(marker.dataset.cutOut);
        }
        const duration = Number(marker.dataset.duration);
        return duration > 0 ? start + duration : null;
    };
    const clearMatchNotice = () => { matchNotice.hidden = true; };
    const isMimirPreview = (url = sourceUrl) => {
        const parsed = new URL(url, window.location.href);
        return parsed.origin === window.location.origin
            && parsed.pathname.startsWith('/live-preview/mimir-')
            && parsed.pathname.endsWith('/index.m3u8');
    };
    const clearStreamError = () => {
        status.textContent = 'Povezivanje sa prenosom…';
        status.className = 'sr-only';
    };
    const waitForMimirPreview = () => {
        previewReady = false;
        video.pause();
        hls?.destroy();
        hls = null;
        video.removeAttribute('src');
        video.load();
        video.style.display = 'none';
        previewWaiting.style.display = 'flex';
        clearStreamError();
        render();
    };
    const checkMimirPreview = async () => {
        if (sourceKind !== 'hls' || !isMimirPreview() || previewChecking) return;
        const checkedUrl = sourceUrl;
        const generation = previewGeneration;
        previewChecking = true;
        try {
            const response = await fetch(checkedUrl, { method: 'HEAD', cache: 'no-store' });
            if (generation !== previewGeneration || checkedUrl !== sourceUrl) return;
            if (!response.ok) {
                if (previewReady) waitForMimirPreview();
                return;
            }
            if (previewReady) return;
            previewReady = true;
            previewWaiting.style.display = 'none';
            video.style.display = '';
            clearStreamError();
            const playlistUrl = new URL(sourceUrl, window.location.href);
            playlistUrl.searchParams.set('preview', String(Date.now()));
            video.dataset.hlsUrl = playlistUrl.toString();
            hls = await attachHlsVideo(video, showStreamError);
            render();
        } catch {
            if (generation === previewGeneration && checkedUrl === sourceUrl && previewReady) waitForMimirPreview();
        } finally {
            previewChecking = false;
        }
    };
    kickoffButton?.addEventListener('click', async () => {
        if (kickoffButton.disabled) return;
        rememberTime();
        const window = seekWindow();
        if (sourceKind !== 'hls' || !anchor || !window || video.currentTime < window.start || video.currentTime > window.end) {
            kickoffStatus.textContent = 'Sačekajte da se učita kadar HLS prenosa.';
            return;
        }

        const period = Number(kickoffButton.dataset.period);
        const frameUtc = new Date(epoch(video.currentTime)).toISOString();
        kickoffButton.disabled = true;
        kickoffStatus.textContent = 'Šaljem vreme kadra…';
        try {
            const response = await fetch(kickoffButton.dataset.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': kickoffButton.dataset.csrf,
                },
                body: JSON.stringify({ period, frame_utc: frameUtc }),
            });
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Kickoff nije poslat.');

            const sentTime = result.sec === undefined
                ? `${(result.utc || frameUtc).slice(11, 19)} UTC`
                : `${format(result.sec)} strima · ${frameUtc.slice(11, 19)} UTC`;
            kickoffStatus.textContent = `${period}. poluvreme · ${sentTime}`;
            if (period === 1) {
                kickoffButton.dataset.period = '2';
                kickoffButton.setAttribute('aria-label', 'Pošalji kickoff drugog poluvremena');
                kickoffButton.title = 'Pošalji kickoff drugog poluvremena';
                kickoffButton.disabled = false;
            } else {
                kickoffButton.setAttribute('aria-label', 'Oba kickoffa su poslata');
                kickoffButton.title = 'Oba kickoffa su poslata';
            }
        } catch (error) {
            kickoffStatus.textContent = error.message;
            kickoffButton.disabled = false;
        }
    });
    scoreboardSyncButton?.addEventListener('click', async () => {
        rememberTime();
        if (sourceKind !== 'hls' || !anchor || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA || !video.videoWidth) {
            scoreboardSyncStatus.textContent = 'Sačekajte da se učita kadar prenosa.';
            return;
        }

        const frameUtc = new Date(epoch(video.currentTime)).toISOString();
        const frame = (bottom) => new Promise((resolve, reject) => {
            try {
                const canvas = document.createElement('canvas');
                const width = Math.round(video.videoWidth * (bottom ? 0.6 : 0.36));
                const height = Math.round(video.videoHeight * (bottom ? 0.28 : 0.18));
                const scale = Math.min(1, 1000 / width, 500 / height);
                canvas.width = Math.round(width * scale);
                canvas.height = Math.round(height * scale);
                canvas.getContext('2d').drawImage(video, 0, bottom ? video.videoHeight - height : 0, width, height, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Kadar nije mogao da se pročita.')), 'image/jpeg', 0.85);
            } catch {
                reject(new Error('Pregledač ne dozvoljava čitanje ovog video izvora.'));
            }
        });

        synchronizingScoreboard = true;
        scoreboardSyncButton.disabled = true;
        scoreboardSyncStatus.textContent = 'Očitavam semafor…';
        try {
            const body = new FormData();
            body.set('frame_utc', frameUtc);
            body.set('frame_top', await frame(false), 'top.jpg');
            if (editor.dataset.eventSport === 'basketball') body.set('frame_bottom', await frame(true), 'bottom.jpg');
            const response = await fetch(scoreboardSyncButton.dataset.url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': scoreboardSyncButton.dataset.csrf },
                body,
            });
            const result = await response.json();
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Sinhronizacija nije uspela.');
            scoreboardSync = { epoch: Date.parse(result.frame_utc), seconds: result.seconds };
            scoreboardSyncStatus.textContent = `Sinhronizovano na ${result.clock}`;
            render();
        } catch (error) {
            scoreboardSyncStatus.textContent = error.message || 'Sinhronizacija nije uspela.';
        } finally {
            synchronizingScoreboard = false;
            scoreboardSyncButton.disabled = false;
        }
    });
    const cut = (kind) => preciseInputs[kind].value !== ''
        ? Number(preciseInputs[kind].value) / 1000
        : inputs[kind].value === '' ? null : Number(inputs[kind].value);
    const fineWindow = (window) => {
        if (fineCenter === null || (!fineActive && (video.currentTime < fineCenter - fineSpan * 0.38 || video.currentTime > fineCenter + fineSpan * 0.38))) {
            fineCenter = video.currentTime;
        }
        const span = Math.min(fineSpan, window.end - window.start);
        const start = clamp(fineCenter - span / 2, window.start, window.end - span);
        return { start, end: start + span };
    };
    const fraction = (event, track) => clamp(
        (event.clientX - track.getBoundingClientRect().left) / track.getBoundingClientRect().width, 0, 1
    );
    function render() {
        rememberTime();
        const window = seekWindow();
        const canPlayMatch = window && window.end > window.start;
        matchPlayButton.disabled = !canPlayMatch;
        matchStepButtons.forEach(button => { button.disabled = !canPlayMatch; });
        streamMinute.textContent = video.readyState >= HTMLMediaElement.HAVE_METADATA && window && window.end > window.start
            ? formatPosition((usesOffsetSource() ? sourceOffset : 0) + video.currentTime) : '—';
        const currentScoreboardTime = scoreboardTime(video.currentTime);
        scoreboardMinute.textContent = video.readyState >= HTMLMediaElement.HAVE_METADATA && window && window.end > window.start && currentScoreboardTime !== null
            ? formatPosition(currentScoreboardTime) : '—';
        scoreboardSyncButton.disabled = synchronizingScoreboard || sourceKind !== 'hls' || !canPlayMatch;
        if (!window || window.end <= window.start) return;
        status.textContent = sourceKind === 'context' ? 'Sačuvani originalni prenos je povezan.'
            : sourceKind === 'mp4' ? 'MP4 snimak je povezan.'
            : window.end - window.start > 10 ? 'Premotajte prenos ili izaberite događaj na liniji.' : 'Prenos je povezan.';
        status.classList.add('sr-only');
        const live = Math.max(0, matchTime(window.end));
        const current = Math.max(0, matchTime(video.currentTime));
        const maxMarker = Math.max(0, ...markers.map(markerMatchTime));
        const max = Math.max(5400, Math.ceil(Math.max(live, maxMarker) / 900) * 900);
        const width = matchRuler.clientWidth;
        if (rulerMax !== max || rulerWidth !== width) {
            matchRuler.replaceChildren();
            matchGrid.replaceChildren();
            const maxMinutes = max / 60;
            const targetLabels = Math.max(2, Math.floor(width / 70));
            const tickStep = [15, 30, 60, 120, 180, 360, 720, 1440, 2880]
                .find(step => maxMinutes / step <= targetLabels - 1) ?? 2880;
            for (let minute = 0; minute <= maxMinutes; minute += tickStep) {
                const tick = document.createElement('span');
                tick.textContent = format(minute * 60).slice(0, -3);
                tick.className = 'absolute top-0 whitespace-nowrap';
                tick.style.left = minute / maxMinutes * 100 + '%';
                tick.style.transform = minute === 0 ? 'none' : minute === maxMinutes ? 'translateX(-100%)' : 'translateX(-50%)';
                matchRuler.append(tick);
                const line = document.createElement('span');
                line.className = 'absolute top-0 bottom-0 w-px bg-white/10';
                line.style.left = minute / maxMinutes * 100 + '%';
                matchGrid.append(line);
            }
            rulerMax = max;
            rulerWidth = width;
        }
        matchTrack.setAttribute('aria-valuemax', String(max / 60));
        matchTrack.setAttribute('aria-valuenow', String(Math.floor(current / 60)));
        matchTrack.setAttribute('aria-valuetext', format(current));
        editor.querySelector('[data-match-current]').textContent = format(current);
        editor.querySelector('[data-match-live]').textContent = format(live);
        const dvrStart = clamp(matchTime(window.start) / max, 0, 1);
        const dvrEnd = clamp(live / max, 0, 1);
        matchDvr.style.left = dvrStart * 100 + '%';
        matchDvr.style.width = Math.max(0, dvrEnd - dvrStart) * 100 + '%';
        matchPlayhead.style.left = clamp(current / max, 0, 1) * 100 + '%';
        markers.forEach(m => {
            m.style.left = clamp(markerMatchTime(m) / max, 0, 1) * 100 + '%';
            const markerStart = markerMediaTime(m);
            const markerEnd = markerEndMediaTime(m, markerStart);
            const available = markerStart >= window.start && (markerEnd ?? markerStart) <= window.end;
            m.classList.toggle('opacity-40', !available && !m.dataset.archiveUrl);
            m.dataset.baseTitle ??= m.title;
            m.title = available ? m.dataset.baseTitle
                : m.dataset.archiveUrl ? m.dataset.baseTitle + ' · Otvori sačuvani klip'
                    : m.dataset.baseTitle + ' · Van dostupnog DVR prozora';
        });
        const fine = fineWindow(window);
        const span = Math.max(0.1, fine.end - fine.start);
        const tickStep = fineSpan <= 30 ? 5 : fineSpan <= 60 ? 10 : 20;
        const scaleKey = `${fine.start}:${fine.end}:${tickStep}:${format(matchTime(fine.start))}`;
        if (fineRulerKey !== scaleKey) {
            fineRulerKey = scaleKey;
            fineRuler.replaceChildren();
            fineGrid.replaceChildren();
            for (let second = Math.ceil(fine.start / tickStep) * tickStep; second <= fine.end; second += tickStep) {
                const left = (second - fine.start) / span * 100;
                const tick = document.createElement('span');
                tick.className = 'absolute top-0 whitespace-nowrap';
                tick.style.left = left + '%';
                tick.style.transform = left < 5 ? 'none' : left > 95 ? 'translateX(-100%)' : 'translateX(-50%)';
                tick.textContent = format(Math.max(0, matchTime(second))).slice(-5);
                fineRuler.append(tick);
                const line = document.createElement('span');
                line.className = 'absolute inset-y-0 w-px bg-white/10';
                line.style.left = left + '%';
                fineGrid.append(line);
            }
        }
        editor.querySelector('[data-fine-window-label]').textContent = format(Math.max(0, matchTime(fine.start))) + ' – ' + format(Math.max(0, matchTime(fine.end)));
        finePlayhead.style.left = clamp((video.currentTime - fine.start) / span, 0, 1) * 100 + '%';
        for (const kind of ['in', 'out']) {
            const value = cut(kind);
            handles[kind].hidden = value === null || value < fine.start || value > fine.end;
            if (!handles[kind].hidden) handles[kind].style.left = (value - fine.start) / span * 100 + '%';
        }
        const start = cut('in');
        const end = cut('out');
        const pivotInsideCut = pivotMediaTime === null || (start !== null && end !== null && pivotMediaTime >= start && pivotMediaTime <= end);
        pivotInput.value = pivotMediaTime !== null && pivotInsideCut && start !== null
            ? String(Math.round((pivotMediaTime - start) * 1000)) : '';
        finePivot.hidden = pivotMediaTime === null || pivotMediaTime < fine.start || pivotMediaTime > fine.end;
        if (!finePivot.hidden) finePivot.style.left = (pivotMediaTime - fine.start) / span * 100 + '%';
        editor.querySelector('[data-fine-pivot-label]').textContent = pivotMediaTime === null ? '--:--' : format(pivotMediaTime);
        fineSelection.hidden = start === null || end === null || end < fine.start || start > fine.end;
        if (!fineSelection.hidden) {
            const left = clamp((start - fine.start) / span, 0, 1);
            const right = clamp((end - fine.start) / span, 0, 1);
            fineSelection.style.left = left * 100 + '%';
            fineSelection.style.width = (right - left) * 100 + '%';
        }
        editor.querySelector('[data-fine-cut-in-label]').textContent = start === null ? '--:--' : formatPrecise(Math.max(0, matchTime(start)));
        editor.querySelector('[data-fine-cut-out-label]').textContent = end === null ? '--:--' : formatPrecise(Math.max(0, matchTime(end)));
        const valid = start !== null && end !== null && end > start && end - start <= 65535 && pivotInsideCut;
        const cutSummary = form.querySelector('[data-cut-summary]');
        cutSummary.querySelector('[data-cut-duration]').hidden = !valid;
        cutSummary.querySelector('[data-cut-duration-value]').textContent = valid ? formatPrecise(end - start).replace(/^00:00:/, '').replace(/^00:/, '') : '';
        cutSummary.querySelector('[data-cut-message]').textContent = valid
            ? (editingClipId ? (editingContext ? 'Spremno za odobravanje' : 'Pripremam originalni snimak…') : selectedApprovedMarker ? '' : 'Spremno za čuvanje')
            : (pivotMediaTime !== null && !pivotInsideCut ? 'Pivot je van reza. Postavite ga ponovo tasterom P.' : 'Označite početak i kraj reza.');
        submit.textContent = editingClipId ? 'Sačuvaj i odobri klip' : replaceClipInput.value ? 'Sačuvaj i zameni klip' : selectedApprovedMarker ? 'Sačuvaj kao novi klip' : 'Sačuvaj odobren klip';
        submit.disabled = !valid || savingRequest || (editingClipId && !editingContext);
    }
    const setCut = (kind, seconds) => {
        const window = seekWindow();
        if (!window) return null;
        const value = sourceKind === 'hls'
            ? Math.round(clamp(seconds, window.start, window.end) / frameStep) * frameStep
            : Math.round(clamp(seconds, window.start, window.end));
        if (kind === 'in' && cut('out') !== null && value >= cut('out')) {
            inputs.out.value = '';
            preciseInputs.out.value = '';
            preciseEndEpoch.value = '';
            occurredAt.value = '';
        }
        if (kind === 'out' && cut('in') !== null && value <= cut('in')) {
            inputs.in.value = '';
            preciseInputs.in.value = '';
        }
        if (!fineActive) fineCenter = video.currentTime;
        fineActive = true;
        inputs[kind].value = String(kind === 'in' ? Math.floor(value) : Math.ceil(value));
        preciseInputs[kind].value = sourceKind === 'hls' ? String(Math.round(value * 1000)) : '';
        if (kind === 'out') {
            const endEpoch = Math.round(epoch(value));
            occurredAt.value = new Date(endEpoch).toISOString();
            preciseEndEpoch.value = sourceKind === 'hls' ? String(endEpoch) : '';
        }
        render();
        return value;
    };
    const previewCut = (kind, seconds) => {
        const value = setCut(kind, seconds);
        if (value === null) return;
        video.pause();
        video.currentTime = value;
    };
    const mark = (kind) => {
        selectedApprovedMarker = false;
        return setCut(kind, video.currentTime);
    };
    const markPivot = () => {
        if (!seekWindow() || !Number.isFinite(video.currentTime)) return;
        pivotMediaTime = video.currentTime;
        render();
    };
    const resetEditingClip = () => {
        editingClipId = null;
        editingContext = null;
        replaceClipInput.value = '';
        form.action = createClipAction;
        editMethod.disabled = true;
        editDecision.disabled = true;
    };
    const clearSelectedClip = (force = false) => {
        openClipRequest += 1;
        const openClipStatus = approvedClipsPanel?.querySelector('[data-open-clip-status]');
        if (openClipStatus) openClipStatus.hidden = true;
        if (!force && !visibleMarkerClipId && !selectedApprovedMarker && !editingClipId) return;
        resetEditingClip();
        inputs.in.value = '';
        inputs.out.value = '';
        preciseInputs.in.value = '';
        preciseInputs.out.value = '';
        preciseEndEpoch.value = '';
        pivotMediaTime = null;
        pivotInput.value = '';
        occurredAt.value = '';
        selectedApprovedMarker = false;
        fineActive = false;
        if (force) fineCenter = video.currentTime;
        showMatchMarker(null);
        render();
    };
    const switchSource = async (button) => {
        if (button.dataset.url === sourceUrl && button.dataset.kind === sourceKind && Number(button.dataset.offset) === sourceOffset) return;
        showMatchMarker(null);
        previewGeneration += 1;
        previewReady = false;
        video.pause();
        hls?.destroy();
        hls = null;
        anchor = null;
        sourceKind = button.dataset.kind;
        video.controls = sourceKind !== 'hls';
        sourceOffset = Number(button.dataset.offset) || 0;
        sourceUrl = button.dataset.url;
        sourceInput.value = sourceUrl;
        inputs.in.value = '';
        inputs.out.value = '';
        preciseInputs.in.value = '';
        preciseInputs.out.value = '';
        preciseEndEpoch.value = '';
        pivotMediaTime = null;
        pivotInput.value = '';
        occurredAt.value = '';
        fineActive = false;
        fineCenter = null;
        selectedApprovedMarker = false;
        autoplayAttempted = sourceKind === 'context';
        video.removeAttribute('src');
        delete video.dataset.hlsUrl;
        video.load();
        matchTimeline.hidden = sourceKind === 'mp4';
        goLiveButton.hidden = sourceKind === 'context';
        goLiveButton.classList.toggle('hidden', sourceKind === 'context');
        matchLiveLabel.textContent = sourceKind === 'context' ? 'Kraj snimka' : 'Uživo';
        sourceButtons.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
        if (selectedSource) selectedSource.textContent = button.textContent.trim();
        if (sourceKind === 'hls' || (sourceKind === 'context' && button.dataset.hls === '1')) {
            video.dataset.hlsUrl = sourceUrl;
            if (isMimirPreview()) {
                waitForMimirPreview();
                await checkMimirPreview();
            } else {
                previewWaiting.style.display = 'none';
                video.style.display = '';
                clearStreamError();
                hls = await attachHlsVideo(video, showStreamError);
            }
        } else {
            previewWaiting.style.display = 'none';
            video.style.display = '';
            clearStreamError();
            video.src = sourceUrl;
            video.load();
        }
        render();
    };
    sourceButtons.forEach(button => button.addEventListener('click', () => {
        sourceSelector.open = false;
        clearSelectedClip();
        void switchSource(button);
    }));
    document.addEventListener('pointerdown', event => {
        if (sourceSelector?.open && !sourceSelector.contains(event.target)) sourceSelector.open = false;
    });
    sourceSelector?.addEventListener('keydown', event => {
        if (event.key === 'Escape') sourceSelector.open = false;
    });
    const waitForSeekableVideo = () => new Promise(resolve => {
        if (seekWindow()) {
            resolve(true);
            return;
        }
        const events = ['loadedmetadata', 'loadeddata', 'progress', 'canplay', 'error'];
        const finish = (ready) => {
            clearTimeout(timeout);
            events.forEach(name => video.removeEventListener(name, check));
            resolve(ready);
        };
        const check = () => {
            if (seekWindow() || video.error) finish(Boolean(seekWindow()));
        };
        const timeout = setTimeout(() => finish(false), 10000);
        events.forEach(name => video.addEventListener(name, check));
    });
    goLiveButton.addEventListener('click', () => {
        const window = seekWindow();
        clearSelectedClip();
        clearMatchNotice();
        fineActive = false;
        if (window) video.currentTime = window.end;
    });
    const seekMatchBy = (seconds) => {
        const window = seekWindow();
        if (!window) return;
        clearMatchNotice();
        fineActive = false;
        video.currentTime = clamp(video.currentTime + seconds, window.start, window.end);
        fineCenter = video.currentTime;
        render();
    };
    const seekFrameBy = (direction) => {
        const window = seekWindow();
        if (!window) return;
        video.pause();
        video.currentTime = clamp(Math.round(video.currentTime / frameStep + direction) * frameStep, window.start, window.end);
        fineCenter = video.currentTime;
        render();
    };
    matchStepButtons.forEach(button => button.addEventListener('click', () => {
        seekMatchBy(Number(button.dataset.matchStep));
    }));
    let lastAudibleVolume = 0.3;
    video.volume = lastAudibleVolume;
    video.muted = false;
    const updateVolumeControls = () => {
        if (video.volume > 0) lastAudibleVolume = video.volume;
        const audible = !video.muted && video.volume > 0;
        matchMuteButton.setAttribute('aria-label', audible ? 'Isključi zvuk' : 'Uključi zvuk');
        matchMuteButton.setAttribute('aria-pressed', String(audible));
        matchMuteButton.title = audible ? 'Isključi zvuk' : 'Uključi zvuk';
        matchMuteButton.querySelector('[data-volume-wave]').classList.toggle('hidden', !audible);
        matchMuteButton.querySelector('[data-volume-slash]').classList.toggle('hidden', audible);
        matchVolume.value = String(Math.round(video.volume * 100));
    };
    matchMuteButton.addEventListener('click', () => {
        if (video.muted || video.volume === 0) {
            if (video.volume === 0) video.volume = lastAudibleVolume;
            video.muted = false;
        } else {
            video.muted = true;
        }
        updateVolumeControls();
    });
    matchVolume.addEventListener('input', () => {
        video.volume = Number(matchVolume.value) / 100;
        video.muted = video.volume === 0;
        updateVolumeControls();
    });
    video.addEventListener('volumechange', updateVolumeControls);
    updateVolumeControls();
    matchTrack.addEventListener('click', event => {
        if (event.target.closest('[data-match-marker]')) return;
        const window = seekWindow();
        if (!window) return;
        clearSelectedClip();
        clearMatchNotice();
        fineActive = false;
        video.currentTime = clamp(mediaTime(fraction(event, matchTrack) * Number(matchTrack.getAttribute('aria-valuemax')) * 60), window.start, window.end);
        fineCenter = video.currentTime;
        render();
    });
    matchTrack.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        seekMatchBy(event.key === 'ArrowRight' ? 5 : -5);
    });
    const selectClipRange = (marker, seconds, end, window) => {
        const startValue = Math.max(window.start, seconds);
        const endValue = Math.min(window.end, end);
        if (endValue <= startValue) return false;
        video.pause();
        selectedApprovedMarker = marker.dataset.approved === '1' && !editingClipId;
        inputs.in.value = String(Math.floor(startValue));
        inputs.out.value = String(Math.ceil(endValue));
        preciseInputs.in.value = sourceKind === 'hls' ? String(Math.round(startValue * 1000)) : '';
        preciseInputs.out.value = sourceKind === 'hls' ? String(Math.round(endValue * 1000)) : '';
        pivotMediaTime = marker.dataset.pivotMs !== '' ? startValue + Number(marker.dataset.pivotMs) / 1000 : null;
        const endEpoch = Math.round(epoch(endValue));
        occurredAt.value = new Date(endEpoch).toISOString();
        preciseEndEpoch.value = sourceKind === 'hls' ? String(endEpoch) : '';
        fineSpan = Math.max(60, Math.ceil((endValue - startValue + 20) / 10) * 10);
        fineCenter = (startValue + endValue) / 2;
        fineActive = true;
        editor.querySelectorAll('[data-fine-zoom]').forEach(option => {
            option.setAttribute('aria-pressed', String(Number(option.dataset.fineZoom) === fineSpan));
        });
        return true;
    };
    const openArchivedClip = marker => {
        if (!marker.dataset.archiveUrl) return false;
        clearMatchNotice();
        archivedHls?.destroy();
        archivedHls = null;
        archiveVideo.pause();
        archiveVideo.removeAttribute('src');
        delete archiveVideo.dataset.hlsUrl;
        if (marker.dataset.archiveHls === '1') {
            archiveVideo.dataset.hlsUrl = marker.dataset.archiveUrl;
            attachHlsVideo(archiveVideo).then(instance => { archivedHls = instance; });
        } else {
            archiveVideo.src = marker.dataset.archiveUrl;
        }
        archiveDialog.showModal();
        archiveVideo.addEventListener('loadedmetadata', () => archiveVideo.play().catch(() => {}), { once: true });
        return true;
    };
    matchTrack.addEventListener('click', event => {
        const marker = event.target.closest('[data-match-marker]');
        if (!marker) return;
        event.stopPropagation();
        replaceClipInput.value = '';
        const window = seekWindow();
        if (!window && !marker.dataset.archiveUrl) return;
        fineActive = false;
        rememberTime();
        const seconds = markerMediaTime(marker);
        const end = markerEndMediaTime(marker, seconds);
        if (!window || seconds < window.start || seconds > window.end || (end !== null && end > window.end)) {
            if (openArchivedClip(marker)) return;
            matchNotice.textContent = 'Ovaj klip je van dostupnog DVR prozora prenosa.';
            matchNotice.hidden = false;
            return;
        }
        clearMatchNotice();
        if (end !== null && end > seconds) {
            selectClipRange(marker, seconds, end, window);
        }
        video.currentTime = seconds;
        if (!fineActive) fineCenter = video.currentTime;
        render();
    });
    approvedClipsPanel?.addEventListener('click', async event => {
        const button = event.target.closest('[data-open-approved-clip]');
        if (!button) return;
        const openClipStatus = approvedClipsPanel.querySelector('[data-open-clip-status]');
        const request = ++openClipRequest;
        openClipStatus.hidden = true;
        const marker = markers.find(item => item.dataset.clipId === button.dataset.clipId);
        if (!marker) return;

        const openSavedClip = () => {
            if (!marker.dataset.archiveUrl) return false;
            resetEditingClip();
            populateManualClipFields(button.dataset);
            showMatchMarker(marker.dataset.clipId);
            video.pause();
            openArchivedClip(marker);
            editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return true;
        };

        if (marker.dataset.sourceUrl && marker.dataset.sourceUrl !== sourceUrl) {
            const sourceButton = sourceButtons.find(item => item.dataset.url === marker.dataset.sourceUrl);
            if (!sourceButton) {
                if (openSavedClip()) return;
                openClipStatus.textContent = 'Izvor ovog klipa više nije povezan sa eventom.';
                openClipStatus.hidden = false;
                return;
            }
            await switchSource(sourceButton);
            if (request !== openClipRequest) return;
        }

        if (!await waitForSeekableVideo()) {
            if (request !== openClipRequest) return;
            if (openSavedClip()) return;
            openClipStatus.textContent = 'Snimak trenutno nije dostupan za premotavanje.';
            openClipStatus.hidden = false;
            return;
        }
        if (request !== openClipRequest) return;

        rememberTime();
        const available = seekWindow();
        const start = markerMediaTime(marker);
        const end = markerEndMediaTime(marker, start);
        if (!available || !Number.isFinite(start) || end === null || !Number.isFinite(end)
            || start < available.start || end > available.end) {
            if (openSavedClip()) return;
            openClipStatus.textContent = 'Ovaj klip više nije u dostupnom delu prenosa.';
            openClipStatus.hidden = false;
            return;
        }

        resetEditingClip();
        populateManualClipFields(button.dataset);
        showMatchMarker(marker.dataset.clipId);
        marker.click();
        replaceClipInput.value = marker.dataset.clipId;
        render();
        editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    approvedClipsPanel?.addEventListener('click', async event => {
        const link = event.target.closest('[data-open-combo-clip]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const request = ++openClipRequest;
        const showComboError = (message) => {
            const status = approvedClipsPanel.querySelector('[data-open-clip-status]');
            const fallback = document.createElement('a');
            fallback.href = link.href;
            fallback.className = 'font-bold underline';
            fallback.textContent = 'Otvori u Combo';
            status.replaceChildren(document.createTextNode(`${message} `), fallback);
            status.hidden = false;
        };
        const status = approvedClipsPanel.querySelector('[data-open-clip-status]');
        status.textContent = 'Tražim trenutak klipa u DVR prozoru…';
        status.hidden = false;
        try {
            const marker = markers.find(item => item.dataset.clipId === link.dataset.clipId);
            const streamButton = sourceButtons.find(button => button.dataset.kind === 'hls' && button.dataset.url === marker?.dataset.sourceUrl);
            if (!marker || !streamButton) throw new Error('Prenos ovog klipa nije povezan sa događajem.');

            resetEditingClip();
            await switchSource(streamButton);
            if (request !== openClipRequest) return;
            if (!await waitForSeekableVideo()) throw new Error('DVR prenos nije spreman za premotavanje.');
            if (request !== openClipRequest) return;

            rememberTime();
            const available = seekWindow();
            const dvrClock = anchor && { ...anchor };
            const startEpoch = Number(marker.dataset.startEpoch);
            const endEpoch = Number(marker.dataset.endEpoch);
            const range = dvrClipRange(startEpoch, endEpoch, dvrClock, available);
            if (!dvrClock) throw new Error('Prenos još nema precizno vreme. Pokušajte ponovo za trenutak.');
            if (!range) throw new Error('Ovaj klip više nije unutar DVR prozora prenosa.');

            editingClipId = link.dataset.clipId;
            form.action = link.dataset.updateUrl;
            editMethod.disabled = false;
            editDecision.disabled = false;
            selectClipType(form.elements.namedItem('type'), link.dataset.clipType, link.dataset.clipTypeLabel);
            teamSelect.value = link.dataset.clipTeam;
            teamSelect.dispatchEvent(new Event('change', { bubbles: true }));
            playerInput.value = link.dataset.clipPlayer || '';
            const rating = form.querySelector(`input[name="rating"][value="${link.dataset.clipRating}"]`);
            if (rating) rating.checked = true;
            updateRating();
            selectClipRange(marker, range.start, range.end, available);
            showMatchMarker(marker.dataset.clipId);
            video.currentTime = range.start;
            render();
            editor.scrollIntoView({ behavior: 'smooth', block: 'start' });

            status.textContent = 'Pripremam podatke za čuvanje reza…';
            const response = await fetch(link.dataset.contextUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const context = await response.json();
            if (!response.ok) throw new Error(context.message || 'Podaci klipa nisu dostupni.');
            if (request !== openClipRequest) return;
            if (!Number.isFinite(Number(context.cutIn)) || !Number.isFinite(Number(context.cutOut))
                || !Number.isFinite(Number(context.after))) throw new Error('Podaci za rez nisu potpuni.');
            const currentWindow = seekWindow();
            if (!currentWindow || range.start < currentWindow.start || range.end > currentWindow.end) {
                throw new Error('Klip je u međuvremenu izašao iz DVR prozora.');
            }

            editingContext = {
                clock: dvrClock,
                startEpoch,
                cutIn: Number(context.cutIn),
                end: Number(context.cutOut) + Number(context.after),
            };
            render();
            approvedClipsPanel.querySelector('[data-open-clip-status]').hidden = true;
        } catch (error) {
            if (request === openClipRequest) showComboError(error.message || 'Klip nije dostupan u DVR prozoru.');
        }
    });
    editor.querySelector('[data-close-archived-clip]').addEventListener('click', () => archiveDialog.close());
    archiveDialog.addEventListener('close', () => {
        archiveVideo.pause();
        archivedHls?.destroy();
        archivedHls = null;
        delete archiveVideo.dataset.hlsUrl;
        archiveVideo.removeAttribute('src');
        archiveVideo.load();
    });
    fineTrack.addEventListener('click', event => {
        if (event.target.closest('button')) return;
        const window = seekWindow();
        if (!window) return;
        fineActive = true;
        const fine = fineWindow(window);
        const start = cut('in');
        const end = cut('out');
        const position = fine.start + fraction(event, fineTrack) * (fine.end - fine.start);
        video.currentTime = start !== null && end !== null ? clamp(position, start, end) : position;
        render();
    });
    for (const [kind, handle] of Object.entries(handles)) {
        handle.addEventListener('pointerdown', event => { dragging = kind; fineActive = true; video.pause(); handle.setPointerCapture(event.pointerId); event.preventDefault(); });
        handle.addEventListener('pointermove', event => {
            if (dragging !== kind) return;
            const window = seekWindow();
            if (!window) return;
            const fine = fineWindow(window);
            previewCut(kind, fine.start + fraction(event, fineTrack) * (fine.end - fine.start));
        });
        handle.addEventListener('pointerup', () => { dragging = null; });
        handle.addEventListener('pointercancel', () => { dragging = null; });
        handle.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            previewCut(kind, cut(kind) + (event.key === 'ArrowRight' ? 0.02 : -0.02));
        });
    }
    editor.querySelectorAll('[data-nudge]').forEach(button => button.addEventListener('click', () => {
        const [kind, delta] = button.dataset.nudge.split(':');
        if (cut(kind) !== null) previewCut(kind, cut(kind) + Number(delta));
    }));
    const finePlayButton = editor.querySelector('[data-fine-play]');
    const updatePlayButtons = () => {
        const paused = video.paused;
        finePlayButton.setAttribute('aria-label', paused ? 'Pusti prenos' : 'Pauziraj prenos');
        finePlayButton.title = paused ? 'Pusti prenos' : 'Pauziraj prenos';
        finePlayButton.querySelector('[data-play-icon]').classList.toggle('hidden', !paused);
        finePlayButton.querySelector('[data-pause-icon]').classList.toggle('hidden', paused);
        matchPlayButton.setAttribute('aria-label', paused ? 'Pusti prenos' : 'Pauziraj prenos');
        matchPlayButton.querySelector('[data-match-play-label]').textContent = paused ? 'Play' : 'Pauza';
    };
    finePlayButton.addEventListener('click', () => {
        if (video.paused) video.play().catch(() => {});
        else video.pause();
    });
    matchPlayButton.addEventListener('click', () => {
        if (video.paused) {
            fineActive = false;
            video.play().catch(() => {});
        } else video.pause();
    });
    editor.querySelectorAll('[data-match-speed]').forEach(button => button.addEventListener('click', () => {
        video.playbackRate = Number(button.dataset.matchSpeed);
        editor.querySelectorAll('[data-match-speed]').forEach(option => {
            option.setAttribute('aria-pressed', String(option === button));
        });
    }));
    video.addEventListener('play', updatePlayButtons);
    video.addEventListener('pause', updatePlayButtons);
    updatePlayButtons();
    editor.querySelectorAll('[data-fine-zoom]').forEach(button => button.addEventListener('click', () => {
        fineSpan = Number(button.dataset.fineZoom);
        fineCenter = fineActive && cut('in') !== null && cut('out') !== null
            ? (cut('in') + cut('out')) / 2 : video.currentTime;
        editor.querySelectorAll('[data-fine-zoom]').forEach(option => {
            option.setAttribute('aria-pressed', String(option === button));
        });
        render();
    }));
    editor.querySelector('[data-mark-in]').addEventListener('click', () => mark('in'));
    editor.querySelector('[data-mark-out]').addEventListener('click', () => mark('out'));
    editor.querySelector('[data-mark-pivot]').addEventListener('click', markPivot);
    document.addEventListener('keydown', event => {
        if (event.ctrlKey || event.metaKey || event.altKey || document.querySelector('dialog[open]') || ['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName) || document.activeElement?.isContentEditable) return;
        const key = event.key.toLowerCase();
        if (seekWindow() && (key === 'a' || key === 'd')) {
            event.preventDefault();
            seekMatchBy(key === 'a' ? -2 : 2);
            return;
        }
        if (seekWindow() && (key === 'z' || key === 'x')) {
            event.preventDefault();
            seekFrameBy(key === 'z' ? -1 : 1);
            return;
        }
        if (event.repeat) return;
        if (event.code === 'Space' || event.key === ' ') {
            event.preventDefault();
            finePlayButton.click();
            return;
        }
        if (key === 'f' && !savingRequest) {
            event.preventDefault();
            clearSelectedClip(true);
            return;
        }
        if (key === 'w') {
            const start = cut('in');
            const end = cut('out');
            const available = seekWindow();
            if (available && start !== null && end !== null && end > start && start >= available.start && end <= available.end) {
                event.preventDefault();
                fineActive = true;
                fineCenter = start;
                video.currentTime = start;
                video.play().catch(() => {});
                render();
            }
            return;
        }
        if (key === 'q') mark('in');
        if (key === 'e') mark('out');
        if (key === 'c' || key === 'p') markPivot();
    });
    const notifyClip = (message, failed = false) => {
        const toast = document.createElement('div');
        toast.setAttribute('role', failed ? 'alert' : 'status');
        toast.className = `fixed right-4 top-4 z-[100] max-w-sm rounded-xl border px-4 py-3 text-sm font-semibold shadow-[0_16px_45px_rgba(0,0,0,0.45)] ${failed ? 'border-rose-400/50 bg-[#291322] text-rose-100' : 'border-[#c8ff45]/40 bg-[#1b1429] text-[#e2ffad]'}`;
        toast.textContent = message;
        document.body.append(toast);
        window.setTimeout(() => toast.remove(), 5000);
    };
    let activeClipPanelTab = 'finish';
    const showClipPanelTab = (tab) => {
        activeClipPanelTab = tab;
        approvedClipsPanel?.querySelectorAll('[data-clip-panel-tab]').forEach(button => {
            const selected = button.dataset.clipPanelTab === tab;
            button.setAttribute('aria-selected', String(selected));
            button.tabIndex = selected ? 0 : -1;
            button.classList.toggle('bg-[#c8ff45]', selected);
            button.classList.toggle('text-[#171321]', selected);
            button.classList.toggle('text-[#b9afc9]', !selected);
            button.classList.toggle('hover:text-white', !selected);
        });
        approvedClipsPanel?.querySelectorAll('[data-clip-panel]').forEach(panel => {
            const hidden = panel.dataset.clipPanel !== tab;
            panel.hidden = hidden;
            panel.classList.toggle('hidden', hidden);
        });
        const openClipStatus = approvedClipsPanel?.querySelector('[data-open-clip-status]');
        if (openClipStatus) openClipStatus.hidden = true;
    };
    approvedClipsPanel?.addEventListener('click', event => {
        const tab = event.target.closest('[data-clip-panel-tab]');
        if (tab) showClipPanelTab(tab.dataset.clipPanelTab);
    });
    approvedClipsPanel?.addEventListener('keydown', event => {
        const tab = event.target.closest('[data-clip-panel-tab]');
        if (!tab || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const tabs = [...approvedClipsPanel.querySelectorAll('[data-clip-panel-tab]')];
        const index = tabs.indexOf(tab);
        const nextIndex = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
            : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
        const next = tabs[nextIndex];
        showClipPanelTab(next.dataset.clipPanelTab);
        next.focus();
    });
    showClipPanelTab(activeClipPanelTab);
    let approvedClipsMarkup = approvedClipsPanel?.innerHTML;
    let refreshingClips = false;
    let refreshAgain = false;
    const refreshApprovedClips = async () => {
        if (refreshingClips) {
            refreshAgain = true;
            return;
        }
        refreshingClips = true;
        try {
            const response = await fetch(window.location.href, {
                headers: { Accept: 'text/html' },
                cache: 'no-store',
            });
            if (!response.ok || response.redirected) return;
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const refreshedPanel = page.querySelector('.event-detail-clips');
            if (!refreshedPanel || !page.querySelector('[data-match-track]')) return;
            if (approvedClipsPanel && refreshedPanel.innerHTML !== approvedClipsMarkup) {
                approvedClipsMarkup = refreshedPanel.innerHTML;
                approvedClipsPanel.replaceChildren(...refreshedPanel.childNodes);
                showClipPanelTab(activeClipPanelTab);
            }

            const refreshedMarkers = [...page.querySelectorAll('[data-match-marker]')];
            const currentMarkers = new Map(markers.map(marker => [marker.dataset.clipId, marker]));
            const refreshedIds = new Set(refreshedMarkers.map(marker => marker.dataset.clipId));
            markers.filter(marker => !refreshedIds.has(marker.dataset.clipId)).forEach(marker => marker.remove());
            markers.length = 0;
            refreshedMarkers.forEach(marker => {
                const current = currentMarkers.get(marker.dataset.clipId);
                if (current) {
                    current.title = marker.title;
                    current.setAttribute('aria-label', marker.getAttribute('aria-label'));
                    current.className = marker.className;
                    Object.keys(current.dataset).forEach(key => { delete current.dataset[key]; });
                    Object.assign(current.dataset, marker.dataset);
                    markers.push(current);
                } else {
                    matchTrack.append(marker);
                    markers.push(marker);
                }
            });
            showMatchMarker(markers.some(marker => marker.dataset.clipId === visibleMarkerClipId) ? visibleMarkerClipId : null);
            render();
        } finally {
            refreshingClips = false;
            if (refreshAgain) {
                refreshAgain = false;
                void refreshApprovedClips().catch(() => {});
            }
        }
    };
    const metadataDialog = document.querySelector('[data-clip-metadata-dialog]');
    const metadataForm = metadataDialog?.querySelector('[data-clip-metadata-form]');
    const metadataError = metadataDialog?.querySelector('[data-clip-metadata-error]');
    const metadataVideo = metadataDialog?.querySelector('[data-metadata-video]');
    const metadataMuteButton = metadataDialog?.querySelector('[data-metadata-mute]');
    const metadataVolume = metadataDialog?.querySelector('[data-metadata-volume]');
    const metadataTimeline = metadataDialog?.querySelector('[data-metadata-timeline]');
    const metadataTrimIn = metadataDialog?.querySelector('[data-metadata-trim-in]');
    const metadataTrimOut = metadataDialog?.querySelector('[data-metadata-trim-out]');
    const metadataPivotInput = metadataDialog?.querySelector('[data-metadata-pivot-input]');
    let metadataDuration = 0;
    let metadataOffset = 0;
    let metadataIn = 0;
    let metadataOut = 0;
    let metadataPivot = null;
    let metadataDragging = null;
    let metadataFrameSeconds = 0.02;
    let metadataLastFrameTime = null;
    if (metadataVideo?.requestVideoFrameCallback) {
        const observeMetadataFrame = (_, frame) => {
            if (metadataLastFrameTime !== null) {
                const seconds = Math.abs(frame.mediaTime - metadataLastFrameTime);
                if (seconds >= 0.008 && seconds <= 0.1) metadataFrameSeconds = seconds;
            }
            metadataLastFrameTime = frame.mediaTime;
            metadataVideo.requestVideoFrameCallback(observeMetadataFrame);
        };
        metadataVideo.requestVideoFrameCallback(observeMetadataFrame);
    }
    const metadataTime = seconds => {
        const centiseconds = Math.max(0, Math.round(seconds * 100));
        return `${String(Math.floor(centiseconds / 6000)).padStart(2, '0')}:${String(Math.floor(centiseconds % 6000 / 100)).padStart(2, '0')}.${String(centiseconds % 100).padStart(2, '0')}`;
    };
    const renderMetadataTimeline = () => {
        if (!metadataDuration) return;
        const percentage = seconds => `${seconds / metadataDuration * 100}%`;
        metadataTrimIn.value = metadataIn.toFixed(2);
        metadataTrimOut.value = metadataOut.toFixed(2);
        metadataPivotInput.value = metadataPivot === null || metadataPivot < metadataIn || metadataPivot > metadataOut
            ? '' : String(Math.round((metadataPivot - metadataIn) * 1000));
        metadataDialog.querySelector('[data-metadata-selection]').style.left = percentage(metadataIn);
        metadataDialog.querySelector('[data-metadata-selection]').style.width = percentage(metadataOut - metadataIn);
        metadataDialog.querySelector('[data-metadata-playhead]').style.left = percentage(clamp((metadataVideo.currentTime || metadataOffset) - metadataOffset, 0, metadataDuration));
        const pivotMarker = metadataDialog.querySelector('[data-metadata-pivot-marker]');
        pivotMarker.hidden = metadataPivot === null;
        if (metadataPivot !== null) pivotMarker.style.left = percentage(metadataPivot);
        for (const edge of ['in', 'out']) {
            const handle = metadataDialog.querySelector(`[data-metadata-handle="${edge}"]`);
            const value = edge === 'in' ? metadataIn : metadataOut;
            handle.style.left = percentage(value);
            handle.setAttribute('aria-valuemin', String(edge === 'in' ? 0 : metadataIn + 0.02));
            handle.setAttribute('aria-valuemax', String(edge === 'in' ? metadataOut - 0.02 : metadataDuration));
            handle.setAttribute('aria-valuenow', String(value));
            handle.setAttribute('aria-valuetext', metadataTime(value));
        }
        metadataDialog.querySelector('[data-metadata-current]').textContent = metadataTime(clamp((metadataVideo.currentTime || metadataOffset) - metadataOffset, 0, metadataDuration));
        metadataDialog.querySelector('[data-metadata-duration]').textContent = metadataTime(metadataDuration);
        metadataDialog.querySelector('[data-metadata-in-label]').textContent = metadataTime(metadataIn);
        metadataDialog.querySelector('[data-metadata-out-label]').textContent = metadataTime(metadataOut);
        metadataDialog.querySelector('[data-metadata-pivot-label]').textContent = metadataPivot === null ? '--:--' : metadataTime(metadataPivot);
        metadataDialog.querySelector('[data-metadata-trim-status]').textContent = `${metadataTime(metadataOut - metadataIn)} izabrano`;
    };
    const setMetadataEdge = (edge, seconds, previewFrame = false) => {
        const value = Math.round(seconds * 100) / 100;
        if (edge === 'in') metadataIn = clamp(value, 0, metadataOut - 0.02);
        else metadataOut = clamp(value, metadataIn + 0.02, metadataDuration);
        if (previewFrame && metadataVideo.readyState >= HTMLMediaElement.HAVE_METADATA) {
            metadataVideo.currentTime = metadataOffset + (edge === 'in' ? metadataIn : Math.max(metadataIn, metadataOut - metadataFrameSeconds));
        }
        renderMetadataTimeline();
    };
    const metadataPosition = clientX => clamp((clientX - metadataTimeline.getBoundingClientRect().left) / metadataTimeline.clientWidth * metadataDuration, 0, metadataDuration);
    metadataDialog?.querySelectorAll('[data-metadata-handle]').forEach(handle => {
        handle.addEventListener('pointerdown', event => {
            metadataDragging = handle.dataset.metadataHandle;
            metadataVideo.pause();
            if (metadataVideo.readyState >= HTMLMediaElement.HAVE_METADATA) {
                metadataVideo.currentTime = metadataOffset + (metadataDragging === 'in' ? metadataIn : Math.max(metadataIn, metadataOut - metadataFrameSeconds));
            }
            handle.setPointerCapture(event.pointerId);
            event.preventDefault();
        });
        handle.addEventListener('pointermove', event => {
            if (metadataDragging === handle.dataset.metadataHandle) setMetadataEdge(metadataDragging, metadataPosition(event.clientX), true);
        });
        handle.addEventListener('pointerup', event => {
            if (metadataDragging === handle.dataset.metadataHandle) setMetadataEdge(metadataDragging, metadataPosition(event.clientX), true);
            metadataDragging = null;
        });
        handle.addEventListener('pointercancel', () => { metadataDragging = null; });
        handle.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
            event.preventDefault();
            metadataVideo.pause();
            setMetadataEdge(handle.dataset.metadataHandle, (handle.dataset.metadataHandle === 'in' ? metadataIn : metadataOut) + (event.key === 'ArrowRight' ? metadataFrameSeconds : -metadataFrameSeconds), true);
        });
    });
    metadataTimeline?.addEventListener('pointerdown', event => {
        if (event.target.closest('[data-metadata-handle]')) return;
        metadataDialog.focus({ preventScroll: true });
        metadataVideo.currentTime = metadataOffset + metadataPosition(event.clientX);
        renderMetadataTimeline();
    });
    metadataDialog?.querySelectorAll('[data-metadata-mark]').forEach(button => button.addEventListener('click', () => {
        setMetadataEdge(button.dataset.metadataMark, metadataVideo.currentTime - metadataOffset);
    }));
    metadataDialog?.querySelector('[data-metadata-pivot]')?.addEventListener('click', () => {
        metadataPivot = Math.round((metadataVideo.currentTime - metadataOffset) * 1000) / 1000;
        renderMetadataTimeline();
    });
    const metadataPlayButton = metadataDialog?.querySelector('[data-metadata-play]');
    const toggleMetadataPlayback = () => {
        if (metadataVideo.paused) void metadataVideo.play().catch(() => {});
        else metadataVideo.pause();
    };
    metadataPlayButton?.addEventListener('click', toggleMetadataPlayback);
    const updateMetadataPlayback = () => {
        metadataDialog.querySelector('[data-metadata-play-label]').textContent = metadataVideo.paused ? 'Play' : 'Pauza';
    };
    metadataVideo?.addEventListener('play', updateMetadataPlayback);
    metadataVideo?.addEventListener('pause', updateMetadataPlayback);
    metadataVideo?.addEventListener('pointerdown', () => metadataDialog.focus({ preventScroll: true }));
    if (metadataVideo && metadataMuteButton && metadataVolume) {
        let lastAudibleVolume = 0.3;
        metadataVideo.volume = lastAudibleVolume;
        const updateMetadataVolume = () => {
            if (metadataVideo.volume > 0) lastAudibleVolume = metadataVideo.volume;
            const audible = !metadataVideo.muted && metadataVideo.volume > 0;
            metadataMuteButton.setAttribute('aria-label', audible ? 'Isključi zvuk' : 'Uključi zvuk');
            metadataMuteButton.setAttribute('aria-pressed', String(audible));
            metadataMuteButton.title = audible ? 'Isključi zvuk' : 'Uključi zvuk';
            metadataMuteButton.querySelector('[data-metadata-volume-wave]').classList.toggle('hidden', !audible);
            metadataMuteButton.querySelector('[data-metadata-volume-slash]').classList.toggle('hidden', audible);
            metadataVolume.value = String(Math.round(metadataVideo.volume * 100));
        };
        metadataMuteButton.addEventListener('click', () => {
            if (metadataVideo.muted || metadataVideo.volume === 0) {
                if (metadataVideo.volume === 0) metadataVideo.volume = lastAudibleVolume;
                metadataVideo.muted = false;
            } else {
                metadataVideo.muted = true;
            }
            updateMetadataVolume();
        });
        metadataVolume.addEventListener('input', () => {
            metadataVideo.volume = Number(metadataVolume.value) / 100;
            metadataVideo.muted = metadataVideo.volume === 0;
            updateMetadataVolume();
        });
        metadataVideo.addEventListener('volumechange', updateMetadataVolume);
        updateMetadataVolume();
    }
    const seekMetadataVideo = seconds => {
        metadataVideo.pause();
        metadataVideo.currentTime = clamp(metadataVideo.currentTime + seconds, metadataOffset, metadataOffset + metadataDuration);
        renderMetadataTimeline();
    };
    metadataDialog?.querySelectorAll('[data-metadata-step]').forEach(button => button.addEventListener('click', () => {
        const seconds = Number(button.dataset.metadataStep);
        seekMetadataVideo(Math.abs(seconds) === 0.02 ? Math.sign(seconds) * metadataFrameSeconds : seconds);
    }));
    const setMetadataSpeed = speed => {
        metadataVideo.playbackRate = speed;
        metadataDialog.querySelectorAll('[data-metadata-speed]').forEach(button => {
            button.setAttribute('aria-pressed', String(Number(button.dataset.metadataSpeed) === speed));
        });
    };
    metadataDialog?.querySelectorAll('[data-metadata-speed]').forEach(button => button.addEventListener('click', () => {
        setMetadataSpeed(Number(button.dataset.metadataSpeed));
    }));
    document.addEventListener('keydown', event => {
        const target = event.target;
        const editingField = target?.isContentEditable || ['SELECT', 'TEXTAREA'].includes(target?.tagName)
            || (target?.tagName === 'INPUT' && target.type !== 'range');
        if (!metadataDialog?.open || event.ctrlKey || event.metaKey || event.altKey || editingField) return;
        const key = event.key.toLowerCase();
        if (![' ', 'q', 'e', 'c', 'z', 'x', 'a', 'd', 's'].includes(key)) return;
        if (event.repeat && [' ', 'q', 'e', 'c', 's'].includes(key)) return;
        if (key !== 's' && metadataTrimIn.disabled) return;
        event.preventDefault();
        if (key === ' ') toggleMetadataPlayback();
        if (key === 'q') setMetadataEdge('in', metadataVideo.currentTime - metadataOffset);
        if (key === 'e') setMetadataEdge('out', metadataVideo.currentTime - metadataOffset);
        if (key === 'c') {
            metadataPivot = Math.round((metadataVideo.currentTime - metadataOffset) * 1000) / 1000;
            renderMetadataTimeline();
        }
        if (key === 'z' || key === 'x') seekMetadataVideo((key === 'z' ? -1 : 1) * metadataFrameSeconds);
        if (key === 'a' || key === 'd') seekMetadataVideo(key === 'a' ? -2 : 2);
        if (key === 's' && !metadataForm.querySelector('[data-metadata-save]').disabled) {
            metadataForm.requestSubmit(metadataForm.querySelector('[data-metadata-save]'));
        }
    }, true);
    metadataVideo?.addEventListener('timeupdate', renderMetadataTimeline);
    metadataVideo?.addEventListener('seeked', renderMetadataTimeline);
    metadataVideo?.addEventListener('loadedmetadata', () => {
        if (metadataOffset > 0) metadataVideo.currentTime = metadataOffset;
        renderMetadataTimeline();
    });
    metadataDialog?.addEventListener('close', () => {
        metadataVideo.pause();
        setMetadataSpeed(1);
        metadataVideo.removeAttribute('src');
        metadataVideo.load();
    });
    metadataDialog?.querySelectorAll('[data-close-clip-metadata]').forEach(button => {
        button.addEventListener('click', () => metadataDialog.close());
    });
    approvedClipsPanel?.addEventListener('click', async event => {
        const editButton = event.target.closest('[data-edit-clip]');
        if (editButton) {
            metadataForm.action = editButton.dataset.updateUrl;
            metadataDialog.querySelector('[data-clip-metadata-title]').textContent = editButton.dataset.clipTitle;
            selectClipType(metadataForm.elements.namedItem('type'), editButton.dataset.clipType, editButton.dataset.clipTypeLabel);
            populateManualClipFields(editButton.dataset);
            const metadataTeam = metadataForm.elements.namedItem('team_name');
            metadataTeam.value = editButton.dataset.clipTeam;
            metadataTeam.dispatchEvent(new Event('change', { bubbles: true }));
            metadataForm.elements.namedItem('player_name').value = editButton.dataset.clipPlayer || '';
            metadataForm.elements.namedItem('rating').value = editButton.dataset.clipRating || '5';
            metadataDuration = Number(editButton.dataset.duration) || 0;
            metadataFrameSeconds = 0.02;
            metadataLastFrameTime = null;
            setMetadataSpeed(1);
            metadataOffset = Number(editButton.dataset.sourceOffset) || 0;
            metadataIn = 0;
            metadataOut = metadataDuration;
            metadataPivot = editButton.dataset.pivotMs === '' ? null : Number(editButton.dataset.pivotMs) / 1000;
            const canTrim = Boolean(editButton.dataset.videoUrl && metadataDuration > 0);
            metadataDialog.querySelector('[data-metadata-timeline-panel]').hidden = !canTrim;
            metadataDialog.querySelector('[data-metadata-no-video]').hidden = canTrim;
            metadataVideo.hidden = !canTrim;
            metadataTrimIn.disabled = !canTrim;
            metadataTrimOut.disabled = !canTrim;
            metadataPivotInput.disabled = !canTrim;
            if (canTrim) {
                metadataVideo.src = editButton.dataset.videoUrl;
                metadataVideo.load();
                renderMetadataTimeline();
            }
            metadataError.hidden = true;
            metadataError.textContent = '';
            metadataDialog.querySelector('[data-metadata-save-status]').hidden = true;
            metadataDialog.showModal();
            metadataDialog.focus({ preventScroll: true });
            return;
        }

        const deleteButton = event.target.closest('[data-delete-clip]');
        if (!deleteButton || !window.confirm(`Obrisati klip „${deleteButton.dataset.clipTitle}“?`)) return;
        deleteButton.disabled = true;
        try {
            const response = await fetch(deleteButton.dataset.deleteUrl, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.message || 'Klip nije mogao da se obriše.');
            await refreshApprovedClips();
            notifyClip(result.message || 'Klip je obrisan.');
        } catch (error) {
            notifyClip(error.message || 'Klip nije mogao da se obriše.', true);
        } finally {
            deleteButton.disabled = false;
        }
    });
    metadataForm?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!metadataPivotInput.disabled && metadataPivot !== null && (metadataPivot < metadataIn || metadataPivot > metadataOut)) {
            metadataError.textContent = 'Pivot je van izabranog reza. Postavite ga ponovo ili proširite rez.';
            metadataError.hidden = false;
            return;
        }
        const saveButton = metadataForm.querySelector('button[type="submit"]');
        saveButton.disabled = true;
        metadataError.hidden = true;
        metadataVideo.pause();
        const saveStatus = metadataDialog.querySelector('[data-metadata-save-status]');
        saveStatus.textContent = !metadataTrimIn.disabled && (metadataIn > 0 || metadataOut < metadataDuration)
            ? 'Čuvam klip bez gubitka kvaliteta…' : 'Čuvam izmene…';
        saveStatus.hidden = false;
        try {
            const response = await fetch(metadataForm.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(metadataForm),
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Podaci nisu sačuvani.');
            const savedType = metadataForm.elements.namedItem('type');
            selectClipType(form.elements.namedItem('type'), savedType.value, savedType.selectedOptions[0]?.textContent);
            metadataDialog.close();
            await refreshApprovedClips();
            notifyClip(result.message || 'Podaci o klipu su sačuvani.');
        } catch (error) {
            metadataError.textContent = error.message || 'Podaci nisu sačuvani.';
            metadataError.hidden = false;
        } finally {
            saveButton.disabled = false;
            saveStatus.hidden = true;
        }
    });
    if (editor.dataset.reverbKey) {
        window.Pusher = Pusher;
        const echo = new Echo({
            broadcaster: 'reverb',
            key: editor.dataset.reverbKey,
            wsHost: editor.dataset.reverbHost,
            wsPort: Number(editor.dataset.reverbPort),
            wssPort: Number(editor.dataset.reverbPort),
            forceTLS: editor.dataset.reverbScheme === 'https',
            enabledTransports: ['ws', 'wss'],
            auth: { headers: { 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value } },
        });
        const refreshTimeline = () => { void refreshApprovedClips().catch(() => {}); };
        echo.connector.pusher.connection.bind('connected', refreshTimeline);
        echo.private(`events.${editor.dataset.eventId}.clips`).listen('.clips.changed', refreshTimeline);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshTimeline();
        });
        window.addEventListener('online', refreshTimeline);
    }
    const watchClip = async (url) => {
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Status nije dostupan.');
            const result = await response.json();
            if (result.status === 'approved') {
                notifyClip('Klip je obrađen i sačuvan.');
                void refreshApprovedClips().catch(() => {});
                return;
            }
            if (result.status === 'failed') {
                notifyClip(result.error || 'Klip nije mogao da se obradi.', true);
                return;
            }
        } catch {
            // Kratki prekid mreže ne prekida obradu klipa.
        }
        window.setTimeout(() => watchClip(url), 2000);
    };
    const resumeAfterSave = outTime => {
        video.pause();
        resetEditingClip();
        inputs.in.value = '';
        inputs.out.value = '';
        preciseInputs.in.value = '';
        preciseInputs.out.value = '';
        preciseEndEpoch.value = '';
        pivotMediaTime = null;
        pivotInput.value = '';
        occurredAt.value = '';
        playerInput.value = '';
        selectedApprovedMarker = false;
        showMatchMarker(null);
        fineActive = false;
        const available = seekWindow();
        if (available && Number.isFinite(outTime)) {
            video.currentTime = clamp(outTime, available.start, available.end);
        }
        fineCenter = video.currentTime;
    };
    form.addEventListener('submit', async event => {
        if (editingClipId) {
            const contextRange = editingContext && contextCutRange(
                cut('in'), cut('out'), editingContext.clock,
                editingContext.startEpoch, editingContext.cutIn, editingContext.end,
            );
            if (submit.disabled || !contextRange) {
                event.preventDefault();
                if (!submit.disabled) notifyClip('Izabrani rez izlazi iz sačuvanog originalnog snimka.', true);
                return;
            }
            event.preventDefault();
            if (savingRequest) return;
            const outTime = cut('out');
            const originalIn = inputs.in.value;
            const originalOut = inputs.out.value;
            inputs.in.value = String(contextRange.cutIn);
            inputs.out.value = String(contextRange.cutOut);
            const body = new FormData(form);
            inputs.in.value = originalIn;
            inputs.out.value = originalOut;
            savingRequest = true;
            render();
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                if (!response.ok) {
                    const result = await response.json().catch(() => ({}));
                    throw new Error(Object.values(result.errors ?? {}).flat()[0] ?? result.message ?? 'Klip nije mogao da se sačuva.');
                }
                resumeAfterSave(outTime);
                notifyClip('Klip je sačuvan. Nastavite rez od kraja klipa.');
                void refreshApprovedClips().catch(() => {});
            } catch (error) {
                notifyClip(error.message || 'Klip nije mogao da se sačuva.', true);
            } finally {
                savingRequest = false;
                render();
            }
            return;
        }
        event.preventDefault();
        if (submit.disabled || !occurredAt.value || savingRequest) return;
        const outTime = cut('out');
        savingRequest = true;
        const clipClock = cut('in') === null ? null : scoreboardTime(cut('in'));
        syncedMinuteInput.value = editor.dataset.eventSport === 'football' && clipClock !== null
            ? String(Math.floor(clipClock / 60)) : '';
        const body = new FormData(form);
        render();
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            const result = await response.json();
            if (!response.ok) {
                const message = Object.values(result.errors ?? {}).flat()[0] ?? result.message ?? 'Klip nije mogao da se sačuva.';
                throw new Error(message);
            }
            resumeAfterSave(outTime);
            void watchClip(result.status_url);
        } catch (error) {
            notifyClip(error.message || 'Klip nije mogao da se sačuva.', true);
        } finally {
            savingRequest = false;
            render();
        }
    });
    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (!submit.disabled && !savingRequest) form.requestSubmit();
        }
    });
    for (const name of ['loadedmetadata', 'durationchange', 'timeupdate', 'progress']) video.addEventListener(name, render);
    video.addEventListener('seeked', () => { if (!fineActive) fineCenter = video.currentTime; render(); });
    video.addEventListener('play', () => {
        const start = cut('in');
        const end = cut('out');
        if (fineActive && start !== null && end !== null && (video.currentTime < start || video.currentTime >= end)) {
            video.currentTime = start;
        }
    });
    video.addEventListener('timeupdate', () => {
        const end = cut('out');
        if (fineActive && !video.paused && cut('in') !== null && end !== null && video.currentTime >= end) {
            video.pause();
            video.currentTime = end;
        }
    });
    video.addEventListener('canplay', () => {
        if (autoplayAttempted) return;
        autoplayAttempted = true;
        if (video.paused && !fineActive) video.play().catch(() => {});
    });
    video.addEventListener('error', () => {
        if (sourceKind !== 'hls' || !isMimirPreview() || previewReady) {
            showStreamError(sourceKind === 'context' ? 'Sačuvani snimak klipa nije dostupan.' : 'Prenos nije dostupan. Proverite URL i pristup streamu.');
        }
    });
    if (sourceKind === 'hls' && isMimirPreview()) {
        waitForMimirPreview();
        void checkMimirPreview();
    } else if (sourceKind === 'hls') attachHlsVideo(video, showStreamError).then(instance => { hls = instance; render(); });
    else if (video.readyState === 0 && video.networkState === HTMLMediaElement.NETWORK_EMPTY) video.load();
    window.setInterval(() => { void checkMimirPreview(); }, 2000);
    render();
}
