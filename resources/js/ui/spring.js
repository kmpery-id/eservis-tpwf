// Simulasi pegas SwiftUI (response, dampingFraction) & fungsi easing untuk animasi UI.
// Diporting dari _ref/frontend/src/lib/morph.ts.

export const FRAME_MS = 16;

export function prefersReducedMotion() {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
}

/**
 * Simulasi pegas teredam per 1 md. Setiap langkah { at, to, response, damping }
 * mengganti target di waktu `at` sambil mempertahankan kecepatan saat itu.
 */
export function springTrack(from, steps, totalMs) {
    const out = new Float32Array(totalMs + 1);
    let x = from;
    let v = 0;
    let k = 0;
    let c = 0;
    let target = from;
    let i = 0;
    const dt = 0.001;

    for (let t = 0; t <= totalMs; t += 1) {
        while (i < steps.length && steps[i].at <= t) {
            const s = steps[i];
            i += 1;
            target = s.to;
            k = ((2 * Math.PI) / s.response) ** 2;
            c = (4 * Math.PI * s.damping) / s.response;
        }
        out[t] = x;
        v += (-k * (x - target) - c * v) * dt;
        x += v * dt;
    }

    return out;
}

export const clamp01 = (v) => Math.min(1, Math.max(0, v));
export const easeIn = (t) => t * t;
export const easeOut = (t) => 1 - (1 - t) * (1 - t);
export const easeInOut = (t) => t * t * (3 - 2 * t);

/** Progres tween berjeda: 0 sebelum `delay`, 1 setelah `delay + dur`. */
export function tween(t, delay, dur, ease) {
    return ease(clamp01((t - delay) / dur));
}

export function sampleTimes(totalMs, frameMs = FRAME_MS) {
    const ts = [];
    for (let t = 0; t < totalMs; t += frameMs) {
        ts.push(t);
    }
    ts.push(totalMs);
    return ts;
}
