import './bootstrap';
import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';
import { initSpaNavigation } from './spa';

window.Alpine = Alpine;
window.Chart = Chart;

Alpine.store('theme', {
    dark: false,

    init() {
        const saved = localStorage.getItem('theme');
        if (saved === 'dark' || (!saved && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            this.setDark(true);
        }
    },

    setDark(value) {
        this.dark = value;
        document.documentElement.classList.toggle('dark', value);
        localStorage.setItem('theme', value ? 'dark' : 'light');
    },

    toggle() {
        this.setDark(!this.dark);
    },
});

Alpine.store('toasts', {
    items: [],

    notify(message, type = 'success', title = '') {
        const id = Date.now() + Math.random();
        this.items.push({ id, message, type, title, leaving: false });
        setTimeout(() => this.dismiss(id), 4000);
    },

    dismiss(id) {
        const item = this.items.find((t) => t.id === id);

        // Play the exit animation first, then remove the toast.
        if (!item || item.leaving) return;

        item.leaving = true;
        setTimeout(() => {
            this.items = this.items.filter((t) => t.id !== id);
        }, 200);
    },
});

/**
 * Real-time notifications: polls /notifications/unread every 3 seconds so
 * the bell badge, the list and a toast update without a reload.
 */
Alpine.store('notifications', {
    count: 0,
    items: [],
    open: false,
    loading: true,
    firstLoad: true,
    seen: null,
    interval: null,

    init() {
        this.seen = new Set();
        this.refresh();
        this.startPolling();
        document.addEventListener('visibilitychange', () => {
            clearInterval(this.interval);
            if (!document.hidden) {
                this.refresh();
                this.startPolling();
            }
        });
        // Reconnected after a dropped connection: catch up at once.
        window.addEventListener('online', () => this.refresh());
    },

    startPolling() {
        this.interval = setInterval(() => {
            if (!document.hidden && navigator.onLine !== false) this.refresh();
        }, 3000);
    },

    async refresh() {
        try {
            const res = await fetch('/notifications/unread', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();
            const items = data.notifications || [];

            if (!this.firstLoad) {
                items
                    .filter((n) => !n.read && !this.seen.has(n.id))
                    .forEach((n) => window.toast?.(n.message, 'info', n.title));
            }

            items.forEach((n) => this.seen.add(n.id));
            this.firstLoad = false;
            this.count = data.count;
            // The list holds unread notifications only, so a notification that
            // is marked as read leaves the dropdown and stays gone.
            this.items = items.filter((n) => !n.read);
        } catch (err) {
            /* ignore transient network errors */
        } finally {
            this.loading = false;
        }
    },

    async readAll() {
        // Clear the list at once, before the request finishes.
        const previous = this.items;
        this.items = [];
        this.count = 0;

        try {
            const res = await fetch('/notifications/read-all', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
            });

            if (!res.ok) {
                this.items = previous;
                this.refresh();
                return;
            }

            window.toast?.('All notifications marked as read.', 'success');
        } catch (err) {
            this.items = previous;
        }
    },

    async read(item) {
        try {
            const res = await fetch(`/notifications/${item.id}/read`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
            });
            if (res.ok) {
                item.read = true;
                this.count = Math.max(0, this.count - 1);
            }
        } catch (err) {
            /* ignore */
        }
    },
});

/**
 * Global toast helper – callable from anywhere: window.toast('Saved', 'success')
 */
window.toast = (message, type = 'success', title = '') => {
    Alpine.store('toasts')?.notify(message, type, title);
};

