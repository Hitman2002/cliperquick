import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeClipList } from '../../resources/js/clip-list.js';
import { initializeEventList } from '../../resources/js/event-list.js';

const createPage = (context, {
    initialize = initializeClipList,
    selector = '[data-clips-list]',
    versionKey = 'clipsVersion',
    href = 'https://example.test/operator/clipers-combo?type=goal&team=Spain&page=2&clip=12',
} = {}) => {
    const originalGlobals = Object.fromEntries(['document', 'window', 'fetch', 'DOMParser'].map((key) => [key, globalThis[key]]));
    context.after(() => Object.assign(globalThis, originalGlobals));
    const listeners = {};
    const initializedLists = [];
    const requests = [];
    const destroyed = [];
    let tick;
    let response = async () => ({ ok: true, redirected: false, text: async () => 'updated' });
    const createList = (version) => ({
        dataset: { [versionKey]: version },
        querySelectorAll: (selector) => [{ dispatchEvent: (event) => destroyed.push([selector, event.type]) }],
        replaceWith: (next) => { page.list = next; },
    });
    const page = {
        list: createList('initial'),
        hidden: false,
        modalOpen: false,
        requests,
        destroyed,
        initializedLists,
        poll: () => tick(),
        respond: (callback) => { response = callback; },
        emit: (event, payload = {}) => listeners[event]?.(payload),
    };

    globalThis.document = {
        get hidden() { return page.hidden; },
        querySelector: (query) => query === selector ? page.list : page.modalOpen ? {} : null,
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    globalThis.window = {
        location: { href },
        setInterval: (callback) => { tick = callback; return 1; },
        clearInterval: () => {},
        setTimeout: () => 2,
        clearTimeout: () => {},
        addEventListener: (event, callback) => { listeners[event] = callback; },
    };
    globalThis.fetch = async (url, options) => {
        requests.push({ url, options });
        return response();
    };
    globalThis.DOMParser = class {
        parseFromString(html) {
            return { querySelector: () => createList(html) };
        }
    };

    initialize((list) => initializedLists.push(list));

    return page;
};

test('new arrivals replace the list and initialize their controls while preserving the URL filters and page', async (context) => {
    const page = createPage(context);

    await page.poll();

    assert.equal(page.list.dataset.clipsVersion, 'updated');
    assert.deepEqual(page.initializedLists, [page.list]);
    assert.equal(page.requests[0].url.search, '?type=goal&team=Spain&page=2');
    assert.equal(page.requests[0].options.cache, 'no-store');
    assert.deepEqual(page.destroyed, [
        ['[data-clip-editor]', 'clip-editor-destroy'],
        ['select', 'operator-select-destroy'],
    ]);
});

test('unchanged results preserve the existing clip controls', async (context) => {
    const page = createPage(context);
    const originalList = page.list;
    page.respond(async () => ({ ok: true, text: async () => 'initial' }));

    await page.poll();

    assert.equal(page.list, originalList);
    assert.deepEqual(page.destroyed, []);
    assert.deepEqual(page.initializedLists, []);
});

test('an open editor pauses polling and a modal opened during a request prevents replacement', async (context) => {
    const page = createPage(context);
    page.modalOpen = true;
    await page.poll();
    assert.equal(page.requests.length, 0);

    page.modalOpen = false;
    page.respond(async () => {
        page.modalOpen = true;
        return { ok: true, text: async () => 'updated' };
    });
    await page.poll();

    assert.equal(page.list.dataset.clipsVersion, 'initial');
    assert.deepEqual(page.destroyed, []);
});

test('hidden tabs pause polling and the next poll updates after returning', async (context) => {
    const page = createPage(context);
    page.hidden = true;
    await page.poll();
    assert.equal(page.requests.length, 0);

    page.hidden = false;
    await page.poll();

    assert.equal(page.list.dataset.clipsVersion, 'updated');
});

test('overlapping requests are skipped and a network failure is retried', async (context) => {
    const page = createPage(context);
    let rejectRequest;
    page.respond(() => new Promise((resolve, reject) => { rejectRequest = reject; }));
    const firstPoll = page.poll();

    await page.poll();
    assert.equal(page.requests.length, 1);
    rejectRequest(new Error('Offline'));
    await firstPoll;
    assert.equal(page.list.dataset.clipsVersion, 'initial');

    page.respond(async () => ({ ok: true, text: async () => 'reconnected' }));
    await page.poll();

    assert.equal(page.list.dataset.clipsVersion, 'reconnected');
});

test('a login redirect preserves the current clips', async (context) => {
    const page = createPage(context);
    page.respond(async () => ({ ok: true, redirected: true, text: async () => 'login' }));

    await page.poll();

    assert.equal(page.list.dataset.clipsVersion, 'initial');
    assert.deepEqual(page.destroyed, []);
});

const eventPageOptions = {
    initialize: initializeEventList,
    selector: '[data-events-list]',
    versionKey: 'eventsVersion',
    href: 'https://example.test/operator/events?from=2026-11-01&to=2026-11-30&team=Spain&sort=oldest&page=2',
};

test('new events initialize their edit controls and preserve the period, sorting and page', async (context) => {
    const page = createPage(context, eventPageOptions);

    await page.poll();

    assert.equal(page.list.dataset.eventsVersion, 'updated');
    assert.deepEqual(page.initializedLists, [page.list]);
    assert.equal(page.requests[0].url.search, '?from=2026-11-01&to=2026-11-30&team=Spain&sort=oldest&page=2');
    assert.equal(page.requests[0].options.headers['X-Events-Refresh'], 'true');
    assert.deepEqual(page.destroyed, [
        ['[data-event-form]', 'event-form-destroy'],
        ['select', 'operator-select-destroy'],
    ]);
});

test('an open event form pauses updates and closing it immediately checks for changes', async (context) => {
    const page = createPage(context, eventPageOptions);
    page.modalOpen = true;

    await page.poll();
    assert.equal(page.requests.length, 0);
    assert.equal(page.list.dataset.eventsVersion, 'initial');

    page.modalOpen = false;
    page.emit('close', { target: { matches: (selector) => selector === 'dialog' } });
    await new Promise(setImmediate);

    assert.equal(page.list.dataset.eventsVersion, 'updated');
});

test('live indicators include newly inserted events and respect their updated status', async (context) => {
    createPage(context);
    const { updateLiveIndicators } = await import('../../resources/js/event-live.js');
    const events = [];
    const root = { querySelectorAll: () => events };
    updateLiveIndicators(root);
    const visibility = {};
    const event = {
        dataset: { eventKickoff: '2026-01-01T00:00:00Z', eventStatus: 'scheduled' },
        hasAttribute: () => true,
        querySelector: (selector) => ({ classList: { toggle: (name, hidden) => { visibility[selector] = hidden; } } }),
    };
    context.mock.method(Date, 'now', () => Date.parse('2026-11-07T12:00:00Z'));
    events.push(event);

    updateLiveIndicators(root);

    assert.equal(event.dataset.eventLive, 'true');
    assert.equal(visibility['[data-event-live-label]'], false);
    event.dataset.eventStatus = 'finished';
    updateLiveIndicators(root);
    assert.equal(event.dataset.eventLive, 'false');
    assert.equal(visibility['[data-event-live-label]'], true);
});
