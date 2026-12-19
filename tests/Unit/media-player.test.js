import assert from 'node:assert/strict';
import test from 'node:test';
import { afterVideoReady } from '../../resources/js/media-ready.js';

let moduleIndex = 0;
const createPlayer = async (context, native = false) => {
    const originalGlobals = { window: globalThis.window, document: globalThis.document };
    context.after(() => Object.assign(globalThis, originalGlobals));
    const scripts = [];
    const instances = [];
    globalThis.window = {};
    globalThis.document = {
        createElement: () => ({}),
        head: { append: (script) => scripts.push(script) },
    };
    class FakeHls {
        static Events = { ERROR: 'error' };
        static isSupported() { return true; }
        constructor() { instances.push(this); this.destroyed = false; }
        on() {}
        loadSource(url) { this.source = url; }
        attachMedia(video) { this.video = video; }
        destroy() { this.destroyed = true; }
    }
    const video = {
        dataset: { hlsUrl: 'https://example.test/video.m3u8' },
        currentTime: 12,
        loads: 0,
        canPlayType: () => native ? 'probably' : '',
        load() { this.loads++; },
    };
    const api = await import(`../../resources/js/hls-video.js?test=${moduleIndex++}`);
    return { video, scripts, instances, FakeHls, ...api };
};

test('native HLS starts when the HLS library cannot be loaded', async (context) => {
    const player = await createPlayer(context, true);

    const pending = player.attachHlsVideo(player.video);
    assert.equal(player.scripts.length, 1);
    player.scripts[0].onerror();
    const result = await pending;

    assert.equal(result, null);
    assert.equal(player.video.src, 'https://example.test/video.m3u8');
    assert.equal(player.video.loads, 1);
});

test('two players share one library download and attach to their own videos', async (context) => {
    const player = await createPlayer(context);
    const otherVideo = { ...player.video, dataset: { hlsUrl: 'https://example.test/other.m3u8' } };
    const first = player.attachHlsVideo(player.video);
    const second = player.attachHlsVideo(otherVideo);
    assert.equal(player.scripts.length, 1);
    window.Hls = player.FakeHls;
    player.scripts[0].onload();

    const [firstInstance, secondInstance] = await Promise.all([first, second]);

    assert.equal(firstInstance.video, player.video);
    assert.equal(secondInstance.video, otherVideo);
    assert.equal(secondInstance.source, 'https://example.test/other.m3u8');
});

test('closing a player during library loading prevents a hidden stream from starting', async (context) => {
    const player = await createPlayer(context);
    const controller = new AbortController();
    const pending = player.attachHlsVideo(player.video, () => {}, { signal: controller.signal });
    controller.abort();
    window.Hls = player.FakeHls;
    player.scripts[0].onload();

    assert.equal(await pending, null);
    assert.equal(player.instances.length, 0);
});

test('changing the source during library loading never attaches the previous source', async (context) => {
    const player = await createPlayer(context);
    const pending = player.attachHlsVideo(player.video);
    player.video.dataset.hlsUrl = 'https://example.test/new.m3u8';
    window.Hls = player.FakeHls;
    player.scripts[0].onload();

    assert.equal(await pending, null);
    const instance = await player.attachHlsVideo(player.video);
    assert.equal(instance.source, 'https://example.test/new.m3u8');
    assert.equal(player.instances.length, 1);
});

test('a failed library download can be retried when the next clip opens', async (context) => {
    const player = await createPlayer(context);
    const errors = [];
    const first = player.attachHlsVideo(player.video, (message) => errors.push(message));
    player.scripts[0].onerror();
    assert.equal(await first, null);
    assert.equal(errors.length, 1);

    const retry = player.attachHlsVideo(player.video);
    assert.equal(player.scripts.length, 2);
    window.Hls = player.FakeHls;
    player.scripts[1].onload();

    assert.equal((await retry).video, player.video);
});

test('the playback session releases its HLS instance when it closes', async (context) => {
    const player = await createPlayer(context);
    window.Hls = player.FakeHls;
    const controller = new AbortController();
    const instance = await player.attachHlsVideo(player.video, () => {}, { signal: controller.signal });

    controller.abort();

    assert.equal(instance.destroyed, true);
});

test('native HLS preserves the broadcast clock for accurate cut timestamps', async (context) => {
    const player = await createPlayer(context, true);
    player.video.getStartDate = () => new Date('2026-11-08T12:00:00Z');

    assert.equal(player.mediaPlayingDate(player.video, null).toISOString(), '2026-11-08T12:00:12.000Z');
    player.video.getStartDate = () => new Date(NaN);
    assert.equal(player.mediaPlayingDate(player.video, null), null);
    player.video.getStartDate = () => { throw new Error('Metadata unavailable'); };
    assert.equal(player.mediaPlayingDate(player.video, null), null);
});

test('secondary requests wait for the first frame and run once', () => {
    const video = new EventTarget();
    video.readyState = 0;
    let requests = 0;
    afterVideoReady(video, () => requests++);
    assert.equal(requests, 0);

    video.dispatchEvent(new Event('loadeddata'));
    video.dispatchEvent(new Event('error'));

    assert.equal(requests, 1);
});

test('a ready or failed video does not block editing metadata', () => {
    const readyVideo = new EventTarget();
    readyVideo.readyState = 2;
    const failedVideo = new EventTarget();
    failedVideo.error = { code: 4 };
    let requests = 0;

    afterVideoReady(readyVideo, () => requests++);
    afterVideoReady(failedVideo, () => requests++);

    assert.equal(requests, 2);
});

test('closing before the first frame cancels deferred metadata requests', () => {
    const video = new EventTarget();
    video.readyState = 0;
    const controller = new AbortController();
    let requests = 0;
    afterVideoReady(video, () => requests++, { signal: controller.signal });
    controller.abort();

    video.dispatchEvent(new Event('loadeddata'));

    assert.equal(requests, 0);
});
