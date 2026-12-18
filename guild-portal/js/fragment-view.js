// Loads a workspace page into its section; its links and forms stay there.
export function bindFragmentView(view, page, route, label) {
    const endpoint = new URL(`../${page}`, import.meta.url);
    let pending = null;

    function focus(target, preventScroll = false) {
        if (!target) return;
        target.tabIndex = -1;
        target.focus({ preventScroll });
    }

    async function load(url, options = {}, interactive = false) {
        view.setAttribute('aria-busy', 'true');
        const loading = view.querySelector('[data-fragment-loading]');
        const requestUrl = new URL(url);
        requestUrl.searchParams.set('fragment', '1');
        requestUrl.hash = '';
        try {
            const response = await fetch(requestUrl, options);
            if (response.status === 401) {
                location.reload();
                return false;
            }
            if (!response.ok && ![403, 422, 503].includes(response.status)) throw new Error(`HTTP ${response.status}`);
            const keepFocus = loading && view.contains(document.activeElement);
            view.innerHTML = await response.text();
            if (keepFocus) focus(view.querySelector('.page-title'), true);
            return response;
        } catch {
            const message = `${label} could not load. Open it again to retry.`;
            if (loading) loading.textContent = message;
            else if (interactive && !view.classList.contains('hidden')) window.alert(message);
            return false;
        } finally {
            pending = null;
            view.removeAttribute('aria-busy');
        }
    }

    function prepare(url) {
        if (pending) {
            const here = location.href;
            if (url) pending.then(() => {
                if (!view.classList.contains('hidden') && location.href === here) prepare(url);
            });
            return;
        }
        pending = load(url || endpoint);
    }

    async function update(url, options) {
        if (pending) return;
        const here = location.href;
        pending = load(url, options, true);
        const response = await pending;
        if (!response || view.classList.contains('hidden') || location.href !== here) return;
        if (response.ok) {
            const next = new URL(response.url || url);
            const workspace = new URL(location.href);
            next.searchParams.delete('fragment');
            next.searchParams.delete('saved');
            workspace.search = next.search;
            workspace.searchParams.set('view', route);
            workspace.hash = url.hash;
            history.replaceState(null, '', workspace);
        }
        const anchor = url.hash ? document.getElementById(decodeURIComponent(url.hash.slice(1))) : null;
        focus(view.contains(anchor) ? anchor : view.querySelector('.departure-notice, .departure-results h2'));
    }

    view.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== endpoint.origin || url.pathname !== endpoint.pathname) return;
        event.preventDefault();
        update(url);
    });

    view.addEventListener('submit', event => {
        event.preventDefault();
        const form = event.target;
        if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
        // getAttribute: a field named "action" (delete forms) would hide form.action.
        const url = new URL(form.getAttribute('action'), location.href);
        const body = new FormData(form);
        if (form.method === 'get') {
            url.search = new URLSearchParams(body);
            update(url);
        } else {
            update(url, { method: 'POST', body });
        }
    });

    return prepare;
}
