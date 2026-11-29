(() => {
    'use strict';
    window.BheamsAdmin = {
        async request(url, { timeout = 20000 } = {}) {
            const controller = new AbortController();
            const timer = window.setTimeout(() => controller.abort(), timeout);
            try {
                const response = await fetch(url, {
                    credentials: 'same-origin', signal: controller.signal,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (response.redirected || response.status === 401) throw new Error('Your session has expired. Sign in again.');
                if (response.status === 403) throw new Error('You do not have permission to view this information.');
                if (!response.ok) throw new Error('Unable to load this information. Please try again.');
                if (!(response.headers.get('Content-Type') || '').includes('application/json')) throw new Error('The server returned an unexpected response. Reload the page and try again.');
                return await response.json();
            } catch (error) {
                if (controller.signal.aborted) throw new Error('The request timed out. Please try refreshing.');
                throw error;
            } finally { window.clearTimeout(timer); }
        }
    };
})();
