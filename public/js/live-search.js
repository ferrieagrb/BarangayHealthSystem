(() => {
    for (const form of document.querySelectorAll('form[data-live-search]')) {
        const results = document.getElementById(form.dataset.liveSearch);
        if (!results || form.method !== 'get') continue;

        let timer;
        let activeRequest;
        const feedback = document.createElement('p');
        feedback.hidden = true;
        feedback.setAttribute('role', 'alert');
        form.after(feedback);

        function requestUrl() {
            const url = new URL(form.action, location.href);
            url.search = new URLSearchParams(
                [...new FormData(form)].filter(([, value]) => typeof value === 'string' && value.trim() !== '')
            ).toString();
            url.searchParams.delete('page');
            return url;
        }

        function schedule(delay) {
            clearTimeout(timer);
            activeRequest?.abort();
            results.removeAttribute('aria-busy');
            feedback.hidden = true;
            const url = requestUrl();
            if (url.origin !== location.origin) return;

            timer = setTimeout(async () => {
                const request = new AbortController();
                activeRequest = request;
                results.setAttribute('aria-busy', 'true');
                try {
                    const response = await fetch(url, {
                        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: request.signal,
                    });
                    if (!response.ok || response.redirected) throw new Error('Search request failed');
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    if (request.signal.aborted || url.href !== requestUrl().href) return;
                    const updated = page.getElementById(results.id);
                    if (!updated) throw new Error('Search results missing');
                    results.replaceChildren(...updated.childNodes);
                    history.replaceState(history.state, '', url);
                } catch {
                    if (!request.signal.aborted) {
                        feedback.textContent = 'Live search could not update. Submit the search to try again.';
                        feedback.hidden = false;
                    }
                } finally {
                    if (activeRequest === request) {
                        activeRequest = undefined;
                        results.removeAttribute('aria-busy');
                    }
                }
            }, delay);
        }

        for (const field of form.elements) {
            if (field.hasAttribute('data-live-search-input')) {
                field.setAttribute('aria-controls', results.id);
                field.addEventListener('input', event => {
                    if (!event.isComposing) schedule(300);
                });
            }
            if (field.hasAttribute('data-live-search-change')) {
                field.addEventListener('change', () => schedule(0));
            }
        }
    }
})();
