let hlsScript;

const loadHls = () => {
    if (window.Hls) return Promise.resolve(window.Hls);
    if (!hlsScript) {
        hlsScript = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1.7.3/dist/hls.min.js';
            script.async = true;
            script.onload = () => window.Hls ? resolve(window.Hls) : reject(new Error('HLS biblioteka nije dostupna.'));
            script.onerror = () => reject(new Error('HLS biblioteka nije učitana.'));
            document.head.append(script);
        }).catch((error) => {
            hlsScript = null;
            throw error;
        });
    }
    return hlsScript;
};

export async function attachHlsVideo(video, onError = () => {}, { signal, preferHlsJs = false } = {}) {
    const url = video.dataset.hlsUrl;
    if (!url || signal?.aborted) return null;

    try {
        const Hls = await loadHls();
        if (signal?.aborted || video.dataset.hlsUrl !== url) return null;
        if (Hls.isSupported()) {
            const hls = new Hls({ enableWorker: true, backBufferLength: 30, maxBufferLength: 20, maxMaxBufferLength: 30 });
            signal?.addEventListener('abort', () => hls.destroy(), { once: true });
            hls.on(Hls.Events.ERROR, (_event, data) => {
                if (data.fatal) onError('HLS prenos trenutno nije dostupan.');
            });
            hls.loadSource(url);
            hls.attachMedia(video);
            return hls;
        }
    } catch (error) {
        if (signal?.aborted || video.dataset.hlsUrl !== url) return null;
        if (preferHlsJs || !video.canPlayType('application/vnd.apple.mpegurl')) {
            onError(error.message);
            return null;
        }
    }

    if (!preferHlsJs && video.canPlayType('application/vnd.apple.mpegurl')) {
        video.src = url;
        video.load();
        return null;
    }

    onError('HLS.js nije podržan u ovom pregledaču.');
    return null;
}

export function mediaPlayingDate(video, hls) {
    const date = hls?.playingDate;
    if (date instanceof Date && Number.isFinite(date.getTime())) return date;

    try {
        const start = video.getStartDate?.();
        return start instanceof Date && Number.isFinite(start.getTime())
            ? new Date(start.getTime() + video.currentTime * 1000)
            : null;
    } catch {
        return null;
    }
}
