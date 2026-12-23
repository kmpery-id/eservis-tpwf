// Animasi morph (FLIP clip-path + pegas SwiftUI) & bubble modal ala aplikasi asli.
// Diporting dari _ref/frontend/src/lib/morph.ts dan _ref/frontend/src/lib/bubble.ts.

import {
    clamp01,
    easeIn,
    easeInOut,
    easeOut,
    prefersReducedMotion,
    sampleTimes,
    springTrack,
    tween,
} from './spring';

const OPEN_MS = 480;
const CLOSE_MS = 240;
const CONTENT_BLUR = 10;
const SQUEEZE = 0.62;
const POP_FLASH = 0.16;
const BLOB_MAX = 90;

/**
 * Mengembangkan panel dari kotak `anchor` (mode="open") atau menyusutkannya kembali
 * ke `anchor` (mode="close") dengan clip-path elips + pegas lebar/tinggi terpisah.
 */
export function morphPanel(panel, anchor, mode, anchorRect = null) {
    if (!panel || !anchor || typeof panel.animate !== 'function' || prefersReducedMotion()) {
        return null;
    }

    const p = panel.getBoundingClientRect();
    const a = anchorRect || anchor.getBoundingClientRect();
    if (!p.width || !p.height || !a.width || !a.height) {
        return null;
    }

    const amp = Math.max(0.25, Math.min(1, 160 / Math.max(p.width, p.height)));
    const jx = (v) => 1 + (v - 1) * amp;

    const top = Math.max(0, a.top - p.top);
    const left = Math.max(0, a.left - p.left);
    const right = Math.max(0, p.right - a.right);
    const bottom = Math.max(0, p.bottom - a.bottom);

    const panelRadius = parseFloat(getComputedStyle(panel).borderTopLeftRadius) || 22;
    const ac = getComputedStyle(anchor);
    const corners = [
        ac.borderTopLeftRadius,
        ac.borderBottomLeftRadius,
        ac.borderTopRightRadius,
        ac.borderBottomRightRadius,
    ].map((v) => parseFloat(v) || 0);
    const anchorRadius = Math.min(a.height / 2, Math.max(...corners) || a.height / 2);

    const open = mode === 'open';
    const origin = `${left + a.width / 2}px ${top + a.height / 2}px`;
    const baseShadow = getComputedStyle(panel).boxShadow;
    const shadow = (alpha) =>
        `${baseShadow && baseShadow !== 'none' ? `${baseShadow}, ` : ''}inset 0 0 0 100vmax rgba(255, 255, 255, ${alpha.toFixed(4)})`;

    const total = open ? OPEN_MS : CLOSE_MS;
    const wide = open
        ? springTrack(0, [{ at: 60, to: 1, response: 0.3, damping: 0.9 }], total)
        : springTrack(1, [{ at: 0, to: 0, response: 0.2, damping: 1 }], total);
    const tall = open
        ? springTrack(0, [{ at: 60, to: 1, response: 0.24, damping: 0.88 }], total)
        : springTrack(1, [{ at: 0, to: 0, response: 0.22, damping: 1 }], total);
    const squeeze = open
        ? springTrack(
              1,
              [
                  { at: 0, to: SQUEEZE, response: 0.08, damping: 1 },
                  { at: 60, to: 1, response: 0.24, damping: 0.86 },
              ],
              total,
          )
        : null;

    const frames = sampleTimes(total).map((t) => {
        const last = t === total;
        const w = last ? (open ? 1 : 0) : wide[t];
        const h = last ? (open ? 1 : 0) : tall[t];
        const pw = clamp01(w);
        const ph = clamp01(h);
        const settle = open ? tween(t, 150, 160, easeInOut) : 1 - tween(t, 0, 80, easeIn);
        const curW = p.width - (left + right) * (1 - pw);
        const curH = p.height - (top + bottom) * (1 - ph);
        const grow = Math.max(pw, ph);
        const bx = anchorRadius + (Math.min(curW / 2, BLOB_MAX) - anchorRadius) * grow;
        const by = anchorRadius + (Math.min(curH / 2, BLOB_MAX) - anchorRadius) * grow;
        const rx = bx + (Math.min(panelRadius, bx) - bx) * settle;
        const ry = by + (Math.min(panelRadius, by) - by) * settle;
        const over = (v, full, from) =>
            1 + Math.max(0, v - 1) * ((full - from) / full) * amp;
        const s = last || !squeeze ? 1 : squeeze[t];

        const frame = {
            offset: t / total,
            clipPath: `inset(${(top * (1 - ph)).toFixed(2)}px ${(right * (1 - pw)).toFixed(2)}px ${(bottom * (1 - ph)).toFixed(2)}px ${(left * (1 - pw)).toFixed(2)}px round ${rx.toFixed(2)}px / ${ry.toFixed(2)}px)`,
            transform: `scale(${(over(w, p.width, a.width) * s).toFixed(4)}, ${(over(h, p.height, a.height) * s).toFixed(4)})`,
            transformOrigin: origin,
        };

        if (open) {
            const flash = last
                ? 0
                : t < 60
                  ? easeOut(clamp01(t / 30))
                  : 1 - clamp01((t - 60) / 120);
            frame.boxShadow = shadow(POP_FLASH * flash);
        }

        return frame;
    });

    const anim = panel.animate(frames, {
        duration: total,
        easing: 'linear',
        fill: open ? 'none' : 'forwards',
    });

    const ax = a.left + a.width / 2;
    const ay = a.top + a.height / 2;
    const hidden = { opacity: 0, filter: `blur(${CONTENT_BLUR}px)`, transform: `scale(${jx(0.9)})` };
    const blurred = {
        opacity: 0.55,
        filter: `blur(${CONTENT_BLUR}px)`,
        transform: `scale(${jx(0.9)})`,
    };
    const shown = { opacity: 1, filter: 'blur(0px)', transform: 'scale(1)' };

    for (const child of Array.from(panel.children)) {
        if (!(child instanceof HTMLElement) || child.hasAttribute('data-morph-static')) {
            continue;
        }
        const r = child.getBoundingClientRect();
        const childOrigin = `${ax - r.left}px ${ay - r.top}px`;
        child.animate(
            open
                ? [
                      { ...hidden, transformOrigin: childOrigin },
                      { ...blurred, transformOrigin: childOrigin, offset: 0.25 },
                      { ...shown, transformOrigin: childOrigin },
                  ]
                : [
                      { ...shown, transformOrigin: childOrigin },
                      { ...blurred, transformOrigin: childOrigin, offset: 0.35 },
                      { ...hidden, transformOrigin: childOrigin },
                  ],
            open
                ? { duration: 240, easing: 'ease-out' }
                : { duration: 150, easing: 'ease-in', fill: 'forwards' },
        );
    }

    return anim;
}

