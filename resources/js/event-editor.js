import { attachHlsVideo } from './hls-video.js';

const editor = document.querySelector('[data-event-editor]');
const form = document.querySelector('[data-manual-clip-form]');

if (editor && form) {
    const video = editor.querySelector('[data-event-video]');
    const status = editor.querySelector('[data-stream-status]');
    const sourceInput = form.querySelector('[data-source-video-input]');
    const sourceSelector = document.querySelector('[data-source-selector]');
    const selectedSource = sourceSelector?.querySelector('[data-selected-source]');
    const sourceButtons = [...(sourceSelector?.querySelectorAll('[data-video-source]') ?? [])];
    const matchTimeline = editor.querySelector('[data-match-timeline]');
    const matchTrack = editor.querySelector('[data-match-track]');
    const matchRuler = editor.querySelector('[data-match-ruler]');
    const matchGrid = editor.querySelector('[data-match-grid]');
    const matchDvr = editor.querySelector('[data-match-dvr]');
    const matchPlayhead = editor.querySelector('[data-match-playhead]');
    const matchNotice = editor.querySelector('[data-match-notice]');
    const kickoffButton = editor.querySelector('[data-send-kickoff]');
    const kickoffStatus = editor.querySelector('[data-kickoff-status]');
    const archiveDialog = editor.querySelector('[data-archived-clip-dialog]');
    const archiveVideo = editor.querySelector('[data-archived-clip-video]');
    const markers = [...editor.querySelectorAll('[data-match-marker]')];
    const approvedClipsPanel = document.querySelector('[aria-labelledby="approved-heading"]');
    const openClipStatus = document.querySelector('[data-open-clip-status]');
    const fineTrack = editor.querySelector('[data-fine-track]');
    const fineRuler = editor.querySelector('[data-fine-ruler]');
    const fineGrid = editor.querySelector('[data-fine-grid]');
    const fineSelection = editor.querySelector('[data-fine-selection]');
    const finePlayhead = editor.querySelector('[data-fine-playhead]');
    const handles = { in: editor.querySelector('[data-fine-in]'), out: editor.querySelector('[data-fine-out]') };
    const inputs = { in: form.querySelector('[data-cut-in-input]'), out: form.querySelector('[data-cut-out-input]') };
    const occurredAt = form.querySelector('[data-occurred-at-input]');
    const submit = form.querySelector('[data-submit-cut]');
    const streamMinute = form.querySelector('[data-manual-stream-minute]');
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
    playerInput.addEventListener('focus', renderPlayerOptions);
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
    loadPlayers(true);
    const ratingStars = [...form.querySelectorAll('[data-manual-rating-star]')];
    const updateRating = () => {
        const rating = Number(form.querySelector('input[name="rating"]:checked')?.value || 0);
        form.querySelector('[data-manual-rating-count]').textContent = `${rating}/10`;
        ratingStars.forEach(star => {
            star.classList.toggle('text-[#c8ff45]', Number(star.dataset.manualRatingStar) <= rating);
            star.classList.toggle('text-[#756584]', Number(star.dataset.manualRatingStar) > rating);
        });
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
    let archivedHls = null;
    let autoplayAttempted = false;
    let anchor = null;
    let fineCenter = null;
    let fineSpan = 60;
    let dragging = null;
    let fineActive = false;
    let selectedApprovedMarker = false;
    let openClipRequest = 0;
    let rulerMax = null;
    let rulerWidth = null;
    let savingRequest = false;
    const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
    const format = (n) => {
        const s = Math.max(0, Math.floor(Number(n) || 0));
        return [Math.floor(s / 3600), Math.floor(s % 3600 / 60), s % 60].map(v => String(v).padStart(2, '0')).join(':');
    };
    const formatPosition = (n) => {
        const seconds = Math.max(0, Math.floor(Number(n) || 0));
        return `${String(Math.floor(seconds / 60)).padStart(2, '0')}:${String(seconds % 60).padStart(2, '0')}`;
    };
    const seekWindow = () => video.seekable.length
        ? { start: video.seekable.start(0), end: video.seekable.end(video.seekable.length - 1) } : null;
    const rememberTime = () => {
        if (sourceKind !== 'hls') return;
        const date = hls?.playingDate;
        if (date instanceof Date && Number.isFinite(date.getTime())) {
            anchor = { media: video.currentTime, epoch: date.getTime() };
        }
    };
    const epoch = (media) => sourceKind === 'mp4' && Number.isFinite(kickoff)
        ? kickoff + (sourceOffset + media) * 1000
        : anchor
        ? anchor.epoch + (media - anchor.media) * 1000
        : Date.now() - Math.max(0, (seekWindow()?.end ?? media) - media) * 1000;
    const usesStreamTime = () => sourceKind === 'hls' && sourceUrl.includes('/live-preview/');
    const matchTime = (media) => sourceKind === 'mp4' ? sourceOffset + media
        : usesStreamTime() ? media
        : Number.isFinite(kickoff) && anchor ? (epoch(media) - kickoff) / 1000 : media;
    const mediaTime = (match) => sourceKind === 'mp4' ? match - sourceOffset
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

            kickoffStatus.textContent = `${period}. poluvreme · ${format(result.sec)} strima · ${frameUtc.slice(11, 19)} UTC`;
            if (period === 1) {
                kickoffButton.dataset.period = '2';
                kickoffButton.textContent = 'Kickoff · 2. poluvreme';
                kickoffButton.disabled = false;
            } else {
                kickoffButton.textContent = 'Kickoff poslat';
            }
        } catch (error) {
            kickoffStatus.textContent = error.message;
            kickoffButton.disabled = false;
        }
    });
    const cut = (kind) => inputs[kind].value === '' ? null : Number(inputs[kind].value);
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
        streamMinute.textContent = video.readyState >= HTMLMediaElement.HAVE_METADATA && window && window.end > window.start
            ? formatPosition((sourceKind === 'mp4' ? sourceOffset : 0) + video.currentTime) : '—';
        if (!window || window.end <= window.start) return;
        status.textContent = sourceKind === 'mp4' ? 'MP4 snimak je povezan.'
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
        editor.querySelector('[data-fine-window-label]').textContent = format(Math.max(0, matchTime(fine.start))) + ' – ' + format(Math.max(0, matchTime(fine.end)));
        finePlayhead.style.left = clamp((video.currentTime - fine.start) / span, 0, 1) * 100 + '%';
        for (const kind of ['in', 'out']) {
            const value = cut(kind);
            handles[kind].hidden = value === null || value < fine.start || value > fine.end;
            if (!handles[kind].hidden) handles[kind].style.left = (value - fine.start) / span * 100 + '%';
        }
        const start = cut('in');
        const end = cut('out');
        fineSelection.hidden = start === null || end === null || end < fine.start || start > fine.end;
        if (!fineSelection.hidden) {
            const left = clamp((start - fine.start) / span, 0, 1);
            const right = clamp((end - fine.start) / span, 0, 1);
            fineSelection.style.left = left * 100 + '%';
            fineSelection.style.width = (right - left) * 100 + '%';
        }
        editor.querySelector('[data-fine-cut-in-label]').textContent = start === null ? '--:--' : format(Math.max(0, matchTime(start)));
        editor.querySelector('[data-fine-cut-out-label]').textContent = end === null ? '--:--' : format(Math.max(0, matchTime(end)));
        const valid = start !== null && end !== null && end > start && end - start <= 65535;
        form.querySelector('[data-cut-summary]').textContent = valid
            ? 'Trajanje ' + format(end - start) + (selectedApprovedMarker ? ' · Sačuvajte kao novi klip' : ' · Spremno za čuvanje')
            : 'Označite početak i kraj reza.';
        submit.textContent = selectedApprovedMarker ? 'Sačuvaj kao novi klip' : 'Sačuvaj odobren klip';
        submit.disabled = !valid || savingRequest;
    }
    const setCut = (kind, seconds) => {
        const window = seekWindow();
        if (!window) return null;
        const value = Math.round(clamp(seconds, window.start, window.end));
        if (kind === 'in' && cut('out') !== null && value >= cut('out')) return null;
        if (kind === 'out' && cut('in') !== null && value <= cut('in')) return null;
        if (!fineActive) fineCenter = video.currentTime;
        fineActive = true;
        inputs[kind].value = String(value);
        if (kind === 'out') occurredAt.value = new Date(epoch(value)).toISOString();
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
        return setCut(kind, kind === 'in' ? Math.floor(video.currentTime) : Math.ceil(video.currentTime));
    };
    const switchSource = async (button) => {
        if (button.dataset.url === sourceUrl && button.dataset.kind === sourceKind && Number(button.dataset.offset) === sourceOffset) return;
        video.pause();
        hls?.destroy();
        hls = null;
        anchor = null;
        sourceKind = button.dataset.kind;
        sourceOffset = Number(button.dataset.offset) || 0;
        sourceUrl = button.dataset.url;
        sourceInput.value = sourceUrl;
        inputs.in.value = '';
        inputs.out.value = '';
        occurredAt.value = '';
        fineActive = false;
        fineCenter = null;
        selectedApprovedMarker = false;
        autoplayAttempted = false;
        video.removeAttribute('src');
        delete video.dataset.hlsUrl;
        video.load();
        matchTimeline.hidden = sourceKind === 'mp4';
        sourceButtons.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
        if (selectedSource) selectedSource.textContent = button.textContent.trim();
        if (sourceKind === 'hls') {
            video.dataset.hlsUrl = sourceUrl;
            hls = await attachHlsVideo(video, showStreamError);
        } else {
            video.src = sourceUrl;
            video.load();
        }
        render();
    };
    sourceButtons.forEach(button => button.addEventListener('click', () => {
        sourceSelector.open = false;
        openClipRequest += 1;
        openClipStatus.hidden = true;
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
    editor.querySelector('[data-go-live]').addEventListener('click', () => {
        const window = seekWindow();
        clearMatchNotice();
        fineActive = false;
        if (window) video.currentTime = window.end;
    });
    matchTrack.addEventListener('click', event => {
        if (event.target.closest('[data-match-marker]')) return;
        const window = seekWindow();
        if (!window) return;
        clearMatchNotice();
        fineActive = false;
        video.currentTime = clamp(mediaTime(fraction(event, matchTrack) * Number(matchTrack.getAttribute('aria-valuemax')) * 60), window.start, window.end);
        fineCenter = video.currentTime;
        render();
    });
    matchTrack.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        const window = seekWindow();
        if (!window) return;
        event.preventDefault();
        clearMatchNotice();
        fineActive = false;
        video.currentTime = clamp(video.currentTime + (event.key === 'ArrowRight' ? 5 : -5), window.start, window.end);
        fineCenter = video.currentTime;
        render();
    });
    matchTrack.addEventListener('click', event => {
        const marker = event.target.closest('[data-match-marker]');
        if (!marker) return;
        event.stopPropagation();
        const window = seekWindow();
        if (!window && !marker.dataset.archiveUrl) return;
        fineActive = false;
        rememberTime();
        const seconds = markerMediaTime(marker);
        const end = markerEndMediaTime(marker, seconds);
        if (!window || seconds < window.start || seconds > window.end || (end !== null && end > window.end)) {
            if (marker.dataset.archiveUrl) {
                clearMatchNotice();
                archivedHls?.destroy();
                archivedHls = null;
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
                return;
            }
            matchNotice.textContent = 'Ovaj klip je van dostupnog DVR prozora prenosa.';
            matchNotice.hidden = false;
            return;
        }
        clearMatchNotice();
        if (marker.dataset.approved === '1' && end !== null && end > seconds) {
            const startValue = Math.max(Math.ceil(window.start), Math.floor(seconds));
            const endValue = Math.min(Math.floor(window.end), Math.ceil(end));
            if (endValue > startValue) {
                video.pause();
                selectedApprovedMarker = true;
                inputs.in.value = String(startValue);
                inputs.out.value = String(endValue);
                occurredAt.value = new Date(epoch(endValue)).toISOString();
                fineSpan = Math.max(60, Math.ceil((endValue - startValue + 20) / 10) * 10);
                fineCenter = (startValue + endValue) / 2;
                fineActive = true;
                editor.querySelectorAll('[data-fine-zoom]').forEach(option => {
                    option.setAttribute('aria-pressed', String(Number(option.dataset.fineZoom) === fineSpan));
                });
            }
        }
        video.currentTime = seconds;
        if (!fineActive) fineCenter = video.currentTime;
        render();
    });
    approvedClipsPanel?.addEventListener('click', async event => {
        const button = event.target.closest('[data-open-approved-clip]');
        if (!button) return;
        const request = ++openClipRequest;
        openClipStatus.hidden = true;
        const marker = markers.find(item => item.dataset.clipId === button.dataset.clipId);
        if (!marker) return;

        if (marker.dataset.sourceUrl && marker.dataset.sourceUrl !== sourceUrl) {
            const sourceButton = sourceButtons.find(item => item.dataset.url === marker.dataset.sourceUrl);
            if (!sourceButton) {
                openClipStatus.textContent = 'Izvor ovog klipa više nije povezan sa eventom.';
                openClipStatus.hidden = false;
                return;
            }
            await switchSource(sourceButton);
            if (request !== openClipRequest) return;
        }

        if (!await waitForSeekableVideo()) {
            if (request !== openClipRequest) return;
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
            openClipStatus.textContent = 'Ovaj klip više nije u dostupnom delu prenosa.';
            openClipStatus.hidden = false;
            return;
        }

        marker.click();
        editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
            previewCut(kind, cut(kind) + (event.key === 'ArrowRight' ? 1 : -1));
        });
    }
    editor.querySelectorAll('[data-nudge]').forEach(button => button.addEventListener('click', () => {
        const [kind, delta] = button.dataset.nudge.split(':');
        if (cut(kind) !== null) previewCut(kind, cut(kind) + Number(delta));
    }));
    const finePlayButton = editor.querySelector('[data-fine-play]');
    const updateFinePlayButton = () => {
        const paused = video.paused;
        finePlayButton.setAttribute('aria-label', paused ? 'Pusti prenos' : 'Pauziraj prenos');
        finePlayButton.title = paused ? 'Pusti prenos' : 'Pauziraj prenos';
        finePlayButton.querySelector('[data-play-icon]').classList.toggle('hidden', !paused);
        finePlayButton.querySelector('[data-pause-icon]').classList.toggle('hidden', paused);
    };
    finePlayButton.addEventListener('click', () => {
        if (video.paused) video.play().catch(() => {});
        else video.pause();
    });
    video.addEventListener('play', updateFinePlayButton);
    video.addEventListener('pause', updateFinePlayButton);
    updateFinePlayButton();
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
    document.addEventListener('keydown', event => {
        if (['INPUT', 'SELECT', 'TEXTAREA'].includes(document.activeElement?.tagName)) return;
        if (event.key.toLowerCase() === 'i') mark('in');
        if (event.key.toLowerCase() === 'o') mark('out');
    });
    const notifyClip = (message, failed = false) => {
        const toast = document.createElement('div');
        toast.setAttribute('role', failed ? 'alert' : 'status');
        toast.className = `fixed right-4 top-4 z-[100] max-w-sm rounded-xl border px-4 py-3 text-sm font-semibold shadow-[0_16px_45px_rgba(0,0,0,0.45)] ${failed ? 'border-rose-400/50 bg-[#291322] text-rose-100' : 'border-[#c8ff45]/40 bg-[#1b1429] text-[#e2ffad]'}`;
        toast.textContent = message;
        document.body.append(toast);
        window.setTimeout(() => toast.remove(), 5000);
    };
    const refreshApprovedClips = async () => {
        const response = await fetch(window.location.href, { headers: { Accept: 'text/html' } });
        if (!response.ok) return;
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const refreshedPanel = page.querySelector('[aria-labelledby="approved-heading"]');
        if (refreshedPanel && approvedClipsPanel) approvedClipsPanel.replaceChildren(...refreshedPanel.childNodes);
        page.querySelectorAll('[data-match-marker]').forEach(marker => {
            if (markers.some(item => item.dataset.clipId === marker.dataset.clipId)) return;
            markers.push(marker);
            matchTrack.append(marker);
        });
        render();
    };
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
                notifyClip('Klip nije mogao da se obradi. Proverite izvor i pokušajte ponovo.', true);
                return;
            }
        } catch {
            // Kratki prekid mreže ne prekida obradu klipa.
        }
        window.setTimeout(() => watchClip(url), 2000);
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled || !occurredAt.value || savingRequest) return;
        savingRequest = true;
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
            inputs.in.value = '';
            inputs.out.value = '';
            occurredAt.value = '';
            playerInput.value = '';
            selectedApprovedMarker = false;
            fineActive = false;
            fineCenter = video.currentTime;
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
    video.addEventListener('error', () => { showStreamError('Prenos nije dostupan. Proverite URL i pristup streamu.'); });
    if (sourceKind === 'hls') attachHlsVideo(video, showStreamError).then(instance => { hls = instance; render(); });
    else video.load();
    render();
}
