import { initializeListRefresh } from './list-refresh.js';

export function initializeEventList(initializeContent) {
    initializeListRefresh({
        selector: '[data-events-list]',
        versionKey: 'eventsVersion',
        refreshHeader: 'X-Events-Refresh',
        initializeContent,
        destroyContent: (list) => {
            list.querySelectorAll('[data-event-form]').forEach((form) => form.dispatchEvent(new Event('event-form-destroy')));
        },
    });
}