document.addEventListener('alpine:init', () => {
    Alpine.data('confirmDialog', () => ({
        open: false,
        title: '',
        message: '',
        confirmText: 'Confirm',
        action: null,
        busy: false,

        ask(action, { title = 'Are you sure?', message = 'This action cannot be undone.', confirmText = 'Confirm' } = {}) {
            this.title = title;
            this.message = message;
            this.confirmText = confirmText;
            this.action = action;
            this.open = true;
        },

        async confirm() {
            this.busy = true;
            try {
                if (typeof this.action === 'function') {
                    await this.action();
                } else if (this.action instanceof HTMLFormElement && this.action.hasAttribute('data-ajax-form') && window.JackPageForm) {
                    window.JackPageForm.submit(this.action);
                } else if (this.action instanceof HTMLFormElement && this.action.hasAttribute('data-ajax')) {
                    await window.JackAjax.submitForm(this.action);
                } else if (this.action) {
                    this.action.submit();
                }
            } finally {
                this.busy = false;
                this.open = false;
            }
        },

        cancel() {
            this.open = false;
        },
    }));

    Alpine.data('modal', () => ({
        open: false,
        openModal() {
            this.open = true;
            document.body.style.overflow = 'hidden';
        },
        closeModal() {
            this.open = false;
            document.body.style.overflow = '';
        },
        onKeydown(e) {
            if (e.key === 'Escape') {
                this.closeModal();
            }
        },
    }));

    Alpine.data('chart', (element) => ({
        instance: null,
        init() {
            if (this.instance || !element || !element.dataset.chart) return;
            const config = JSON.parse(element.dataset.chart);
            const defaults = {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            usePointStyle: true,
                            color: document.documentElement.classList.contains('dark') ? '#b7b7c0' : '#72727f',
                        },
                    },
                },
                scales: config.scales === false ? undefined : {
                    x: {
                        grid: { color: 'rgba(128,128,140,0.08)' },
                        ticks: {
                            color: document.documentElement.classList.contains('dark') ? '#8f8f9c' : '#8f8f9c',
                        },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: 'rgba(128,128,140,0.08)' },
                        ticks: {
                            color: document.documentElement.classList.contains('dark') ? '#8f8f9c' : '#8f8f9c',
                        },
                    },
                },
            };
            this.instance = new Chart(this.$el, { ...config, options: { ...defaults, ...config.options } });
        },
        destroy() {
            if (this.instance) {
                this.instance.destroy();
                this.instance = null;
            }
        },
    }));

});

Alpine.start();

