// Efek memantul untuk tombol (ditekan mengecil, dilepas menggembung kecil lalu tenang).
// Memakai properti CSS `scale` agar tidak menimpa transform posisi/animasi lain.
// Diporting dari _ref/frontend/src/lib/pressBounce.ts.

import { prefersReducedMotion } from './spring';

const TARGET_SELECTOR =
    'button, [role="button"], a.primary-button, a.secondary-button, a.danger-button, a.whatsapp-button, a.icon-button, a.nav-link, summary.nav-link, a.sidebar-submenu-link, a.dashboard-highlight-card, a.dashboard-status-item';

const SKIP_SELECTOR = [
    '.custom-select-option',
    '[role="option"]',
    '[role="menuitem"]',
    '.custom-date-day',
    'th button',
    '.password-toggle',
    '[data-no-bounce]',
].join(',');

let held = null;
let installed = false;

function resolveTarget(event) {
    const el = event.target?.closest?.(TARGET_SELECTOR);
    if (!(el instanceof HTMLElement)) {
        return null;
    }
    if (el.matches(SKIP_SELECTOR) || el.closest('[data-no-bounce]')) {
        return null;
    }
    if (el.disabled || el.getAttribute('aria-disabled') === 'true') {
        return null;
    }
    if (typeof el.animate !== 'function') {
        return null;
    }
    return el;
}

function amplitude(el) {
    const rect = el.getBoundingClientRect();
    return Math.min(1, Math.max(0.28, 56 / Math.max(rect.width, rect.height, 1)));
}

function release(el, amp, from) {
    el.animate(
        [
            { scale: String(from) },
            { scale: String(1 + 0.08 * amp), offset: 0.45 },
            { scale: String(1 - 0.03 * amp), offset: 0.75 },
            { scale: '1' },
        ],
        { duration: 440, easing: 'ease-out' },
    );
}

export function setupPressBounce() {
    if (typeof window === 'undefined' || installed) {
        return;
    }
    installed = true;
    document.documentElement.dataset.pressBounce = 'true';

    document.addEventListener(
        'pointerdown',
        (event) => {
            if (event.button !== 0 || prefersReducedMotion()) {
                return;
            }
            const el = resolveTarget(event);
            if (!el) {
                return;
            }
            const amp = amplitude(el);
            const anim = el.animate([{ scale: '1' }, { scale: String(1 - 0.08 * amp) }], {
                duration: 140,
                easing: 'cubic-bezier(0.32, 0.72, 0, 1)',
                fill: 'forwards',
            });
            held = { el, amp, anim };
        },
        { capture: true, passive: true },
    );

    const onRelease = () => {
        if (!held) {
            return;
        }
        const { el, amp, anim } = held;
        held = null;
        const from = Number(getComputedStyle(el).scale) || 1 - 0.08 * amp;
        anim.cancel();
        if (el.isConnected) {
            release(el, amp, from);
        }
    };

    window.addEventListener('pointerup', onRelease, { capture: true, passive: true });
    window.addEventListener('pointercancel', onRelease, { capture: true, passive: true });

    // Aktivasi keyboard (Enter/Spasi): tetap memantul tanpa fase tekan.
    document.addEventListener(
        'click',
        (event) => {
            if (event.detail !== 0 || prefersReducedMotion()) {
                return;
            }
            const el = resolveTarget(event);
            if (el) {
                const amp = amplitude(el);
                release(el, amp, 1 - 0.08 * amp);
            }
        },
        { capture: true, passive: true },
    );
}
