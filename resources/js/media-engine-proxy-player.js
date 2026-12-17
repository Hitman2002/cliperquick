import { attachHlsVideo, mediaPlayingDate } from './hls-video.js';

export const frameStepSeconds = (framesPerSecond) => {
    const fps = Number(framesPerSecond);
    return Number.isFinite(fps) && fps > 0 ? 1 / fps : null;
};

export function createMediaEngineProxyPlayer(video, { liveUrl, dvrUrl, attach = attachHlsVideo } = {}) {
    if (!liveUrl || !dvrUrl) throw new Error('Proxy Live and Proxy DVR URLs are required.');

    let hls = null;
    let mode = null;

    const attachSource = async (url, nextMode) => {
        hls?.destroy();
        hls = null;
        video.pause();
        video.dataset.hlsUrl = url;
        video.removeAttribute('src');
        video.load();
        mode = nextMode;
        hls = await attach(video, () => {}, { preferHlsJs: true });
        return mode;
    };

    return {
        get mode() { return mode; },
        currentUtc: () => mediaPlayingDate(video, hls),
        openLive: () => attachSource(liveUrl, 'live'),
        openDvr: () => attachSource(dvrUrl, 'dvr'),
        seekRecordedUtc(epochMilliseconds) {
            if (mode !== 'dvr' || !Number.isFinite(epochMilliseconds)) return false;
            const playingDate = mediaPlayingDate(video, hls);
            if (!playingDate || !video.seekable.length) return false;
            const target = video.currentTime + (epochMilliseconds - playingDate.getTime()) / 1000;
            for (let index = 0; index < video.seekable.length; index++) {
                if (target >= video.seekable.start(index) && target <= video.seekable.end(index)) {
                    video.currentTime = target;
                    return true;
                }
            }
            return false;
        },
        async goLive() {
            await attachSource(liveUrl, 'live');
        },
        destroy() {
            hls?.destroy();
            hls = null;
            mode = null;
        },
    };
}
