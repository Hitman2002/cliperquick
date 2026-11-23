export const dvrClipRange = (startEpoch, endEpoch, clock, window) => {
    if (!clock || !window || !Number.isFinite(startEpoch) || !Number.isFinite(endEpoch)
        || startEpoch <= 0 || endEpoch <= startEpoch || !Number.isFinite(clock.media)
        || !Number.isFinite(clock.epoch) || window.end <= window.start) return null;

    const start = clock.media + (startEpoch - clock.epoch) / 1000;
    const end = clock.media + (endEpoch - clock.epoch) / 1000;
    if (start < window.start - 0.25 || end > window.end + 0.25) return null;

    return { start: Math.max(start, window.start), end: Math.min(end, window.end) };
};

export const contextCutRange = (start, end, clock, originalStartEpoch, contextIn, contextEnd) => {
    if (!clock || !Number.isFinite(start) || !Number.isFinite(end) || end <= start
        || !Number.isFinite(originalStartEpoch) || !Number.isFinite(contextIn)
        || !Number.isFinite(contextEnd)) return null;

    const contextStart = contextIn + (clock.epoch + (start - clock.media) * 1000 - originalStartEpoch) / 1000;
    const contextFinish = contextIn + (clock.epoch + (end - clock.media) * 1000 - originalStartEpoch) / 1000;
    const cutIn = Math.floor(contextStart + 0.000001);
    const cutOut = Math.ceil(contextFinish - 0.000001);
    if (cutIn < 0 || cutOut <= cutIn || cutOut > contextEnd) return null;

    return { cutIn, cutOut };
};
