import assert from 'node:assert/strict';
import test from 'node:test';
import { contextCutRange, dvrClipRange } from '../../resources/js/clip-dvr-range.js';

test('three incoming Combo moments map to separate ranges in the live DVR', () => {
    const clock = { media: 2400, epoch: 1_800_000_000_000 };
    const window = { start: 1800, end: 3600 };

    for (const [offset, duration] of [[-300, 10], [0, 15], [240, 20]]) {
        const startEpoch = clock.epoch + offset * 1000;
        const range = dvrClipRange(startEpoch, startEpoch + duration * 1000, clock, window);

        assert.deepEqual(range, { start: clock.media + offset, end: clock.media + offset + duration });
        assert.deepEqual(contextCutRange(range.start, range.end, clock, startEpoch, 20, 70), {
            cutIn: 20,
            cutOut: 20 + duration,
        });
    }
});

test('a moment outside the DVR window cannot select the wrong part of the stream', () => {
    const clock = { media: 2400, epoch: 1_800_000_000_000 };

    assert.equal(dvrClipRange(clock.epoch - 700_000, clock.epoch - 690_000, clock, { start: 1800, end: 3600 }), null);
    assert.equal(dvrClipRange(clock.epoch, clock.epoch + 1_300_000, clock, { start: 1800, end: 3600 }), null);
    assert.equal(dvrClipRange(clock.epoch, clock.epoch + 10_000, null, { start: 1800, end: 3600 }), null);
});

test('a fine cut is translated back into the saved original source coordinates', () => {
    const clock = { media: 2400, epoch: 1_800_000_000_000 };

    assert.deepEqual(contextCutRange(2397.4, 2418.2, clock, clock.epoch, 20, 70), { cutIn: 17, cutOut: 39 });
    assert.equal(contextCutRange(2350, 2418, clock, clock.epoch, 20, 70), null);
    assert.equal(contextCutRange(2400, 2451, clock, clock.epoch, 20, 70), null);
});
