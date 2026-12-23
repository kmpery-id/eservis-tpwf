// Dropdown custom progresif (CustomSelect) yang membungkus <select> asli sebagai sumber nilai.
// Fitur: keyboard (↑↓ Home End Enter Spasi Esc + ketik-cari), portal ke dialog/body, animasi morph/island.
// Diporting dari _ref/frontend/src/components/CustomSelect.tsx.

import { anchorJelly, morphPanel } from './morph';

const PLACEHOLDER_LABEL = /^\s*--\s*(.*?)\s*--\s*$/;
const CHECK_SVG =
    '<svg aria-hidden="true" class="fl-icon" fill="currentColor" height="15" viewBox="0 0 24 24" width="15"><path d="M4.53 12.97a.75.75 0 0 0-1.06 1.06l4.5 4.5c.3.3.77.3 1.06 0l11-11a.75.75 0 0 0-1.06-1.06L8.5 16.94z"/></svg>';

function cleanOptionLabel(label) {
    const match = PLACEHOLDER_LABEL.exec(String(label || ''));
    return match ? match[1] : String(label || '');
}

function isPlaceholderOption(option) {
    return option.value === '' && PLACEHOLDER_LABEL.test(option.label);
}

export function registerCustomSelect(Alpine) {
    Alpine.data(
        'customSelect',
        ({ id = '', placeholder = 'Pilih opsi', ariaLabel = '' } = {}) => ({
            csId: String(id || `cs-${Math.random().toString(36).slice(2, 9)}`),
            csPlaceholder: String(placeholder || 'Pilih opsi'),
            csAriaLabel: String(ariaLabel || ''),
            csEnhanced: false,
            csOpen: false,
            csClosing: false,
            csValue: '',
            csDisabled: false,
            csInvalid: false,
            csOptions: [],
            csSelectedIndex: -1,
            csActiveIndex: -1,
            _csMenuEl: null,
            _csOptionEls: [],
            _csObserver: null,
            _csCleanup: [],
            _csSearchBuf: '',
            _csSearchTimer: null,
            _csCloseAnim: null,

            get csSelectedOption() {
                return this.csSelectedIndex >= 0 ? this.csOptions[this.csSelectedIndex] : null;
            },

            get csDisplayLabel() {
                return this.csSelectedOption
                    ? this.csSelectedOption.cleanLabel
                    : this.csPlaceholder;
            },

            get csShowsPlaceholder() {
                const opt = this.csSelectedOption;
                return !opt || opt.isPlaceholder;
            },

            get csActiveDescendant() {
                return this.csOpen && this.csActiveIndex >= 0
                    ? `${this.csId}-option-${this.csActiveIndex}`
                    : null;
            },

            init() {
                const native = this.$refs.csNative;
                if (!(native instanceof HTMLSelectElement)) {
                    return;
                }

                this.csSyncFromNative();
                this.csEnhanced = true;

                const onNativeChange = () => this.csSyncFromNative();
                native.addEventListener('change', onNativeChange);
                native.addEventListener('input', onNativeChange);

                this._csObserver = new MutationObserver(() => this.csSyncFromNative());
                this._csObserver.observe(native, {
                    attributes: true,
                    attributeFilter: ['disabled', 'aria-invalid'],
                    childList: true,
                    subtree: true,
                    characterData: true,
                });

                // Sinkron ulang setelah Alpine menyelesaikan x-model awal pada native <select>.
                this.$nextTick(() => this.csSyncFromNative());

                this._csNativeCleanup = () => {
                    native.removeEventListener('change', onNativeChange);
                    native.removeEventListener('input', onNativeChange);
                };
            },

            destroy() {
                this._csDetachMenuListeners();
                this._csRemoveMenuImmediate();
                if (this._csObserver) {
                    this._csObserver.disconnect();
                    this._csObserver = null;
                }
                if (this._csNativeCleanup) {
                    this._csNativeCleanup();
                    this._csNativeCleanup = null;
                }
                if (this._csSearchTimer !== null) {
                    window.clearTimeout(this._csSearchTimer);
                }
            },

            csSyncFromNative() {
                const native = this.$refs.csNative;
                if (!(native instanceof HTMLSelectElement)) {
                    return;
                }

                const options = Array.from(native.options).map((opt) => ({
                    value: opt.value,
                    label: opt.textContent?.trim() ?? opt.label ?? '',
                    cleanLabel: cleanOptionLabel(opt.textContent?.trim() ?? opt.label ?? ''),
                    disabled: Boolean(opt.disabled),
                    isPlaceholder: isPlaceholderOption({
                        value: opt.value,
                        label: opt.textContent?.trim() ?? opt.label ?? '',
                    }),
                }));

                this.csOptions = options;
                this.csValue = String(native.value ?? '');
                this.csDisabled = Boolean(native.disabled);
                this.csInvalid = native.getAttribute('aria-invalid') === 'true';

                const selectedIdx = options.findIndex((o) => o.value === this.csValue);
                this.csSelectedIndex = selectedIdx;

                if (this.csDisabled && this.csOpen) {
                    this.csCloseMenu(false);
                }
            },

            _csFirstEnabled(from, direction) {
                const len = this.csOptions.length;
                if (!len) {
                    return -1;
                }
                for (let offset = 0; offset < len; offset += 1) {
                    const idx = (((from + offset * direction) % len) + len) % len;
                    if (!this.csOptions[idx]?.disabled) {
                        return idx;
                    }
                }
                return -1;
            },

            _csComputePosition() {
                const trigger = this.$refs.csTrigger;
                if (!(trigger instanceof HTMLElement)) {
                    return null;
                }
                const rect = trigger.getBoundingClientRect();
                const w = trigger.offsetWidth || rect.width;
                const h = trigger.offsetHeight || rect.height;
                const cx = rect.left + rect.width / 2;
                const cy = rect.top + rect.height / 2;
                const box = {
                    left: cx - w / 2,
                    top: cy - h / 2,
                    bottom: cy + h / 2,
                    width: w,
                };
                const padding = 8;
                const availableBelow = window.innerHeight - box.bottom - padding;
                const availableAbove = box.top - padding;
                const openAbove = availableBelow < 160 && availableAbove > availableBelow;
                const maxHeight = Math.max(
                    120,
                    Math.min(
                        320,
                        openAbove ? box.bottom - padding : window.innerHeight - box.top - padding,
                    ),
                );
                const width = Math.min(Math.max(box.width, 180), window.innerWidth - padding * 2);
                const left = Math.min(Math.max(padding, box.left), window.innerWidth - width - padding);

                return openAbove
                    ? { left, bottom: window.innerHeight - box.bottom, width, maxHeight, openAbove }
                    : { left, top: box.top, width, maxHeight, openAbove };
            },

            _csApplyPosition(menu, pos) {
                if (!menu || !pos) {
                    return;
                }
                menu.classList.toggle('opens-above', Boolean(pos.openAbove));
                menu.style.left = `${pos.left}px`;
                menu.style.width = `${pos.width}px`;
                menu.style.maxHeight = `${pos.maxHeight}px`;
                if (pos.openAbove) {
                    menu.style.top = '';
                    menu.style.bottom = `${pos.bottom}px`;
                } else {
                    menu.style.bottom = '';
                    menu.style.top = `${pos.top}px`;
                }
            },

            _csBuildMenu() {
                const menu = document.createElement('div');
                menu.className = 'custom-select-menu';
                menu.id = `${this.csId}-listbox`;
                menu.setAttribute('role', 'listbox');
                menu.setAttribute('data-island', 'true');
                if (this.csAriaLabel) {
                    menu.setAttribute('aria-label', this.csAriaLabel);
                }

                const optionEls = [];
                this.csOptions.forEach((opt, idx) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.id = `${this.csId}-option-${idx}`;
                    btn.setAttribute('role', 'option');
                    btn.setAttribute('aria-selected', idx === this.csSelectedIndex ? 'true' : 'false');
                    if (opt.disabled) {
                        btn.disabled = true;
                        btn.setAttribute('aria-disabled', 'true');
                    }

                    btn.className = [
                        'custom-select-option',
                        idx === this.csActiveIndex ? 'is-active' : '',
                        idx === this.csSelectedIndex ? 'is-selected' : '',
                    ]
                        .filter(Boolean)
                        .join(' ');

                    const span = document.createElement('span');
                    span.textContent = opt.cleanLabel;
                    if (opt.isPlaceholder) {
                        span.className = 'is-placeholder-option';
                    }
                    btn.appendChild(span);

                    if (idx === this.csSelectedIndex) {
                        btn.insertAdjacentHTML('beforeend', CHECK_SVG);
                    }

                    btn.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        this.csChoose(idx);
                    });
                    btn.addEventListener('mouseenter', () => {
                        if (!opt.disabled) {
                            this._csSetActiveIndex(idx);
                        }
                    });

                    optionEls.push(btn);
                    menu.appendChild(btn);
                });

                this._csOptionEls = optionEls;
                return menu;
            },

            _csSetActiveIndex(nextIndex) {
                if (nextIndex === this.csActiveIndex) {
                    return;
                }
                const prevBtn = this._csOptionEls[this.csActiveIndex];
                if (prevBtn) {
                    prevBtn.classList.remove('is-active');
                }
                this.csActiveIndex = nextIndex;
                const nextBtn = this._csOptionEls[nextIndex];
                if (nextBtn) {
                    nextBtn.classList.add('is-active');
                    nextBtn.scrollIntoView({ block: 'nearest' });
                }
            },

            _csAttachMenuListeners() {
                this._csDetachMenuListeners();

                const onOutside = (event) => {
                    const target = event.target;
                    if (!(target instanceof Node)) {
                        return;
                    }
                    if (
                        !this.$refs.csTrigger?.contains(target) &&
                        !this._csMenuEl?.contains(target)
                    ) {
                        this.csCloseMenu(false);
                    }
                };

                const onReposition = () => {
                    if (this.csOpen && this._csMenuEl) {
                        this._csApplyPosition(this._csMenuEl, this._csComputePosition());
                    }
                };

                document.addEventListener('mousedown', onOutside);
                document.addEventListener('touchstart', onOutside, { passive: true });
                window.addEventListener('resize', onReposition);
                window.addEventListener('scroll', onReposition, true);

                this._csCleanup.push(
                    () => document.removeEventListener('mousedown', onOutside),
                    () => document.removeEventListener('touchstart', onOutside),
                    () => window.removeEventListener('resize', onReposition),
                    () => window.removeEventListener('scroll', onReposition, true),
                );
            },

            _csDetachMenuListeners() {
                while (this._csCleanup.length > 0) {
                    const fn = this._csCleanup.pop();
                    fn();
                }
            },

            _csRemoveMenuImmediate() {
                if (this._csCloseAnim) {
                    this._csCloseAnim.onfinish = null;
                    this._csCloseAnim.oncancel = null;
                    this._csCloseAnim.cancel();
                    this._csCloseAnim = null;
                }
                if (this._csMenuEl && this._csMenuEl.isConnected) {
                    this._csMenuEl.remove();
                }
                this._csMenuEl = null;
                this._csOptionEls = [];
                this.csClosing = false;
                if (this.$refs.csTrigger) {
                    delete this.$refs.csTrigger.dataset.island;
                }
            },

            csToggle() {
                if (this.csOpen) {
                    this.csCloseMenu(true);
                } else {
                    this.csOpenMenu();
                }
            },

            csOpenMenu(preferredIndex = null) {
                this.csSyncFromNative();
                if (this.csDisabled || !this.csOptions.length) {
                    return;
                }

                this._csRemoveMenuImmediate();

                const pref = preferredIndex !== null ? preferredIndex : this.csSelectedIndex;
                const nextIndex =
                    pref >= 0 && !this.csOptions[pref]?.disabled
                        ? pref
                        : this._csFirstEnabled(0, 1);

                this.csActiveIndex = nextIndex;
                this.csOpen = true;
                this.csClosing = false;

                const trigger = this.$refs.csTrigger;
                const pos = this._csComputePosition();
                if (!trigger || !pos) {
                    this.csOpen = false;
                    return;
                }

                const menu = this._csBuildMenu();
                this._csApplyPosition(menu, pos);

                const portalTarget = trigger.closest('dialog') || document.body;
                portalTarget.appendChild(menu);
                this._csMenuEl = menu;
                trigger.dataset.island = 'true';

                morphPanel(menu, trigger, 'open');
                this._csAttachMenuListeners();

                if (nextIndex >= 0 && this._csOptionEls[nextIndex]) {
                    this._csOptionEls[nextIndex].scrollIntoView({ block: 'nearest' });
                }
            },

            csCloseMenu(restoreFocus = false) {
                if (!this.csOpen) {
                    return;
                }

                this._csDetachMenuListeners();
                this.csOpen = false;
                this.csClosing = true;

                const menu = this._csMenuEl;
                const trigger = this.$refs.csTrigger;

                const finish = () => {
                    if (menu && menu.isConnected) {
                        menu.remove();
                    }
                    if (this._csMenuEl === menu) {
                        this._csMenuEl = null;
                        this._csOptionEls = [];
                    }
                    this._csCloseAnim = null;
                    this.csClosing = false;
                    if (trigger) {
                        delete trigger.dataset.island;
                        anchorJelly(trigger);
                        if (restoreFocus && trigger.isConnected) {
                            trigger.focus({ preventScroll: true });
                        }
                    }
                };

                if (!menu || !trigger) {
                    finish();
                    return;
                }

                menu.dataset.closing = 'true';
                const anim = morphPanel(menu, trigger, 'close');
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
                this._csCloseAnim = anim;
                anim.onfinish = safeFinish;
                anim.oncancel = safeFinish;
                window.setTimeout(safeFinish, 500);
            },

            csChoose(index) {
                const opt = this.csOptions[index];
                const native = this.$refs.csNative;
                if (!opt || opt.disabled || !(native instanceof HTMLSelectElement)) {
                    return;
                }

                const changed = native.value !== opt.value;
                native.value = opt.value;

                if (changed) {
                    native.dispatchEvent(new Event('input', { bubbles: true }));
                    native.dispatchEvent(new Event('change', { bubbles: true }));
                } else {
                    this.csSyncFromNative();
                }

                this.csCloseMenu(true);
            },

            _csMove(direction) {
                const start =
                    this.csActiveIndex < 0
                        ? direction === 1
                            ? 0
                            : this.csOptions.length - 1
                        : this.csActiveIndex + direction;
                const next = this._csFirstEnabled(start, direction);
                if (next >= 0) {
                    this._csSetActiveIndex(next);
                }
            },

            csKeyDown(event) {
                if (this.csDisabled) {
                    return;
                }

                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (!this.csOpen) {
                        this.csOpenMenu(this.csSelectedIndex);
                    } else {
                        this._csMove(event.key === 'ArrowDown' ? 1 : -1);
                    }
                    return;
                }

                if (event.key === 'Home' || event.key === 'End') {
                    event.preventDefault();
                    if (!this.csOpen) {
                        this.csOpenMenu();
                    }
                    const next = this._csFirstEnabled(
                        event.key === 'Home' ? 0 : this.csOptions.length - 1,
                        event.key === 'Home' ? 1 : -1,
                    );
                    if (next >= 0) {
                        this._csSetActiveIndex(next);
                    }
                    return;
                }

                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    if (this.csOpen) {
                        if (this.csActiveIndex >= 0) {
                            this.csChoose(this.csActiveIndex);
                        } else {
                            this.csCloseMenu(true);
                        }
                    } else {
                        this.csOpenMenu();
                    }
                    return;
                }

                if (event.key === 'Escape' && this.csOpen) {
                    event.preventDefault();
                    event.stopPropagation();
                    this.csCloseMenu(true);
                    return;
                }

                if (event.key === 'Tab' && this.csOpen) {
                    this.csCloseMenu(false);
                    return;
                }

                if (
                    event.key.length === 1 &&
                    !event.ctrlKey &&
                    !event.metaKey &&
                    !event.altKey
                ) {
                    const char = event.key.toLocaleLowerCase('id-ID');
                    this._csSearchBuf += char;
                    if (this._csSearchTimer !== null) {
                        window.clearTimeout(this._csSearchTimer);
                    }
                    this._csSearchTimer = window.setTimeout(() => {
                        this._csSearchBuf = '';
                        this._csSearchTimer = null;
                    }, 600);

                    const findMatch = (query) =>
                        this.csOptions.findIndex(
                            (o) =>
                                !o.disabled &&
                                o.cleanLabel.toLocaleLowerCase('id-ID').startsWith(query),
                        );

                    let match = findMatch(this._csSearchBuf);
                    if (match < 0 && this._csSearchBuf.length > 1) {
                        this._csSearchBuf = char;
                        match = findMatch(char);
                    }

                    if (match >= 0) {
                        event.preventDefault();
                        if (!this.csOpen) {
                            this.csOpenMenu(match);
                        } else {
                            this._csSetActiveIndex(match);
                        }
                    }
                }
            },
        }),
    );
}
