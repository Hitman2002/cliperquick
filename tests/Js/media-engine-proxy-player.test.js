import assert from 'node:assert/strict';
import test from 'node:test';
import { createMediaEngineProxyPlayer, frameStepSeconds } from '../../resources/js/media-engine-proxy-player.js';

test('operator switches between proxy live and growing proxy DVR', async () => {
    const loaded = [];
    const video = {
        currentTime: 100,
        dataset: {},
        seekable: { length: 1, start: () => 0, end: () => 120 },
        canPlayType: () => 'probably',
        getStartDate: () => new Date('2026-12-17T12:00:00.000Z'),
        pause() {},
        removeAttribute() {},
        load() {},
    };
    const player = createMediaEngineProxyPlayer(video, {
        liveUrl: 'https://example.invalid/proxy-live.m3u8',
        dvrUrl: 'https://example.invalid/proxy-dvr.m3u8',
        attach: async (element) => { loaded.push(element.dataset.hlsUrl); return null; },
    });

    await player.openDvr();
    assert.equal(player.mode, 'dvr');
    assert.equal(player.seekRecordedUtc(Date.parse('2026-12-17T12:00:20.000Z')), true);
    assert.equal(video.currentTime, 20);
    assert.equal(player.seekRecordedUtc(Date.parse('2026-12-17T12:02:30.000Z')), false);
    await player.goLive();
    assert.equal(player.mode, 'live');
    assert.deepEqual(loaded, ['https://example.invalid/proxy-dvr.m3u8', 'https://example.invalid/proxy-live.m3u8']);
    assert.equal(loaded.some(url => url.includes('original')), false);
});

test('frame step uses source rate instead of fixed 1/50 second', () => {
    assert.equal(frameStepSeconds(25), 0.04);
    assert.equal(frameStepSeconds(50), 0.02);
    assert.ok(Math.abs(frameStepSeconds(60000 / 1001) - 1001 / 60000) < 1e-10);
    assert.equal(frameStepSeconds(undefined), null);
});
