import { attachHlsVideo } from './hls-video.js';
import { initializeListRefresh } from './list-refresh.js';

export function initializeStorageList(initializeContent) {
    initializeListRefresh({
        selector: '[data-storage-list]',
        versionKey: 'storageVersion',
        refreshHeader: 'X-Storage-Refresh',
        loadMoreSelector: '[data-storage-load-more]',
        refreshInterval: 30000,
        initializeContent,
        destroyContent: () => {},
    });
}

document.querySelectorAll('[data-storage-video]').forEach((video) => {
    const dialog = video.closest('dialog');
    const error = dialog.querySelector('[data-storage-error]');
    const start = Number(video.dataset.start) || 0;
    const end = video.dataset.end === '' ? null : Number(video.dataset.end);
    let hls = null;
    let autoplayPending = false;

    const showError = (message) => {
        error.textContent = message;
        error.hidden = false;
    };

    dialog.addEventListener('clip-modal-open', async () => {
        error.hidden = true;
        autoplayPending = true;
        if (video.dataset.hls === '1') {
            video.dataset.hlsUrl = video.dataset.source;
            hls = await attachHlsVideo(video, showError);
            if (!dialog.open) {
                hls?.destroy();
                hls = null;
            }
        } else {
            video.src = video.dataset.source;
            video.load();
        }
    });

    video.addEventListener('loadedmetadata', () => {
        if (start > 0 && start < video.duration) video.currentTime = start;
    });
    video.addEventListener('canplay', () => {
        if (dialog.open && autoplayPending) {
            autoplayPending = false;
            video.play().catch(() => {});
        }
    });
    video.addEventListener('play', () => {
        if (end !== null && video.currentTime >= end) video.currentTime = start;
    });
    video.addEventListener('timeupdate', () => {
        if (end !== null && !video.paused && video.currentTime >= end) {
            video.pause();
            video.currentTime = end;
        }
    });
    video.addEventListener('error', () => showError('Video trenutno nije dostupan.'));
    dialog.addEventListener('close', () => {
        autoplayPending = false;
        video.pause();
        hls?.destroy();
        hls = null;
        delete video.dataset.hlsUrl;
        video.removeAttribute('src');
        video.load();
    });
});
