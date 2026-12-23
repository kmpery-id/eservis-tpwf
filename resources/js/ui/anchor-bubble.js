// Panel bubble jangkar: di layar lebar mengembang dari tombol pemicu dengan FLIP + pegas
// (morphPanel) dan menutup dengan efek terisap + denyut jeli; di layar sempit menjadi modal biasa.
// Diporting dari _ref/frontend/src/lib/useAnchorBubble.ts.

import { anchorJelly, bubbleClose, bubbleOpen, morphPanel } from './morph';

const KEEP_SELECTOR =
    'dialog[open], .custom-select-menu, .custom-date-popover, [data-bubble-keep]';

function syncAnyModalScrollLock() {
    const hasDialog = document.querySelector('dialog.modal-layer[open]') !== null;
    const hasModalBubble =
        document.querySelector('.anchor-bubble-host.is-modal-mode.is-open') !== null;
    document.documentElement.classList.toggle('modal-open', hasDialog || hasModalBubble);
}

function isVisibleElement(el) {
    if (!(el instanceof HTMLElement) || !el.isConnected) {
        return false;
    }
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0;
}

export function registerAnchorBubble(Alpine) {
    Alpine.data(
        'anchorBubble',
        ({
            name = '',
            maxWidth = 560,
            narrowBreakpoint = 640,
            initialOpen = false,
        } = {}) => ({
            abName: String(name || ''),
            abMaxWidth: Number(maxWidth) || 560,
            abNarrowBreakpoint: Number(narrowBreakpoint) || 640,
            abEnhanced: false,
            abOpen: false,
            abClosing: false,
            abMode: 'bubble',
            abPos: null,
            _abTrigger: null,
            _abPreviouslyFocused: null,
            _abCleanup: [],

            get abVisible() {
                if (this.abMode === 'bubble') {
                    return (this.abOpen || this.abClosing) && this.abPos !== null;
                }
                return this.abOpen;
            },

            get abPanelStyle() {
                if (this.abMode !== 'bubble' || !this.abPos) {
                    return {};
                }
                return {
                    top: `${this.abPos.top}px`,
                    left: `${this.abPos.left}px`,
                    width: `${this.abPos.width}px`,
                    maxHeight: `${this.abPos.maxHeight}px`,
                };
            },

            get abHeadStyle() {
                if (!this.abPos) {
                    return {};
                }
                return {
                    minHeight: `${this.abPos.pillHeight}px`,
                    '--pill-space': `${this.abPos.pillWidth + 14}px`,
                };
            },

            get abPillStyle() {
                if (!this.abPos) {
                    return {};
                }
                return {
                    left: `${this.abPos.pillLeft}px`,
                    width: `${this.abPos.pillWidth}px`,
                    height: `${this.abPos.pillHeight}px`,
                    fontSize: this.abPos.pillFont,
                    padding: this.abPos.pillPadding,
                };
            },

            get abPillOnLeft() {
                if (!this.abPos) {
                    return false;
                }
                return this.abPos.pillLeft + this.abPos.pillWidth / 2 < this.abPos.width / 2;
            },

            init() {
                this.abEnhanced = true;
                if (initialOpen) {
                    this.$nextTick(() => this.abShow());
                }
            },

            destroy() {
                this._abDetachListeners();
                if (this._abTrigger) {
                    delete this._abTrigger.dataset.island;
                }
                syncAnyModalScrollLock();
            },

            _abFindTrigger() {
                if (!this.abName) {
                    return null;
                }
                return document.querySelector(`[data-bubble-trigger="${this.abName}"]`);
            },

            // Koreksi orkestrator (T16b): panel `position: fixed` bisa berada di dalam leluhur yang membentuk
            // containing block (transform/filter/contain) → koordinat viewport tergeser (mis. selebar sidebar)
            // dan panel meluber keluar layar. Ukur titik asal nyata dengan probe lalu kompensasi.
            _abOrigin() {
                const host = this.$el;
                if (!(host instanceof HTMLElement)) {
                    return { x: 0, y: 0 };
                }
                const probe = document.createElement('div');
                probe.style.cssText = 'position:fixed;left:0;top:0;width:0;height:0;visibility:hidden;pointer-events:none;';
                host.appendChild(probe);
                const r = probe.getBoundingClientRect();
                probe.remove();
                return { x: r.left, y: r.top };
            },

            _abComputePos(trigger) {
                const origin = this._abOrigin();
                const rect = trigger.getBoundingClientRect();
                const width = Math.min(this.abMaxWidth, window.innerWidth - 24);
                const left = Math.max(
                    12,
                    Math.min(rect.right - width, window.innerWidth - 12 - width),
                );
                const top = Math.max(12, rect.top);
                const bottomReserve = window.matchMedia('(max-width: 900px)').matches ? 88 : 12;
                const cs = getComputedStyle(trigger);

                return {
                    top: top - origin.y,
                    left: left - origin.x,
                    width,
                    maxHeight: Math.max(220, window.innerHeight - top - bottomReserve),
                    pillLeft: Math.max(0, Math.min(rect.left - left, width - rect.width)),
                    pillWidth: rect.width,
                    pillHeight: rect.height,
                    pillFont: cs.fontSize,
                    pillPadding: cs.padding,
                };
            },

            _abAttachListeners() {
                this._abDetachListeners();

                const onPointerDown = (event) => {
                    if (!this.abOpen || this.abMode !== 'bubble') {
                        return;
                    }
                    const target = event.target;
                    if (!(target instanceof Element)) {
                        return;
                    }
                    if (
                        this.$refs.abPanel?.contains(target) ||
                        this._abTrigger?.contains(target)
                    ) {
                        return;
                    }
                    if (target.closest(KEEP_SELECTOR)) {
                        return;
                    }
                    this.abClose();
                };

                const onKeyDown = (event) => {
                    if (!this.abOpen) {
                        return;
                    }
                    if (event.key === 'Escape' && !document.querySelector('dialog[open]')) {
                        event.preventDefault();
                        event.stopPropagation();
                        this.abClose();
                    }
                };

                const onResize = () => {
                    if (!this.abOpen || this.abMode !== 'bubble') {
                        return;
                    }
                    if (window.innerWidth <= this.abNarrowBreakpoint) {
                        if (this._abTrigger) {
                            delete this._abTrigger.dataset.island;
                        }
                        this.abMode = 'modal';
                        this.abPos = null;
                        this.$nextTick(() => syncAnyModalScrollLock());
                        return;
                    }
                    if (this._abTrigger && isVisibleElement(this._abTrigger)) {
                        this.abPos = this._abComputePos(this._abTrigger);
                    }
                };

                document.addEventListener('pointerdown', onPointerDown);
                document.addEventListener('keydown', onKeyDown);
                window.addEventListener('resize', onResize);

                this._abCleanup.push(
                    () => document.removeEventListener('pointerdown', onPointerDown),
                    () => document.removeEventListener('keydown', onKeyDown),
                    () => window.removeEventListener('resize', onResize),
                );
            },

            _abDetachListeners() {
                while (this._abCleanup.length > 0) {
                    const fn = this._abCleanup.pop();
                    fn();
                }
            },

            abToggle() {
                if (this.abOpen) {
                    this.abClose();
                } else {
                    this.abShow();
                }
            },

            abShow() {
                if (this.abOpen && !this.abClosing) {
                    return;
                }

                this._abPreviouslyFocused =
                    document.activeElement instanceof HTMLElement ? document.activeElement : null;

                const trigger = this._abFindTrigger();
                this._abTrigger = trigger;

                const useBubble =
                    window.innerWidth > this.abNarrowBreakpoint && isVisibleElement(trigger);

                this.abClosing = false;
                this.abMode = useBubble ? 'bubble' : 'modal';

                if (useBubble && trigger) {
                    this.abPos = this._abComputePos(trigger);
                    trigger.dataset.island = 'true';
                    this.abOpen = true;
                    this._abAttachListeners();

                    this.$nextTick(() => {
                        requestAnimationFrame(() => {
                            const panel = this.$refs.abPanel;
                            if (panel && trigger) {
                                morphPanel(panel, trigger, 'open');
                                const initial = panel.querySelector('[data-autofocus]');
                                (initial || panel).focus?.({ preventScroll: true });
                            }
                        });
                    });
                } else {
                    this.abPos = null;
                    this.abOpen = true;
                    this._abAttachListeners();

                    this.$nextTick(() => {
                        syncAnyModalScrollLock();
                        requestAnimationFrame(() => {
                            const panel = this.$refs.abPanel;
                            const backdrop = this.$refs.abBackdrop;
                            if (panel) {
                                bubbleOpen(panel, backdrop || null, trigger || this._abPreviouslyFocused);
                                const initial = panel.querySelector('[data-autofocus]');
                                (initial || panel).focus?.({ preventScroll: true });
                            }
                        });
                    });
                }
            },

            abClose() {
                if (!this.abOpen || this.abClosing) {
                    return;
                }

                this._abDetachListeners();
                const trigger = this._abTrigger;
                const panel = this.$refs.abPanel;

                if (this.abMode === 'bubble') {
                    this.abOpen = false;
                    this.abClosing = true;

                    const anim =
                        panel && trigger && isVisibleElement(trigger)
                            ? morphPanel(panel, trigger, 'close')
                            : null;

                    const finish = () => {
                        this.abClosing = false;
                        this.abPos = null;
                        if (trigger) {
                            delete trigger.dataset.island;
                            anchorJelly(trigger);
                            if (trigger.isConnected) {
                                trigger.focus({ preventScroll: true });
                            }
                        }
                        syncAnyModalScrollLock();
                    };

                    if (!anim) {
                        finish();
                        return;
                    }

                    let done = false;
                    const safeFinish = () => {
                        if (done) {
                            return;
                        }
                        done = true;
                        finish();
                    };
                    anim.onfinish = safeFinish;
                    anim.oncancel = safeFinish;
                    window.setTimeout(safeFinish, 600);
                    return;
                }

                const backdrop = this.$refs.abBackdrop;
                if (backdrop) {
                    bubbleClose(backdrop, '.intake-modal', trigger || this._abPreviouslyFocused);
                }

                this.abOpen = false;
                this.abClosing = false;
                this.abPos = null;
                this.$nextTick(() => syncAnyModalScrollLock());

                const focusTarget =
                    trigger && trigger.isConnected ? trigger : this._abPreviouslyFocused;
                if (focusTarget && focusTarget.isConnected) {
                    focusTarget.focus({ preventScroll: true });
                }
                this._abPreviouslyFocused = null;
            },
        }),
    );
}
