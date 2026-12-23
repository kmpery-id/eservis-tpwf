// Scrollbar gelembung muncul saat menggulir lalu sembunyi otomatis (ala macOS/iOS).
// Di layout HP (≤900px), pil overlay tampil di antara topbar dan bottom nav.
// Diporting dari _ref/frontend/src/lib/scrollbarAutohide.ts.

const HIDE_AFTER_MS = 900;
const timers = new WeakMap();
let installed = false;
let pageThumb = null;
let pageThumbTimer = 0;

function showPageThumb() {
    if (!window.matchMedia('(max-width: 900px)').matches) {
        return;
    }
    const root = document.documentElement;
    const max = root.scrollHeight - window.innerHeight;
    if (max <= 1) {
        return;
    }

    if (!pageThumb || !pageThumb.isConnected) {
        pageThumb = document.createElement('div');
        pageThumb.className = 'page-scroll-thumb';
        pageThumb.setAttribute('aria-hidden', 'true');
        document.body.appendChild(pageThumb);
    }

    const topbar = document.querySelector('.topbar')?.getBoundingClientRect();
    const nav = document.querySelector('.mobile-bottom-nav')?.getBoundingClientRect();
    const trackTop = Math.max(0, topbar && topbar.bottom > 0 ? topbar.bottom : 0) + 6;
    const trackBottom =
        (nav && nav.height > 0 && nav.top < window.innerHeight ? nav.top : window.innerHeight) - 6;
    const track = Math.max(40, trackBottom - trackTop);
    const thumb = Math.max(32, Math.min(track, (track * window.innerHeight) / root.scrollHeight));
    const y = trackTop + (track - thumb) * Math.min(1, Math.max(0, root.scrollTop / max));

    pageThumb.style.height = `${thumb}px`;
    pageThumb.style.transform = `translateY(${y}px)`;
    pageThumb.classList.add('is-visible');

    window.clearTimeout(pageThumbTimer);
    pageThumbTimer = window.setTimeout(() => {
        pageThumb?.classList.remove('is-visible');
    }, HIDE_AFTER_MS);
}

export function setupScrollbarAutohide() {
    if (typeof window === 'undefined' || installed) {
        return;
    }
    installed = true;

    document.addEventListener(
        'scroll',
        (event) => {
            const target =
                event.target === document ? document.documentElement : event.target;
            if (!(target instanceof Element)) {
                return;
            }
            if (!target.hasAttribute('data-scrolling')) {
                target.setAttribute('data-scrolling', '');
            }
            const prev = timers.get(target);
            if (prev) {
                window.clearTimeout(prev);
            }
            timers.set(
                target,
                window.setTimeout(() => target.removeAttribute('data-scrolling'), HIDE_AFTER_MS),
            );
            if (target === document.documentElement) {
                showPageThumb();
            }
        },
        { capture: true, passive: true },
    );
}
