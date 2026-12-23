// Animasi geser ala iOS antar halaman Detail Tiket (push masuk detail, pop kembali).
// Mendukung Cross-Document View Transitions API (pageswap/pagereveal) + fallback halus WAAPI.
// Diporting dari _ref/frontend/src/lib/pageSlide.ts.

import { prefersReducedMotion } from './spring';

const DETAIL_PATH = /\/services\/\d+\/?$/;
const STORAGE_KEY = 'eservis:page-slide';
const MAX_AGE_MS = 3000;

let clearTimer = 0;
let installed = false;

export function isTicketDetailPath(to) {
    return DETAIL_PATH.test(String(to || '').split(/[?#]/)[0]);
}

function storeSlide(direction) {
    try {
        sessionStorage.setItem(
            STORAGE_KEY,
            JSON.stringify({ dir: direction, at: Date.now() }),
        );
    } catch {
        // Abaikan jika sessionStorage tidak tersedia (mis. mode privat ketat).
    }
}

function consumeStoredSlide() {
    try {
        const raw = sessionStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return null;
        }
        sessionStorage.removeItem(STORAGE_KEY);
        const parsed = JSON.parse(raw);
        if (
            parsed &&
            (parsed.dir === 'push' || parsed.dir === 'pop') &&
            Date.now() - Number(parsed.at || 0) < MAX_AGE_MS
        ) {
            return parsed.dir;
        }
    } catch {
        // Abaikan galat parsing.
    }
    return null;
}

export function markPageSlide(direction) {
    if (typeof document === 'undefined' || prefersReducedMotion()) {
        return;
    }
    if (direction !== 'push' && direction !== 'pop') {
        return;
    }
    document.documentElement.dataset.pageSlide = direction;
    storeSlide(direction);
    window.clearTimeout(clearTimer);
    clearTimer = window.setTimeout(() => {
        delete document.documentElement.dataset.pageSlide;
    }, 900);
}

export function navigateWithPageSlide(href, direction = null) {
    if (!href) {
        return;
    }
    if (direction === 'push' || direction === 'pop') {
        markPageSlide(direction);
    } else if (
        isTicketDetailPath(href) &&
        !isTicketDetailPath(window.location.pathname)
    ) {
        markPageSlide('push');
    }
    window.location.assign(href);
}

export function setupPageSlide() {
    if (typeof window === 'undefined' || installed) {
        return;
    }
    installed = true;

    document.addEventListener(
        'click',
        (event) => {
            if (
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey
            ) {
                return;
            }
            const anchor = event.target?.closest?.('a[href]');
            if (!(anchor instanceof HTMLAnchorElement) || anchor.target === '_blank') {
                return;
            }
            const explicit = anchor.dataset.pageSlide;
            if (explicit === 'push' || explicit === 'pop') {
                markPageSlide(explicit);
                return;
            }
            if (
                anchor.origin === window.location.origin &&
                isTicketDetailPath(anchor.pathname) &&
                !isTicketDetailPath(window.location.pathname)
            ) {
                markPageSlide('push');
            }
        },
        { capture: true },
    );

    // Koreksi orkestrator (T16b): transisi lintas dokumen bisa dibatalkan browser (navigasi cepat, halaman
    // tujuan tanpa opt-in). Promise ready/finished/updateCallbackDone lalu ditolak dan tercatat sebagai galat
    // konsol bila tidak ditangani. Tangani di halaman asal (pageswap) dan tujuan (pagereveal).
    window.addEventListener('pageswap', (event) => silenceTransition(event.viewTransition));

    window.addEventListener('pagereveal', (event) => silenceTransition(event.viewTransition));

    // D-17: transisi lintas dokumen tidak dipakai (bisa dibatalkan browser → galat konsol); selalu animasi WAAPI.
    const dir = consumeStoredSlide();
    if (dir && !prefersReducedMotion()) {
        requestAnimationFrame(() => playFallbackSlideIn(dir));
    }
}

function silenceTransition(transition) {
    if (!transition) {
        return;
    }
    for (const key of ['ready', 'finished', 'updateCallbackDone']) {
        transition[key]?.catch?.(() => {});
    }
}

function playFallbackSlideIn(direction) {
    const surface = document.querySelector('.page-view-surface');
    if (!(surface instanceof HTMLElement) || typeof surface.animate !== 'function') {
        return;
    }
    const fromX = direction === 'push' ? '28px' : '-28px';
    surface.animate(
        [
            { opacity: 0.72, transform: `translateX(${fromX})` },
            { opacity: 1, transform: 'translateX(0)' },
        ],
        { duration: 260, easing: 'cubic-bezier(0.32, 0.72, 0, 1)' },
    );
}
