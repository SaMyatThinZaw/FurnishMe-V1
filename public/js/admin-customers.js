(() => {
    'use strict';

    const messages = JSON.parse(document.currentScript?.dataset?.localeMessages || '{}');

    const form = document.querySelector('.admin-customers .admin-filter-form');
    const results = document.querySelector('[data-customer-results]');
    const feedback = document.querySelector('[data-customer-feedback]');
    if (!form || !results || !feedback || !window.fetch || !window.AbortController) return;

    const search = form.elements.search;
    const status = form.elements.status;
    const clear = form.querySelector('[data-customer-clear]');
    const submit = form.querySelector('[data-customer-submit]');
    let timer;
    let controller;
    let sequence = 0;
    let composing = false;

    function updateClear() {
        clear.hidden = search.value.trim() === '' && status.value === 'all';
    }

    function invalidate() {
        clearTimeout(timer);
        sequence++;
        if (controller) controller.abort();
    }

    async function refresh() {
        invalidate();
        const current = sequence;
        controller = new AbortController();
        const requestController = controller;
        const timeout = setTimeout(() => requestController.abort(), 10000);
        const url = new URL(form.action, location.href);
        if (search.value.trim()) url.searchParams.set('search', search.value.trim());
        if (status.value !== 'all') url.searchParams.set('status', status.value);
        results.setAttribute('aria-busy', 'true');
        feedback.textContent = (messages.ui_loading_customers ?? 'Loading customers.');
        try {
            const response = await fetch(url, {signal: requestController.signal, cache: 'no-store', credentials: 'same-origin'});
            if (!response.ok || response.redirected) throw new Error('Request failed');
            const documentResult = new DOMParser().parseFromString(await response.text(), 'text/html');
            const replacement = documentResult.querySelector('[data-customer-results]');
            if (!replacement) throw new Error('Missing results');
            if (current !== sequence) return;
            results.replaceChildren(...replacement.childNodes);
            history.replaceState(null, '', url);
            feedback.textContent = results.querySelector('.admin-customer-count')?.textContent || (messages.ui_customer_results_updated ?? 'Customer results updated.');
        } catch (error) {
            if (current !== sequence) return;
            feedback.textContent = (messages.ui_customer_results_could_not_be_loaded_try_again ?? 'Customer results could not be loaded. Try again.');
            results.replaceChildren();
            const message = document.createElement('p');
            message.className = 'admin-message admin-message-warning';
            message.textContent = (messages.ui_customer_results_could_not_be_loaded_change_a_filter_or ?? 'Customer results could not be loaded. Change a filter or try Search again.');
            results.append(message);
        } finally {
            clearTimeout(timeout);
            if (current === sequence) results.removeAttribute('aria-busy');
        }
    }

    function schedule() {
        invalidate();
        updateClear();
        timer = setTimeout(refresh, search.value === '' ? 0 : 350);
    }

    search.addEventListener('compositionstart', () => { composing = true; invalidate(); });
    search.addEventListener('compositionend', () => { composing = false; schedule(); });
    search.addEventListener('input', () => { if (!composing) schedule(); });
    status.addEventListener('change', () => { updateClear(); refresh(); });
    form.addEventListener('submit', event => { event.preventDefault(); refresh(); });
    clear.addEventListener('click', event => {
        event.preventDefault();
        search.value = '';
        status.value = 'all';
        updateClear();
        refresh();
        search.focus();
    });
    submit.hidden = true;
    updateClear();
})();
