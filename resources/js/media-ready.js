export function afterVideoReady(video, callback, { signal } = {}) {
    if (signal?.aborted) return;

    const run = () => {
        video.removeEventListener('loadeddata', run);
        video.removeEventListener('error', run);
        if (!signal?.aborted) callback();
    };

    if (video.readyState >= 2 || video.error) {
        run();
        return;
    }

    video.addEventListener('loadeddata', run, { once: true, signal });
    video.addEventListener('error', run, { once: true, signal });
}