/** Setelah panel kembali jadi tombol: denyut kenyal halus (1.04x lalu tenang). */
export function anchorJelly(anchor) {
    if (!anchor || typeof anchor.animate !== 'function' || prefersReducedMotion()) {
        return;
    }

    const total = 640;
    const track = springTrack(
        0,
        [
            { at: 0, to: 1, response: 0.1, damping: 0.7 },
            { at: 70, to: 0, response: 0.34, damping: 0.48 },
        ],
        total,
    );
    const frames = sampleTimes(total).map((t) => {
        const s = t === total ? 1 : 1 + 0.04 * track[t];
        return { offset: t / total, scale: `${s.toFixed(4)} ${s.toFixed(4)}` };
    });

    requestAnimationFrame(() => {
        if (anchor.isConnected) {
            anchor.animate(frames, { duration: total, easing: 'linear' });
        }
    });
}

/**
 * Animasi tutup popover native (seperti menu profil): membuat salinan sementara (ghost)
 * yang menyusut ke tombol pemicu lalu menjalankan anchorJelly.
 */
export function playPopoverCloseGhost(popover, trigger, ghostClass = 'profile-menu-ghost') {
    if (!popover || !trigger) {
        return;
    }

    const rect = popover.getBoundingClientRect();
    const restore = () => {
        delete trigger.dataset.island;
        anchorJelly(trigger);
    };

    if (!rect.width || !rect.height || prefersReducedMotion()) {
        delete trigger.dataset.island;
        return;
    }

    const ghost = popover.cloneNode(true);
    if (!(ghost instanceof HTMLElement)) {
        delete trigger.dataset.island;
        return;
    }

    // Koreksi orkestrator (T16b): salinan hanya untuk animasi — jangan dievaluasi ulang oleh Alpine
    // (atribut x-text/:src di dalamnya kehilangan scope → galat 'url/note is not defined').
    ghost.setAttribute('x-ignore', '');
    ghost.removeAttribute('x-data');
    ghost.removeAttribute('popover');
    ghost.removeAttribute('id');
    ghost.removeAttribute('role');
    ghost.querySelectorAll('[id]').forEach((node) => node.removeAttribute('id'));
    ghost.setAttribute('aria-hidden', 'true');
    ghost.classList.remove('is-native-popover');
    ghost.classList.add(ghostClass);
    Object.assign(ghost.style, {
        left: `${rect.left}px`,
        top: `${rect.top}px`,
        width: `${rect.width}px`,
        height: `${rect.height}px`,
        right: 'auto',
    });
    document.body.appendChild(ghost);

    const anim = morphPanel(ghost, trigger, 'close');
    if (!anim) {
        ghost.remove();
        delete trigger.dataset.island;
        return;
    }

    anim.onfinish = () => {
        ghost.remove();
        restore();
    };
    anim.oncancel = () => {
        ghost.remove();
        delete trigger.dataset.island;
    };
    window.setTimeout(() => {
        if (ghost.isConnected) {
            ghost.remove();
            delete trigger.dataset.island;
        }
    }, 800);
}

