// Kalender custom progresif (CustomDatePicker) + helper DateRangeFilter.
// Membungkus <input type="date"> asli agar nilai YYYY-MM-DD tetap dikirim tanpa/dengan JS.
// Kalender berbahasa Indonesia dengan Senin sebagai awal minggu.
// Diporting dari _ref/frontend/src/components/{CustomDatePicker,DateRangeFilter}.tsx.

import { anchorJelly, morphPanel } from './morph';

// Senin sebagai awal minggu (sesuai spesifikasi T16b).
const DAY_NAMES = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const monthFormatter = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
});
const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
});

const CHEVRON_LEFT_SVG =
    '<svg aria-hidden="true" class="fl-icon" fill="currentColor" height="17" viewBox="0 0 24 24" width="17"><path d="M15.53 4.22c.3.3.3.77 0 1.06L8.81 12l6.72 6.72a.75.75 0 1 1-1.06 1.06l-7.25-7.25a.75.75 0 0 1 0-1.06l7.25-7.25c.3-.3.77-.3 1.06 0"/></svg>';
const CHEVRON_RIGHT_SVG =
    '<svg aria-hidden="true" class="fl-icon" fill="currentColor" height="17" viewBox="0 0 24 24" width="17"><path d="M8.47 4.22c-.3.3-.3.77 0 1.06L15.19 12l-6.72 6.72a.75.75 0 1 0 1.06 1.06l7.25-7.25c.3-.3.3-.77 0-1.06L9.53 4.22a.75.75 0 0 0-1.06 0"/></svg>';
const X_SVG =
    '<svg aria-hidden="true" class="fl-icon" fill="currentColor" height="13" viewBox="0 0 24 24" width="13"><path d="m4.4 4.55.07-.08a.75.75 0 0 1 .98-.07l.08.07L12 10.94l6.47-6.47a.75.75 0 1 1 1.06 1.06L13.06 12l6.47 6.47c.27.27.3.68.07.98l-.07.08a.75.75 0 0 1-.98.07l-.08-.07L12 13.06l-6.47 6.47a.75.75 0 0 1-1.06-1.06L10.94 12 4.47 5.53a.75.75 0 0 1-.07-.98l.07-.08z"/></svg>';

export function parseInputDate(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return null;
    }
    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(year, month - 1, day);
    return date.getFullYear() === year &&
        date.getMonth() === month - 1 &&
        date.getDate() === day
        ? date
        : null;
}

export function formatInputDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function periodPresetRange(mode) {
    const today = new Date();
    const fromDate = new Date(today);
    if (mode === 'yesterday') {
        fromDate.setDate(today.getDate() - 1);
        const yesterday = formatInputDate(fromDate);
        return { from: yesterday, to: yesterday };
    }
    if (mode === 'last7') {
        fromDate.setDate(today.getDate() - 6);
    }
    if (mode === 'last30') {
        fromDate.setDate(today.getDate() - 29);
    }
    if (mode === 'thisMonth') {
        fromDate.setDate(1);
    }
    return { from: formatInputDate(fromDate), to: formatInputDate(today) };
}

export function inferPeriodMode(dateFrom, dateTo) {
    if (!dateFrom && !dateTo) {
        return 'all';
    }
    const presets = ['today', 'yesterday', 'last7', 'last30', 'thisMonth'];
    return (
        presets.find((mode) => {
            const range = periodPresetRange(mode);
            return dateFrom === range.from && dateTo === range.to;
        }) || 'custom'
    );
}

function sameDay(left, right) {
    return (
        left.getFullYear() === right.getFullYear() &&
        left.getMonth() === right.getMonth() &&
        left.getDate() === right.getDate()
    );
}

function buildMonthGrid(viewMonth) {
    const year = viewMonth.getFullYear();
    const month = viewMonth.getMonth();
    const firstOfMonth = new Date(year, month, 1);
    // Senin = 0, Selasa = 1, ..., Minggu = 6.
    const mondayOffset = (firstOfMonth.getDay() + 6) % 7;
    const firstGridDate = new Date(year, month, 1 - mondayOffset);

    const days = [];
    for (let idx = 0; idx < 42; idx += 1) {
        const d = new Date(firstGridDate);
        d.setDate(firstGridDate.getDate() + idx);
        days.push(d);
    }
    return days;
}

