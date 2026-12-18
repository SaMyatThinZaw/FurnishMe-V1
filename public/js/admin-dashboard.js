(() => {
    'use strict';

    const messages = JSON.parse(document.currentScript?.dataset?.localeMessages || '{}');

    document.querySelectorAll('[data-date-filter]').forEach(details => {
        const controls = details.querySelector('[data-date-controls]');
        const rows = [...details.querySelectorAll('[data-active-date]')];
        if (!controls || !rows.some(row => row.dataset.activeDate === 'false')) return;
        controls.hidden = false;
        details.querySelectorAll('[data-date-mode]').forEach(button => {
            button.addEventListener('click', () => {
                const showAll = button.dataset.dateMode === 'all';
                rows.forEach(row => { row.hidden = !showAll && row.dataset.activeDate !== 'true'; });
                details.querySelectorAll('[data-date-mode]').forEach(option => {
                    option.setAttribute('aria-pressed', String(option === button));
                });
            });
        });
        rows.forEach(row => { row.hidden = row.dataset.activeDate !== 'true'; });
    });

    const form = document.querySelector('[data-analytics-period]');
    if (!form || typeof form.requestSubmit !== 'function') return;

    const period = form.elements.analytics_days;
    const submit = form.querySelector('button[type="submit"]');
    const feedback = form.querySelector('[data-analytics-feedback]');
    period.addEventListener('change', () => form.requestSubmit());
    form.addEventListener('submit', () => { feedback.textContent = (messages.ui_loading_analytics ?? 'Loading analytics…'); });
    window.addEventListener('pageshow', event => {
        feedback.textContent = '';
        if (!event.persisted && location.hash === '#business-analytics') {
            period.focus({preventScroll: true});
        }
    });
    submit.hidden = true;
})();
