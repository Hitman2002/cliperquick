import { initializeListRefresh } from './list-refresh.js';

export function initializeClipList(initializeContent) {
    initializeListRefresh({
        selector: '[data-clips-list]',
        versionKey: 'clipsVersion',
        refreshHeader: 'X-Clips-Refresh',
        loadMoreSelector: '[data-clips-load-more]',
        omitParams: ['clip'],
        initializeContent,
        destroyContent: (list) => {
            list.querySelectorAll('[data-clip-editor]').forEach((editor) => editor.dispatchEvent(new Event('clip-editor-destroy')));
        },
    });
}
