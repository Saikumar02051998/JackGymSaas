/**
 * JackSpa – SPA-style navigation for the Blade application.
 *
 * It intercepts internal GET links, fetches the next page, swaps only the
 * <main> area (the sidebar, topbar and footer stay in place), updates the
 * title, the active sidebar item and the URL, and restores scroll position
 * on back/forward. Forms keep their normal full-page submit.
 *
 * Safety: it falls back to a normal navigation when a page uses a different
 * layout (print/login), returns a non-HTML file (exports), or pushes extra
 * bottom scripts (payment pages).
 */

const SKIP_PATH = /\/(print|export|download|logout|checkout|subscription)(\/|$)/i;

let controller = null;
let progressTimer = null;

function layoutKey() {
    return document.body?.dataset?.spaLayout || '';
}

function isModifiedClick(event) {
    return event.metaKey || event.ctrlKey || event.shiftKey || event.altKey;
}

export function spaHandlesLink(anchor, event = {}) {
    if (!anchor || !layoutKey()) return false;

    const target = anchor.getAttribute('target');
    if (target && target !== '' && target !== '_self') return false;
    if (anchor.hasAttribute('download')) return false;
    if (anchor.dataset.spa === 'false') return false;

    // Links owned by the existing AJAX engine.
    if (anchor.dataset.ajaxUrl || anchor.dataset.ajaxPage || anchor.dataset.ajaxLink || anchor.dataset.ajaxClear) {
        return false;
    }

    if (isModifiedClick(event)) return false;
    if (typeof event.button === 'number' && event.button !== 0) return false;

    const href = anchor.getAttribute('href');
    if (!href || href.startsWith('#') || /^(mailto|tel|sms|javascript):/i.test(href)) return false;

    let url;
    try {
        url = new URL(href, window.location.href);
    } catch (error) {
        return false;
    }

    if (url.origin !== window.location.origin) return false;
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return false;
    if (SKIP_PATH.test(url.pathname)) return false;

    return true;
}

function progress() {
    const wrapper = document.getElementById('spa-progress');

    return { wrapper, bar: wrapper?.querySelector('.spa-progress__bar') };
}

function startProgress() {
    const { wrapper, bar } = progress();
    if (!wrapper || !bar) return;

    clearInterval(progressTimer);
    wrapper.classList.add('is-active');
    wrapper.classList.remove('is-done');
    bar.style.transform = 'scaleX(0.06)';

    let value = 0.06;
    progressTimer = setInterval(() => {
        value = Math.min(value + (0.9 - value) * 0.2, 0.9);
        bar.style.transform = `scaleX(${value})`;
    }, 220);
}

function finishProgress() {
    const { wrapper, bar } = progress();
    if (!wrapper || !bar) return;

    clearInterval(progressTimer);
    wrapper.classList.add('is-done');
    bar.style.transform = 'scaleX(1)';

    setTimeout(() => {
        wrapper.classList.remove('is-active', 'is-done');
        bar.style.transform = 'scaleX(0)';
    }, 280);
}

function hardNavigate(url) {
    window.location.href = url;
}

/**
 * Scripts inserted through innerHTML/replaceWith do not run. Re-create each
 * script node so inline page scripts (chart data, form helpers) execute.
 */
function activateScripts(root) {
    root.querySelectorAll('script').forEach((old) => {
        const script = document.createElement('script');

        Array.from(old.attributes).forEach((attr) => {
            script.setAttribute(attr.name, attr.value);
        });

        script.textContent = old.textContent;
        old.replaceWith(script);
    });
}

function swapContent(doc, nextMain) {
    // Keep the server-rendered active state of the sidebars.
    const currentNavs = Array.from(document.querySelectorAll('[data-spa-nav]'));
    const nextNavs = Array.from(doc.querySelectorAll('[data-spa-nav]'));

    currentNavs.forEach((nav, index) => {
        if (nextNavs[index]) nav.innerHTML = nextNavs[index].innerHTML;
    });

    const current = document.querySelector('[data-spa-main]');
    if (!current) return;

    const main = document.importNode(nextMain, true);
    main.classList.add('spa-enter');
    current.replaceWith(main);

    activateScripts(main);

    document.title = doc.title;

    if (window.Alpine) {
        window.Alpine.initTree?.(main);

        try {
            window.Alpine.store('notifications')?.refresh?.();
        } catch (error) {
            /* store not ready – ignore */
        }
    }
}

async function navigate(target, { push = true, restoreScroll = null } = {}) {
    let url;

    try {
        url = new URL(target, window.location.href);
    } catch (error) {
        return;
    }

    const href = url.pathname + url.search + url.hash;

    if (controller) controller.abort();

    const current = new AbortController();
    controller = current;
    startProgress();

    let response;
    try {
        response = await fetch(url.href, {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'text/html,application/xhtml+xml' },
            signal: current.signal,
            redirect: 'follow',
        });
    } catch (error) {
        if (error.name === 'AbortError') return;
        finishProgress();
        hardNavigate(url.href);
        return;
    }

    if (controller !== current) return;

    if (!response.ok) {
        finishProgress();
        hardNavigate(url.href);
        return;
    }

    const type = response.headers.get('content-type') || '';
    if (!type.includes('text/html')) {
        finishProgress();
        hardNavigate(url.href);
        return;
    }

    // An expired session is redirected to the login page.
    if (new URL(response.url).pathname === '/login' && window.location.pathname !== '/login') {
        finishProgress();
        hardNavigate(response.url);
        return;
    }

    let html;
    try {
        html = await response.text();
    } catch (error) {
        finishProgress();
        hardNavigate(url.href);
        return;
    }

    if (controller !== current) return;

    const doc = new DOMParser().parseFromString(html, 'text/html');
    const nextMain = doc.querySelector('[data-spa-main]');
    const nextKey = doc.body?.dataset?.spaLayout || '';
    const pageScripts = doc.getElementById('spa-page-scripts');
    const hasBottomScripts = Boolean(pageScripts && pageScripts.querySelector('script, style, link'));

    if (!nextMain || nextKey !== layoutKey() || hasBottomScripts) {
        finishProgress();
        hardNavigate(url.href);
        return;
    }

    if (push) {
        history.replaceState({ ...(history.state || {}), scrollY: window.scrollY }, '');
        history.pushState({ spa: true, scrollY: 0 }, '', href);
    }

    swapContent(doc, nextMain);

    controller = null;
    finishProgress();

    if (restoreScroll !== null) {
        window.scrollTo(0, restoreScroll);
    } else {
        window.scrollTo(0, 0);
    }
}

function onClick(event) {
    if (event.defaultPrevented) return;

    const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!anchor || !spaHandlesLink(anchor, event)) return;

    event.preventDefault();
    navigate(anchor.getAttribute('href'));
}

function onPopState(event) {
    const state = event.state;
    if (!state || !state.spa) return;

    navigate(window.location.pathname + window.location.search + window.location.hash, {
        push: false,
        restoreScroll: Number(state.scrollY) || 0,
    });
}

export function initSpaNavigation() {
    if (!layoutKey() || window.__jackSpa) return;

    window.__jackSpa = true;

    if ('scrollRestoration' in history) {
        history.scrollRestoration = 'manual';
    }

    document.addEventListener('click', onClick);
    window.addEventListener('popstate', onPopState);

    // Small public API for programmatic navigation.
    window.JackSpa = {
        visit: (url) => navigate(url),
        refresh: () => navigate(window.location.pathname + window.location.search, { push: false }),
    };
}