// ---------- Modal gelembung (bubble open / close) ----------

let lastPointer = null;
let bubbleInstalled = false;

export function setupBubbleSource() {
    if (typeof window === 'undefined' || bubbleInstalled) {
        return;
    }
    bubbleInstalled = true;
    document.addEventListener(
        'pointerdown',
        (event) => {
            const el = event.target?.closest?.(
                'button, a, [role="button"], [role="menuitem"], [role="option"], label, tr, summary',
            );
            if (el) {
                lastPointer = { el, at: performance.now() };
            }
        },
        { capture: true, passive: true },
    );
}

function visibleBox(el) {
    if (!el || !el.isConnected) {
        return null;
    }
    const r = el.getBoundingClientRect();
    if (r.width < 4 || r.height < 4) {
        return null;
    }
    if (
        r.bottom < 0 ||
        r.top > window.innerHeight ||
        r.right < 0 ||
        r.left > window.innerWidth
    ) {
        return null;
    }
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || Number(cs.opacity) === 0) {
        return null;
    }
    const radius = Math.min(r.height / 2, parseFloat(cs.borderTopLeftRadius) || 12);
    return { left: r.left, top: r.top, width: r.width, height: r.height, radius };
}

export function pickBubbleSource(fallback) {
    const recent = lastPointer && performance.now() - lastPointer.at < 1500 ? lastPointer.el : null;
    const candidate = recent || fallback;
    return visibleBox(candidate) ? candidate : null;
}

function bubbleFrames(panel, src) {
    const p = panel.getBoundingClientRect();
    const s = Math.max(0.04, Math.min(1, Math.max(src.width / p.width, src.height / p.height)));
    const dx = src.left + src.width / 2 - (p.left + p.width / 2);
    const dy = src.top + src.height / 2 - (p.top + p.height / 2);
    const vw = Math.min(p.width, src.width / s);
    const vh = Math.min(p.height, src.height / s);
    const ix = (p.width - vw) / 2;
    const iy = (p.height - vh) / 2;
    const radius = parseFloat(getComputedStyle(panel).borderTopLeftRadius) || 22;

    return {
        from: {
            transform: `translate(${dx}px, ${dy}px) scale(${s})`,
            clipPath: `inset(${iy}px ${ix}px round ${src.radius / s}px)`,
        },
        to: {
            transform: 'translate(0px, 0px) scale(1)',
            clipPath: `inset(0px 0px round ${radius}px)`,
        },
        big: Math.max(p.width, p.height),
    };
}

function fadeBubbleChildren(panel, open) {
    for (const child of Array.from(panel.children)) {
        if (!(child instanceof HTMLElement)) {
            continue;
        }
        child.animate(
            open
                ? [
                      { opacity: 0, filter: 'blur(8px)' },
                      { opacity: 0, filter: 'blur(8px)', offset: 0.25 },
                      { opacity: 1, filter: 'blur(0px)' },
                  ]
                : [
                      { opacity: 1, filter: 'blur(0px)' },
                      { opacity: 0, filter: 'blur(6px)', offset: 0.45 },
                      { opacity: 0, filter: 'blur(6px)' },
                  ],
            {
                duration: open ? 520 : 360,
                easing: 'ease-out',
                fill: open ? 'none' : 'forwards',
            },
        );
    }
}

