import { attachHlsVideo } from './hls-video.js';

document.querySelectorAll('[data-stream-preview]').forEach((card) => {
    const button = card.querySelector('[data-open-stream-preview]');
    const video = card.querySelector('[data-stream-video]');
    const error = card.querySelector('[data-stream-preview-error]');
    if (!button || !video) return;

    let hls = null;
    button.addEventListener('click', async () => {
        if (!video.hidden) {
            video.pause();
            hls?.destroy();
            hls = null;
            video.removeAttribute('src');
            video.load();
            video.hidden = true;
            button.textContent = '▶ Pregledaj stream';
            return;
        }

        error.hidden = true;
        video.hidden = false;
        button.textContent = 'Sakrij pregled';
        hls = await attachHlsVideo(video, (message) => {
            error.textContent = message;
            error.hidden = false;
        });
    });
});
