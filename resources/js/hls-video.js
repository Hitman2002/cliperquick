let hlsScript;

const loadHls = () => {
    if (window.Hls) return Promise.resolve(window.Hls);
    if (!hlsScript) {
        hlsScript = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1.7.3/dist/hls.min.js';
            script.onload = () => window.Hls ? resolve(window.Hls) : reject(new Error('HLS biblioteka nije dostupna.'));
            script.onerror = () => reject(new Error('HLS biblioteka nije učitana.'));
            document.head.append(script);
        });
    }
    return hlsScript;
};

export async function attachHlsVideo(video, onError = () => {}) {
    const url = video.dataset.hlsUrl;
    if (!url) return null;

    try {
        const Hls = await loadHls();
        if (!Hls.isSupported()) throw new Error('HLS.js nije podržan u ovom pregledaču.');
        const hls = new Hls({ enableWorker: true, backBufferLength: 120 });
        hls.on(Hls.Events.ERROR, (_event, data) => {
            if (data.fatal) onError('HLS prenos trenutno nije dostupan.');
        });
        hls.loadSource(url);
        hls.attachMedia(video);
        return hls;
    } catch (error) {
        if (video.canPlayType('application/vnd.apple.mpegurl')) {
            video.src = url;
            video.load();
            return null;
        }
        onError(error.message);
        return null;
    }
}