// ---------------------------------------------------------------------------
// JackAjax: global AJAX engine for toasts, table actions, filters, pagination
// and polling. All handlers are delegated at the document level so they keep
// working after sections of the page are re-rendered via fetch.
// ---------------------------------------------------------------------------
window.JackAjax = (() => {
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    async function request(method, url, data = null, { headers = {}, silent = false, defaultMessage = null } = {}) {
        const finalHeaders = { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken(), ...headers };
        let body = null;
        if (data !== null && data !== undefined) {
            if (data instanceof FormData) {
                body = data;
            } else {
                finalHeaders['Content-Type'] = 'application/json';
                body = JSON.stringify(data);
            }
        }

        let res;
        try {
            res = await fetch(url, { method, headers: finalHeaders, body, credentials: 'same-origin', redirect: 'follow' });
        } catch (err) {
            if (!silent) toast('Network error. Please try again.', 'error');
            throw err;
        }

        if (res.status === 401) {
            if (!silent) toast('Your session has expired. Please log in again.', 'error');
            setTimeout(() => window.location.reload(), 1200);
            throw new Error('Unauthenticated');
        }

        if (res.status === 419) {
            if (!silent) toast('Your session has expired. Please refresh the page.', 'error');
            throw new Error('CSRF token mismatch');
        }

        const ct = res.headers.get('content-type') || '';

        if (res.status === 422 && ct.includes('application/json')) {
            const body = await res.json();
            const msg = body.message
                || (body.errors ? Object.values(body.errors).flat().join(' ') : null)
                || 'Please correct the highlighted errors.';
            if (!silent) toast(msg, 'error');
            const err = new Error(msg);
            err.validation = true;
            err.data = body;
            throw err;
        }

        if (ct.includes('application/json')) {
            const body = await res.json();
            if (!res.ok) {
                if (!silent) toast(body.message || 'Request failed.', 'error');
                const err = new Error(body.message || 'Request failed');
                err.response = { status: res.status, data: body };
                throw err;
            }
            if (!silent) {
                if (body.ok === false) {
                    toast(body.message || 'Action failed.', 'error');
                } else if (body.error) {
                    toast(body.error, 'error');
                } else if (body.message) {
                    toast(body.message, body.success === false ? 'error' : 'success');
                } else if (defaultMessage) {
                    toast(defaultMessage, 'success');
                }
            }
            return body;
        }

        if (!res.ok) {
            if (!silent) toast(`Request failed (${res.status}).`, 'error');
            throw new Error(`HTTP ${res.status}`);
        }

        return { ok: true };
    }

    /**
     * Submit a form over AJAX. Serializes the native FormData, fires the
     * request, toasts the response and refreshes the targeted section.
     */
    async function submitForm(form, { defaultMessage = null } = {}) {
        const data = new FormData(form);
        const method = (form.getAttribute('method') || 'POST').toUpperCase();
        await request(method, form.action, data, { defaultMessage });
        if (form.hasAttribute('data-ajax-reset')) form.reset();
        if (form.hasAttribute('data-ajax-dispatch')) {
            const evt = form.getAttribute('data-ajax-dispatch');
            const val = form.getAttribute('data-ajax-dispatch-value') || '';
            window.dispatchEvent(new CustomEvent(evt, { detail: val }));
        }
        await refreshAfter(form);
    }

    /**
     * After an in-place action, refresh the relevant section of the page.
     * - form[data-refresh="page"]     → full reload (fallback)
     * - form[data-refresh="#sel"]     → swap those container(s)
     * - form[data-refresh="off"]      → do nothing
     * - otherwise                     → refresh the closest [data-ajax-table]
     */
    async function refreshAfter(source) {
        const explicit = source.dataset.refresh;
        if (explicit === 'off' || explicit === 'none') return;
        if (explicit === 'page') {
            window.location.reload();
            return;
        }
        if (explicit) {
            return swapContainers(explicit);
        }
        const container = source.closest('[data-ajax-table]');
        if (container) {
            const id = container.getAttribute('data-ajax-table');
            return swapContainers(`[data-ajax-table="${id}"]`);
        }
    }

    /**
     * Fetch the current URL and swap the DOM of the matching container(s).
     * Used for AJAX pagination, filters and post-action refreshes.
     */
    async function swapContainers(selector) {
        const selectors = selector.split(',').map((s) => s.trim()).filter(Boolean);
        const targets = selectors.flatMap((s) => Array.from(document.querySelectorAll(s)));
        if (targets.length === 0) return;

        let html;
        try {
            const res = await fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok) return;
            html = await res.text();
        } catch (err) {
            return;
        }

        const doc = new DOMParser().parseFromString(html, 'text/html');
        for (const selector of selectors) {
            const oldEl = document.querySelector(selector);
            const newEl = doc.querySelector(selector);
            if (oldEl && newEl) {
                oldEl.replaceWith(newEl);
                if (window.Alpine && typeof Alpine.initTree === 'function') {
                    Alpine.initTree(newEl);
                }
            }
        }
    }

    // --- Delegated event handlers ------------------------------------------

    // AJAX form submit (data-ajax) – e.g. in-table status/delete actions.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
        if (!form.hasAttribute('data-ajax')) return;
        e.preventDefault();
        submitForm(form).catch(() => {});
    });

    // AJAX filter form (data-ajax-filter) – GET, swaps the target table.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
        if (!form.hasAttribute('data-ajax-filter')) return;
        e.preventDefault();

        const target = form.dataset.target || '[data-ajax-table]';
        const url = new URL(form.action);
        const params = new URLSearchParams(new FormData(form));
        params.forEach((value, key) => { if (value === '') params.delete(key); });
        url.search = params.toString();
        history.replaceState({}, '', url.href);
        swapContainers(target);
    });

    // "Clear" link inside an AJAX filter area.
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-ajax-clear]');
        if (!link || e.defaultPrevented) return;
        e.preventDefault();
        const target = link.dataset.target || '[data-ajax-table]';
        const form = link.closest('form[data-ajax-filter]');
        if (form) form.reset();
        history.replaceState({}, '', link.href);
        swapContainers(target);
    });

    // Standalone AJAX actions (data-ajax-url) – buttons/links without a form.
    document.addEventListener('click', async (e) => {
        const el = e.target.closest('[data-ajax-url]');
        if (!el || e.defaultPrevented) return;
        e.preventDefault();
        const method = (el.dataset.ajaxMethod || 'POST').toUpperCase();
        const confirmText = el.dataset.ajaxConfirm;
        const action = () => request(method, el.dataset.ajaxUrl, null, {
            defaultMessage: el.dataset.ajaxMessage || null,
        }).then(() => refreshAfter(el));

        if (confirmText) {
            window.dispatchEvent(new CustomEvent('confirm-ask', {
                detail: { action, options: { title: el.dataset.ajaxConfirmTitle || 'Are you sure?', message: confirmText, confirmText: el.dataset.ajaxConfirmButton || 'Confirm' } },
            }));
            return;
        }

        try {
            await action();
        } catch (err) { /* toasts already shown */ }
    });

    // AJAX pagination links (data-ajax-page) inside a [data-ajax-table].
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-ajax-page]');
        if (!link || e.defaultPrevented) return;
        const container = link.closest('[data-ajax-table]');
        if (!container) return;
        e.preventDefault();
        const id = container.getAttribute('data-ajax-table');
        history.replaceState({}, '', link.href);
        swapContainers(`[data-ajax-table="${id}"]`);
    });

    // Generic AJAX navigation links (data-ajax-link) – same-page filters/cards.
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[data-ajax-link]');
        if (!link || e.defaultPrevented) return;
        const target = link.dataset.target || '[data-ajax-table]';
        e.preventDefault();
        history.replaceState({}, '', link.href);
        swapContainers(target);
    });

    // --- Real-time polling --------------------------------------------------
    // Elements with data-poll="N" are re-fetched (and swapped) at most once
    // every N seconds. Set data-polled-at on refresh to keep the interval.
    setInterval(() => {
        document.querySelectorAll('[data-poll]').forEach((el) => {
            const seconds = parseInt(el.dataset.poll, 10) || 30;
            const last = parseInt(el.dataset.polledAt || '0', 10);
            if (Date.now() - last < seconds * 1000) return;
            el.dataset.polledAt = Date.now();
            const id = el.getAttribute('data-ajax-table');
            const selector = id ? `[data-ajax-table="${id}"]` : '[data-ajax-table]';
            swapContainers(selector).then(() => {
                const fresh = document.querySelector(selector);
                if (fresh) fresh.dataset.polledAt = Date.now();
            });
        });
    }, 10000);

    return { request, submitForm, swapContainers, refreshAfter };
})();