export function registerDatePicker(Alpine) {
    Alpine.data(
        'customDatePicker',
        ({ id = '', placeholder = 'Pilih tanggal', ariaLabel = '' } = {}) => ({
            dpId: String(id || `dp-${Math.random().toString(36).slice(2, 9)}`),
            dpPlaceholder: String(placeholder || 'Pilih tanggal'),
            dpAriaLabel: String(ariaLabel || 'Pilih tanggal'),
            dpEnhanced: false,
            dpOpen: false,
            dpClosing: false,
            dpValue: '',
            dpMin: '',
            dpMax: '',
            dpDisabled: false,
            dpInvalid: false,
            _dpViewMonth: null,
            _dpFocusedDate: null,
            _dpPopoverEl: null,
            _dpObserver: null,
            _dpCleanup: [],
            _dpNativeCleanup: null,
            _dpCloseAnim: null,

            get dpSelectedDate() {
                return parseInputDate(this.dpValue);
            },

            get dpDisplayText() {
                const d = this.dpSelectedDate;
                return d ? dateFormatter.format(d) : this.dpPlaceholder;
            },

            get dpIsPlaceholder() {
                return !this.dpSelectedDate;
            },

            init() {
                const native = this.$refs.dpNative;
                if (!(native instanceof HTMLInputElement)) {
                    return;
                }

                this.dpSyncFromNative();
                this.dpEnhanced = true;

                const onNativeChange = () => this.dpSyncFromNative();
                native.addEventListener('change', onNativeChange);
                native.addEventListener('input', onNativeChange);

                this._dpObserver = new MutationObserver(() => this.dpSyncFromNative());
                this._dpObserver.observe(native, {
                    attributes: true,
                    attributeFilter: ['min', 'max', 'disabled', 'aria-invalid', 'value'],
                });

                this.$nextTick(() => this.dpSyncFromNative());

                this._dpNativeCleanup = () => {
                    native.removeEventListener('change', onNativeChange);
                    native.removeEventListener('input', onNativeChange);
                };
            },

            destroy() {
                this._dpDetachListeners();
                this._dpRemoveImmediate();
                if (this._dpObserver) {
                    this._dpObserver.disconnect();
                    this._dpObserver = null;
                }
                if (this._dpNativeCleanup) {
                    this._dpNativeCleanup();
                    this._dpNativeCleanup = null;
                }
            },

            dpSyncFromNative() {
                const native = this.$refs.dpNative;
                if (!(native instanceof HTMLInputElement)) {
                    return;
                }

                this.dpValue = String(native.value || '');
                this.dpMin = String(native.getAttribute('min') || '');
                this.dpMax = String(native.getAttribute('max') || '');
                this.dpDisabled = Boolean(native.disabled);
                this.dpInvalid = native.getAttribute('aria-invalid') === 'true';

                if (this.dpDisabled && this.dpOpen) {
                    this.dpClose(false);
                }
            },

            _dpIsDisabledDate(date) {
                const normalized = new Date(
                    date.getFullYear(),
                    date.getMonth(),
                    date.getDate(),
                ).getTime();
                const minDate = parseInputDate(this.dpMin);
                const maxDate = parseInputDate(this.dpMax);
                if (minDate && normalized < minDate.getTime()) {
                    return true;
                }
                if (maxDate && normalized > maxDate.getTime()) {
                    return true;
                }
                return false;
            },

            _dpComputePosition() {
                const trigger = this.$refs.dpTrigger;
                if (!(trigger instanceof HTMLElement)) {
                    return null;
                }
                const rect = trigger.getBoundingClientRect();
                const w = trigger.offsetWidth || rect.width;
                const h = trigger.offsetHeight || rect.height;
                const cy = rect.top + rect.height / 2;
                const box = {
                    left: rect.left + rect.width / 2 - w / 2,
                    top: cy - h / 2,
                    bottom: cy + h / 2,
                };
                const padding = 8;
                const width = Math.min(Math.max(308, w), 340, window.innerWidth - padding * 2);
                const popupHeight = Math.min(372, window.innerHeight - padding * 2);
                const fitsBelow = window.innerHeight - box.top - padding >= popupHeight;
                const fitsAbove = box.bottom - padding >= popupHeight;
                const left = Math.max(padding, Math.min(box.left, window.innerWidth - width - padding));

                if (fitsBelow || !fitsAbove) {
                    return {
                        left,
                        top: Math.max(
                            padding,
                            Math.min(box.top, window.innerHeight - popupHeight - padding),
                        ),
                        width,
                    };
                }

                return {
                    left,
                    bottom: window.innerHeight - box.bottom,
                    width,
                };
            },

            _dpApplyPosition(popover, pos) {
                if (!popover || !pos) {
                    return;
                }
                popover.style.left = `${pos.left}px`;
                popover.style.width = `${pos.width}px`;
                if (pos.bottom !== undefined) {
                    popover.style.top = '';
                    popover.style.bottom = `${pos.bottom}px`;
                } else {
                    popover.style.bottom = '';
                    popover.style.top = `${pos.top}px`;
                }
            },

            _dpRenderPopoverContent(popover, slide = 0, focusDate = null) {
                popover.innerHTML = '';

                const viewMonth = this._dpViewMonth || new Date();
                const selectedDate = this.dpSelectedDate;
                const today = new Date();
                const days = buildMonthGrid(viewMonth);

                // Header
                const header = document.createElement('header');
                header.className = 'custom-date-header';

                const prevBtn = document.createElement('button');
                prevBtn.type = 'button';
                prevBtn.setAttribute('aria-label', 'Bulan sebelumnya');
                prevBtn.innerHTML = CHEVRON_LEFT_SVG;
                prevBtn.addEventListener('click', () => this._dpShiftMonth(-1));

                const title = document.createElement('strong');
                title.className = slide ? 'custom-date-title is-sliding' : 'custom-date-title';
                title.textContent = monthFormatter.format(viewMonth);

                const nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.setAttribute('aria-label', 'Bulan berikutnya');
                nextBtn.innerHTML = CHEVRON_RIGHT_SVG;
                nextBtn.addEventListener('click', () => this._dpShiftMonth(1));

                header.append(prevBtn, title, nextBtn);
                popover.appendChild(header);

                // Weekdays (Senin - Minggu)
                const weekdays = document.createElement('div');
                weekdays.className = 'custom-date-weekdays';
                weekdays.setAttribute('aria-hidden', 'true');
                for (const name of DAY_NAMES) {
                    const span = document.createElement('span');
                    span.textContent = name;
                    weekdays.appendChild(span);
                }
                popover.appendChild(weekdays);

                // Grid
                const grid = document.createElement('div');
                grid.className = `custom-date-grid${slide === 1 ? ' slide-next' : slide === -1 ? ' slide-prev' : ''}`;
                grid.setAttribute('role', 'grid');

                const targetFocusKey = focusDate
                    ? formatInputDate(focusDate)
                    : this._dpFocusedDate
                      ? formatInputDate(this._dpFocusedDate)
                      : selectedDate
                        ? formatInputDate(selectedDate)
                        : formatInputDate(today);

                let focusBtn = null;
                let fallbackBtn = null;

                for (const date of days) {
                    const key = formatInputDate(date);
                    const isSelected = selectedDate ? sameDay(date, selectedDate) : false;
                    const isToday = sameDay(date, today);
                    const outside = date.getMonth() !== viewMonth.getMonth();
                    const disabled = this._dpIsDisabledDate(date);

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.setAttribute('role', 'gridcell');
                    btn.setAttribute('aria-label', dateFormatter.format(date));
                    btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                    btn.dataset.date = key;
                    btn.textContent = String(date.getDate());
                    btn.className = [
                        'custom-date-day',
                        outside ? 'is-outside' : '',
                        isToday ? 'is-today' : '',
                        isSelected ? 'is-selected' : '',
                    ]
                        .filter(Boolean)
                        .join(' ');
                    if (disabled) {
                        btn.disabled = true;
                    }

                    btn.addEventListener('click', () => this._dpSelectDate(date));
                    btn.addEventListener('keydown', (e) => this._dpOnGridKeyDown(e, date));

                    if (key === targetFocusKey && !disabled) {
                        focusBtn = btn;
                    }
                    if (!fallbackBtn && !outside && !disabled) {
                        fallbackBtn = btn;
                    }

                    grid.appendChild(btn);
                }

                popover.appendChild(grid);

                // Footer
                const footer = document.createElement('footer');
                footer.className = 'custom-date-footer';

                const todayBtn = document.createElement('button');
                todayBtn.type = 'button';
                todayBtn.textContent = 'Hari ini';
                if (this._dpIsDisabledDate(today)) {
                    todayBtn.disabled = true;
                }
                todayBtn.addEventListener('click', () => this._dpSelectDate(new Date()));
                footer.appendChild(todayBtn);

                if (selectedDate) {
                    const clearBtn = document.createElement('button');
                    clearBtn.type = 'button';
                    clearBtn.innerHTML = `${X_SVG} Hapus`;
                    clearBtn.addEventListener('click', () => {
                        this._dpCommitValue('');
                        this.dpClose(true);
                    });
                    footer.appendChild(clearBtn);
                }

                popover.appendChild(footer);

                if (focusDate) {
                    const toFocus = focusBtn || fallbackBtn;
                    if (toFocus) {
                        toFocus.focus({ preventScroll: true });
                    }
                }
            },

            _dpOnGridKeyDown(event, currentDate) {
                let deltaDays = 0;
                let deltaMonths = 0;

                if (event.key === 'ArrowLeft') deltaDays = -1;
                else if (event.key === 'ArrowRight') deltaDays = 1;
                else if (event.key === 'ArrowUp') deltaDays = -7;
                else if (event.key === 'ArrowDown') deltaDays = 7;
                else if (event.key === 'Home') {
                    const mondayOffset = (currentDate.getDay() + 6) % 7;
                    deltaDays = -mondayOffset;
                } else if (event.key === 'End') {
                    const mondayOffset = (currentDate.getDay() + 6) % 7;
                    deltaDays = 6 - mondayOffset;
                } else if (event.key === 'PageUp') deltaMonths = -1;
                else if (event.key === 'PageDown') deltaMonths = 1;
                else if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    this.dpClose(true);
                    return;
                } else {
                    return;
                }

                event.preventDefault();
                const next = new Date(
                    currentDate.getFullYear(),
                    currentDate.getMonth() + deltaMonths,
                    currentDate.getDate() + deltaDays,
                );
                this._dpFocusedDate = next;

                const currentMonthKey = `${this._dpViewMonth.getFullYear()}-${this._dpViewMonth.getMonth()}`;
                const nextMonthKey = `${next.getFullYear()}-${next.getMonth()}`;
                const slide =
                    nextMonthKey === currentMonthKey
                        ? 0
                        : next.getTime() > this._dpViewMonth.getTime()
                          ? 1
                          : -1;

                if (nextMonthKey !== currentMonthKey) {
                    this._dpViewMonth = new Date(next.getFullYear(), next.getMonth(), 1);
                }

                if (this._dpPopoverEl) {
                    this._dpRenderPopoverContent(this._dpPopoverEl, slide, next);
                }
            },

            _dpShiftMonth(direction) {
                const vm = this._dpViewMonth || new Date();
                this._dpViewMonth = new Date(vm.getFullYear(), vm.getMonth() + direction, 1);
                if (this._dpPopoverEl) {
                    this._dpRenderPopoverContent(this._dpPopoverEl, direction, null);
                }
            },

            _dpCommitValue(nextValue) {
                const native = this.$refs.dpNative;
                if (!(native instanceof HTMLInputElement)) {
                    return;
                }
                const changed = native.value !== nextValue;
                native.value = nextValue;
                this.dpValue = nextValue;
                if (changed) {
                    native.dispatchEvent(new Event('input', { bubbles: true }));
                    native.dispatchEvent(new Event('change', { bubbles: true }));
                }
            },

            _dpSelectDate(date) {
                if (this._dpIsDisabledDate(date)) {
                    return;
                }
                this._dpCommitValue(formatInputDate(date));
                this.dpClose(true);
            },

            _dpAttachListeners() {
                this._dpDetachListeners();

                const onOutside = (event) => {
                    const target = event.target;
                    if (!(target instanceof Node)) {
                        return;
                    }
                    if (
                        !this.$refs.dpTrigger?.contains(target) &&
                        !this._dpPopoverEl?.contains(target)
                    ) {
                        this.dpClose(false);
                    }
                };

                const onKeyDown = (event) => {
                    if (event.key === 'Escape' && this.dpOpen) {
                        event.preventDefault();
                        event.stopPropagation();
                        this.dpClose(true);
                    }
                };

                const onReposition = () => {
                    if (this.dpOpen && this._dpPopoverEl) {
                        this._dpApplyPosition(this._dpPopoverEl, this._dpComputePosition());
                    }
                };

                document.addEventListener('mousedown', onOutside);
                document.addEventListener('touchstart', onOutside, { passive: true });
                document.addEventListener('keydown', onKeyDown);
                window.addEventListener('resize', onReposition);
                window.addEventListener('scroll', onReposition, true);

                this._dpCleanup.push(
                    () => document.removeEventListener('mousedown', onOutside),
                    () => document.removeEventListener('touchstart', onOutside),
                    () => document.removeEventListener('keydown', onKeyDown),
                    () => window.removeEventListener('resize', onReposition),
                    () => window.removeEventListener('scroll', onReposition, true),
                );
            },

            _dpDetachListeners() {
                while (this._dpCleanup.length > 0) {
                    const fn = this._dpCleanup.pop();
                    fn();
                }
            },

            _dpRemoveImmediate() {
                if (this._dpCloseAnim) {
                    this._dpCloseAnim.onfinish = null;
                    this._dpCloseAnim.oncancel = null;
                    this._dpCloseAnim.cancel();
                    this._dpCloseAnim = null;
                }
                if (this._dpPopoverEl && this._dpPopoverEl.isConnected) {
                    this._dpPopoverEl.remove();
                }
                this._dpPopoverEl = null;
                this.dpClosing = false;
                if (this.$refs.dpTrigger) {
                    delete this.$refs.dpTrigger.dataset.island;
                }
            },

            dpToggle() {
                if (this.dpOpen) {
                    this.dpClose(true);
                } else {
                    this.dpOpenCalendar(false);
                }
            },

            dpOpenCalendar(focusGrid = false) {
                this.dpSyncFromNative();
                if (this.dpDisabled) {
                    return;
                }

                this._dpRemoveImmediate();

                const initial = this.dpSelectedDate || new Date();
                this._dpViewMonth = new Date(initial.getFullYear(), initial.getMonth(), 1);
                this._dpFocusedDate = initial;

                const trigger = this.$refs.dpTrigger;
                const pos = this._dpComputePosition();
                if (!trigger || !pos) {
                    return;
                }

                const popover = document.createElement('div');
                popover.className = 'custom-date-popover';
                popover.id = `${this.dpId}-calendar`;
                popover.setAttribute('role', 'dialog');
                popover.setAttribute('aria-modal', 'false');
                popover.setAttribute('aria-label', this.dpAriaLabel);
                popover.setAttribute('data-island', 'true');

                this._dpApplyPosition(popover, pos);
                this._dpRenderPopoverContent(popover, 0, focusGrid ? initial : null);

                const portalTarget = trigger.closest('dialog') || document.body;
                portalTarget.appendChild(popover);
                this._dpPopoverEl = popover;
                trigger.dataset.island = 'true';

                this.dpOpen = true;
                this.dpClosing = false;

                morphPanel(popover, trigger, 'open');
                this._dpAttachListeners();
            },

            dpClose(restoreFocus = false) {
                if (!this.dpOpen) {
                    return;
                }

                this._dpDetachListeners();
                this.dpOpen = false;
                this.dpClosing = true;

                const popover = this._dpPopoverEl;
                const trigger = this.$refs.dpTrigger;

                const finish = () => {
                    if (popover && popover.isConnected) {
                        popover.remove();
                    }
                    if (this._dpPopoverEl === popover) {
                        this._dpPopoverEl = null;
                    }
                    this._dpCloseAnim = null;
                    this.dpClosing = false;
                    if (trigger) {
                        delete trigger.dataset.island;
                        anchorJelly(trigger);
                        if (restoreFocus && trigger.isConnected) {
                            trigger.focus({ preventScroll: true });
                        }
                    }
                };

                if (!popover || !trigger) {
                    finish();
                    return;
                }

                popover.dataset.closing = 'true';
                const anim = morphPanel(popover, trigger, 'close');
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
                this._dpCloseAnim = anim;
                anim.onfinish = safeFinish;
                anim.oncancel = safeFinish;
                window.setTimeout(safeFinish, 500);
            },

            dpKeyDown(event) {
                if (this.dpDisabled) {
                    return;
                }
                if (
                    (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') &&
                    !this.dpOpen
                ) {
                    event.preventDefault();
                    this.dpOpenCalendar(true);
                    return;
                }
                if (event.key === 'Escape' && this.dpOpen) {
                    event.preventDefault();
                    event.stopPropagation();
                    this.dpClose(true);
                }
            },
        }),
    );

    // Komponen mandiri DateRangeFilter (mis. di /dev/ui atau form tanpa parent filterBar).
    Alpine.data('dateRangeFilter', ({ dateFrom = '', dateTo = '' } = {}) => ({
        dateFrom: String(dateFrom || ''),
        dateTo: String(dateTo || ''),
        periodMode: inferPeriodMode(String(dateFrom || ''), String(dateTo || '')),

        selectPeriod(mode) {
            this.periodMode = mode;
            if (mode === 'custom') {
                return;
            }
            if (mode === 'all') {
                this.dateFrom = '';
                this.dateTo = '';
                this.$dispatch('date-range-change', { dateFrom: '', dateTo: '' });
                return;
            }
            const range = periodPresetRange(mode);
            this.dateFrom = range.from;
            this.dateTo = range.to;
            this.$dispatch('date-range-change', {
                dateFrom: this.dateFrom,
                dateTo: this.dateTo,
            });
        },

        resetPeriod() {
            this.periodMode = 'all';
            this.dateFrom = '';
            this.dateTo = '';
            this.$dispatch('date-range-change', { dateFrom: '', dateTo: '' });
        },

        applyNow() {
            this.$dispatch('date-range-change', {
                dateFrom: this.dateFrom,
                dateTo: this.dateTo,
            });
        },
    }));
}
