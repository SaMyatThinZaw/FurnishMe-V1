(() => {
    'use strict';
    // Capture image errors before the parser reaches the images, including cached failures.
    document.addEventListener('error', (event) => {
        const img = event.target;
        if (!(img instanceof HTMLImageElement) || !img.hasAttribute('data-image-fallback') || img.dataset.imageFailed === 'true') return;
        img.dataset.imageFailed = 'true';
        const type = img.dataset.imageFallback;
        if (type === 'hero') {
            img.style.visibility = 'hidden';
            return;
        }
        if (type === 'brand') {
            const text = document.createElement('span');
            text.className = 'fm-brand-fallback';
            text.textContent = img.alt;
            img.replaceWith(text);
            return;
        }
        const host = img.parentElement;
        if (!host) return;
        host.classList.add('fm-image-failure-host');
        const placeholder = document.createElement('span');
        placeholder.className = 'fm-image-failure';
        placeholder.setAttribute('role', 'img');
        placeholder.setAttribute('aria-label', img.alt ? img.alt + ': ' + img.dataset.imageMessage : img.dataset.imageMessage);
        placeholder.textContent = img.dataset.imageMessage;
        img.setAttribute('aria-hidden', 'true');
        host.appendChild(placeholder);
    }, true);
})();