// ---------------------------------------------------------------------------
// Page forms: submit create/edit forms with fetch, keep the SPA shell and show
// field errors inline. Opt in with <form data-ajax-form>.
// ---------------------------------------------------------------------------
(() => {
    const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const INVALID = ['!border-red-500', 'focus:!ring-red-400'];

    const nameSelector = (name) => `[name="${String(name).replace(/"/g, '\\"')}"]`;

    function findField(form, name) {
        const base = String(name).replace(/\[\]$/, '');
        return form.querySelector(nameSelector(name))
            || form.querySelector(nameSelector(name + '[]'))
            || form.querySelector(nameSelector(base + '[]'));
    }

    function errorNode(form, name) {
        const key = String(name).replace(/\[\]$/, '');
        return Array.from(form.querySelectorAll('[data-form-error]'))
            .find((el) => el.getAttribute('data-form-error') === key);
    }

    function clearField(form, field) {
        const name = field.getAttribute('name');
        if (!name) return;

        field.removeAttribute('aria-invalid');
        field.classList.remove(...INVALID);

        const node = errorNode(form, name);
        if (node) {
            node.textContent = '';
            node.hidden = true;
        }
    }

    function clearErrors(form) {
        form.querySelectorAll('[data-form-error]').forEach((el) => {
            el.textContent = '';
            el.hidden = true;
        });
        form.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
            el.removeAttribute('aria-invalid');
            el.classList.remove(...INVALID);
        });
    }

    function showErrors(form, errors) {
        let first = null;

        Object.entries(errors || {}).forEach(([name, messages]) => {
            const message = Array.isArray(messages) ? messages[0] : messages;
            const field = findField(form, name);

            if (field) {
                field.classList.add(...INVALID);
                field.setAttribute('aria-invalid', 'true');
                if (!first) first = field;
            }

            const node = errorNode(form, name);
            if (node) {
                node.textContent = message;
                node.hidden = false;
            }
        });

        if (first) {
            first.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (typeof first.focus === 'function') first.focus({ preventScroll: true });
        }
    }

    async function submit(form) {
        if (form.dataset.submitting === '1') return;

        form.dataset.submitting = '1';
        clearErrors(form);

        const buttons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
        buttons.forEach((btn) => { btn.disabled = true; });

        try {
            const method = (form.getAttribute('method') || 'POST').toUpperCase();

            // GET forms (filters, reports, pickers): open the new URL in the SPA.
            if (method === 'GET') {
                const url = new URL(form.action, window.location.origin);
                const params = new URLSearchParams(new FormData(form));
                params.forEach((value, key) => { if (value === '') params.delete(key); });
                url.search = params.toString();

                if (window.JackSpa) {
                    window.JackSpa.visit(url.href);
                } else {
                    window.location.href = url.href;
                }
                return;
            }

            const res = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                credentials: 'same-origin',
                redirect: 'follow',
            });

            if (res.status === 401) {
                window.location.reload();
                return;
            }

            // Not a JSON answer (a download or another non-AJAX response):
            // let the browser post the form the normal way.
            if (!(res.headers.get('content-type') || '').includes('application/json')) {
                form.removeAttribute('data-ajax-form');
                form.dataset.submitting = '';
                form.submit();
                return;
            }

            const body = await res.json();

            if (res.status === 422) {
                showErrors(form, body.errors);
                window.toast?.(body.message || 'Please correct the highlighted fields.', 'error');
                return;
            }

            if (!res.ok) {
                window.toast?.(body.message || `Request failed (${res.status}).`, 'error');
                return;
            }

            window.toast?.(body.message || 'Saved.', 'success');

            const target = body.redirect;

            // Some pages add styles or scripts to <head> (a partial swap cannot).
            if (target && form.hasAttribute('data-ajax-reload')) {
                window.location.href = target;
                return;
            }

            if (target) {
                const samePage = target.split('#')[0] === window.location.href.split('#')[0];

                if (samePage) {
                    window.JackSpa ? window.JackSpa.refresh() : window.location.reload();
                } else if (window.JackSpa) {
                    window.JackSpa.visit(target);
                } else {
                    window.location.href = target;
                }
            } else if (window.JackSpa) {
                window.JackSpa.refresh();
            }
        } catch (err) {
            window.toast?.('Network error. Please check your connection and try again.', 'error');
        } finally {
            form.dataset.submitting = '';
            buttons.forEach((btn) => { btn.disabled = false; });
        }
    }

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
        if (!form.hasAttribute('data-ajax-form')) return;

        e.preventDefault();
        submit(form);
    });

    // Typing in a field clears its error state at once.
    document.addEventListener('input', (e) => {
        const field = e.target;
        if (!(field instanceof HTMLElement) || !field.getAttribute('name')) return;

        const form = field.closest('form[data-ajax-form]');
        if (!form || field.getAttribute('aria-invalid') !== 'true') return;

        clearField(form, field);
    });

    // The confirm dialog uses this to submit a delete form without its own
    // submit listener firing a second confirm prompt.
    window.JackPageForm = { submit };
})();