export function bubbleOpen(panel, backdrop, source) {
    if (!panel || typeof panel.animate !== 'function' || prefersReducedMotion()) {
        return;
    }

    panel.getAnimations().forEach((a) => a.cancel());
    backdrop?.animate?.([{ opacity: 0 }, { opacity: 1 }], {
        duration: 220,
        easing: 'ease-out',
    });

    const src = visibleBox(source);
    if (!src) {
        panel.animate(
            [
                { transform: 'scale(0.86)', opacity: 0 },
                { transform: 'scale(1.02)', opacity: 1, offset: 0.6 },
                { transform: 'scale(1)', opacity: 1 },
            ],
            { duration: 420, easing: 'cubic-bezier(0.34, 1.3, 0.5, 1)' },
        );
        return;
    }

    const f = bubbleFrames(panel, src);
    panel.animate(
        [
            { ...f.from, opacity: 1 },
            { ...f.to, opacity: 1 },
        ],
        { duration: 560, easing: 'cubic-bezier(0.32, 1.18, 0.4, 1)' },
    );

    const amp = Math.max(0.2, Math.min(1, 320 / f.big));
    const j = (x, y) => `${(1 + (x - 1) * amp).toFixed(4)} ${(1 + (y - 1) * amp).toFixed(4)}`;
    panel.animate(
        [
            { scale: '1 1' },
            { scale: j(1.035, 0.965), offset: 0.35 },
            { scale: j(0.99, 1.012), offset: 0.7 },
            { scale: '1 1' },
        ],
        { duration: 520, delay: 300, easing: 'ease-out' },
    );

    fadeBubbleChildren(panel, true);
}

export function bubbleClose(layer, panelSelector, source, container = document.body) {
    if (!layer || typeof layer.animate !== 'function' || prefersReducedMotion() || !layer.isConnected) {
        return;
    }

    const panel = layer.matches(panelSelector) ? layer : layer.querySelector(panelSelector);
    if (!(panel instanceof HTMLElement)) {
        return;
    }

    const rect = panel.getBoundingClientRect();
    if (!rect.width || !rect.height) {
        return;
    }

    const ghost = layer.cloneNode(true);
    if (!(ghost instanceof HTMLElement)) {
        return;
    }

    ghost.setAttribute('x-ignore', '');
    ghost.removeAttribute('x-data');
    ghost.setAttribute('aria-hidden', 'true');
    ghost.removeAttribute('id');
    ghost.querySelectorAll('[id]').forEach((node) => node.removeAttribute('id'));
    ghost.classList.add('bubble-ghost');
    ghost.style.pointerEvents = 'none';
    container.appendChild(ghost);

    const ghostPanel = ghost.matches(panelSelector) ? ghost : ghost.querySelector(panelSelector);
    if (!(ghostPanel instanceof HTMLElement)) {
        ghost.remove();
        return;
    }

    const src = visibleBox(source);
    ghost.animate([{ opacity: 1 }, { opacity: 0 }], {
        duration: 320,
        delay: 60,
        easing: 'ease-in',
        fill: 'forwards',
    });

    let anim;
    if (src) {
        const f = bubbleFrames(ghostPanel, src);
        anim = ghostPanel.animate(
            [
                { ...f.to, opacity: 1 },
                { ...f.to, opacity: 1, offset: 0.08 },
                { ...f.from, opacity: 0.85 },
            ],
            { duration: 380, easing: 'cubic-bezier(0.5, 0, 0.25, 1)', fill: 'forwards' },
        );
    } else {
        anim = ghostPanel.animate(
            [
                { transform: 'scale(1)', opacity: 1 },
                { transform: 'scale(0.9)', opacity: 0 },
            ],
            { duration: 240, easing: 'ease-in', fill: 'forwards' },
        );
    }

    fadeBubbleChildren(ghostPanel, false);

    const done = () => {
        ghost.remove();
        if (src && source instanceof HTMLElement && typeof source.animate === 'function') {
            source.animate(
                [
                    { scale: '1.06 0.9' },
                    { scale: '0.97 1.04', offset: 0.4 },
                    { scale: '1.015 0.985', offset: 0.7 },
                    { scale: '1 1' },
                ],
                { duration: 440, easing: 'ease-out' },
            );
        }
    };

    anim.onfinish = done;
    anim.oncancel = () => ghost.remove();
    window.setTimeout(() => {
        if (ghost.isConnected) {
            ghost.remove();
        }
    }, 1200);
}