// SPA-style navigation: swap the page area for internal links instead of a full load.
initSpaNavigation();

// Page loading indicator: full-screen overlay that stays visible while a page
// navigates and until the target page has fully loaded.
(() => {
    const KEY = 'page-loading';
    const MAX_WAIT = 10000; // backstop only; normally hidden on the "load" event

    // Clear any navigation flag left by a previous page, even if it had no loader.
    const wasRedirect = sessionStorage.getItem(KEY) === '1';
    if (wasRedirect) sessionStorage.removeItem(KEY);

    const loader = document.getElementById('page-loader');
    if (!loader) return;

    const show = () => loader.classList.remove('hidden');
    let hideTimer = null;

    const hide = (delay = 0) => {
        clearTimeout(hideTimer);
        hideTimer = setTimeout(() => loader.classList.add('hidden'), delay);
    };

    // Only hrefs that trigger a full document navigation should show the loader.
    const navigatesDocument = (href) => {
        if (!href || href.startsWith('#') || /^javascript:/i.test(href)) return false;
        if (/^(mailto|tel|sms|whatsapp):/i.test(href)) return false;
        if (href.startsWith('http') && ! href.includes(window.location.hostname)) return false;
        return true;
    };

    document.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0 || e.defaultPrevented) return;

        const anchor = e.target.closest('a[href]');
        if (!anchor) return;

        const href = anchor.getAttribute('href');
        if (anchor.target === '_blank' || anchor.hasAttribute('download')) return;
        if (anchor.hasAttribute('x-on:click') || anchor.hasAttribute('@click')) return;
        if (! navigatesDocument(href)) return;

        sessionStorage.setItem(KEY, '1');
        show();
    });

    document.addEventListener('submit', (e) => {
        if (! e.defaultPrevented) {
            sessionStorage.setItem(KEY, '1');
        }
    });

    const started = performance.now();

    // Hide only once the document (and its sub-resources) has finished loading.
    const finish = () => {
        const elapsed = performance.now() - started;
        const min = wasRedirect ? 350 : 0; // avoid a jarring flash after a navigation
        hide(Math.max(0, min - elapsed));
    };

    if (document.readyState === 'complete') {
        // The page already finished loading while this script was being fetched.
        finish();
    } else {
        window.addEventListener('load', finish);

        // Back/forward cache restores the page without firing "load".
        window.addEventListener('pageshow', (e) => {
            if (e.persisted) hide();
        });

        // Long safety net for blocked sub-resources that prevent "load".
        hideTimer = setTimeout(finish, MAX_WAIT);
    }
})();
