import '@fontsource-variable/ibm-plex-sans';
import '@fontsource/ibm-plex-sans-condensed/600.css';
import '@fontsource/ibm-plex-sans-condensed/700.css';
import Alpine from 'alpinejs';
import { registerAnchorBubble } from './ui/anchor-bubble';
import { registerCustomSelect } from './ui/custom-select';
import { inferPeriodMode, periodPresetRange, registerDatePicker } from './ui/date-picker';
import {
    anchorJelly,
    bubbleClose,
    bubbleOpen,
    morphPanel,
    pickBubbleSource,
    playPopoverCloseGhost,
    setupBubbleSource,
} from './ui/morph';
import { navigateWithPageSlide, setupPageSlide } from './ui/page-slide';
import { setupPressBounce } from './ui/press-bounce';
import { setupScrollbarAutohide } from './ui/scrollbar';
import { prefersReducedMotion } from './ui/spring';

const supportsPopover =
    typeof HTMLElement !== 'undefined' && 'popover' in HTMLElement.prototype;

const MODAL_PANEL_SEL = '.intake-modal, .photo-lightbox-content, .receipt-sheet-preview';
const MODAL_BACKDROP_SEL = '.intake-modal-backdrop, .photo-lightbox, .receipt-preview';

const RATING_LABELS = {
    1: 'Sangat kurang',
    2: 'Kurang',
    3: 'Cukup',
    4: 'Baik',
    5: 'Sangat baik',
};

function syncModalScrollLock() {
    const hasOpenModal =
        document.querySelector('dialog.modal-layer[open]') !== null ||
        document.querySelector('.anchor-bubble-host.is-modal-mode.is-open') !== null;
    document.documentElement.classList.toggle('modal-open', hasOpenModal);
}

function getBubbleCloseContainer(closingDialog) {
    const others = Array.from(document.querySelectorAll('dialog[open]')).filter(
        (d) => d !== closingDialog,
    );
    return others[others.length - 1] || document.body;
}

setupBubbleSource();
setupPageSlide();
setupPressBounce();
setupScrollbarAutohide();

registerAnchorBubble(Alpine);
registerCustomSelect(Alpine);
registerDatePicker(Alpine);

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function appFetch(url, options = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
        ...(options.headers || {}),
    };

    return fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers,
    });
}

function formatLastSeen(iso) {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }

    return date.toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function extractErrorMessage(data, fallback = 'Permintaan gagal.') {
    if (data && typeof data === 'object') {
        if (typeof data.error === 'string' && data.error.trim() !== '') {
            return data.error;
        }
        if (data.errors && typeof data.errors === 'object') {
            for (const list of Object.values(data.errors)) {
                if (Array.isArray(list) && typeof list[0] === 'string' && list[0].trim() !== '') {
                    return list[0];
                }
            }
        }
        if (typeof data.message === 'string' && data.message.trim() !== '') {
            return data.message;
        }
    }

    return fallback;
}

Alpine.store('confirm', {
    open: false,
    title: '',
    message: '',
    confirmLabel: 'Ya, lanjutkan',
    cancelLabel: 'Batal',
    tone: 'primary',
    eyebrow: '',
    _resolver: null,

    ask(options = {}) {
        if (this._resolver) {
            this._resolver(false);
            this._resolver = null;
        }

        this.title = options.title || 'Konfirmasi';
        this.message = options.message || '';
        this.confirmLabel = options.confirmLabel || 'Ya, lanjutkan';
        this.cancelLabel = options.cancelLabel || 'Batal';
        this.tone = options.tone === 'danger' ? 'danger' : 'primary';
        this.eyebrow = options.eyebrow || '';
        this.open = true;

        return new Promise((resolve) => {
            this._resolver = resolve;
        });
    },

    settle(value) {
        const resolve = this._resolver;
        this._resolver = null;
        this.open = false;

        if (resolve) {
            resolve(Boolean(value));
        }
    },
});

Alpine.data('modalLayer', ({ name = null, closeable = true, initialOpen = false } = {}) => ({
    name,
    closeable,
    open: false,
    _previouslyFocused: null,
    _bubbleSource: null,
    _openedAt: 0,

    init() {
        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            if (this.closeable) {
                this.hide();
            }
        });

        this.$watch('open', (isOpen) => {
            if (isOpen) {
                this._openDialog();
            } else {
                this._closeDialog();
            }
        });

        if (initialOpen) {
            this.$nextTick(() => this.show());
        }
    },

    show() {
        this.open = true;
    },

    hide() {
        this.open = false;
    },

    _openDialog() {
        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        this._previouslyFocused =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        this._bubbleSource = pickBubbleSource(this._previouslyFocused);
        this._openedAt = performance.now();

        if (dialog.open && !dialog.matches(':modal')) {
            dialog.close();
        }

        if (!dialog.open) {
            try {
                dialog.showModal();
            } catch {
                dialog.setAttribute('open', '');
            }
        }

        syncModalScrollLock();

        const panel = dialog.querySelector(MODAL_PANEL_SEL);
        const backdrop = dialog.querySelector(MODAL_BACKDROP_SEL);
        if (panel instanceof HTMLElement) {
            bubbleOpen(panel, backdrop instanceof HTMLElement ? backdrop : null, this._bubbleSource);
        }

        requestAnimationFrame(() => {
            const initial = dialog.querySelector('[data-autofocus]');
            (initial || dialog).focus({ preventScroll: true });
        });
    },

    _closeDialog() {
        const dialog = this.$refs.dialog;
        if (dialog && dialog.open) {
            const layer =
                dialog.querySelector(MODAL_BACKDROP_SEL) || dialog.querySelector(MODAL_PANEL_SEL);
            if (layer instanceof HTMLElement && performance.now() - this._openedAt > 80) {
                bubbleClose(
                    layer,
                    MODAL_PANEL_SEL,
                    this._bubbleSource,
                    getBubbleCloseContainer(dialog),
                );
            }
            dialog.close();
        }

        syncModalScrollLock();

        if (this._previouslyFocused && this._previouslyFocused.isConnected) {
            this._previouslyFocused.focus({ preventScroll: true });
        }
        this._previouslyFocused = null;
        this._bubbleSource = null;
    },
}));

Alpine.data('confirmDialogLayer', () => ({
    _previouslyFocused: null,
    _bubbleSource: null,
    _openedAt: 0,

    init() {
        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            this.$store.confirm.settle(false);
        });

        this.$watch('$store.confirm.open', (isOpen) => {
            if (isOpen) {
                this._openDialog();
            } else {
                this._closeDialog();
            }
        });
    },

    _openDialog() {
        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        this._previouslyFocused =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        this._bubbleSource = pickBubbleSource(this._previouslyFocused);
        this._openedAt = performance.now();

        if (dialog.open && !dialog.matches(':modal')) {
            dialog.close();
        }

        if (!dialog.open) {
            try {
                dialog.showModal();
            } catch {
                dialog.setAttribute('open', '');
            }
        }

        syncModalScrollLock();

        const panel = dialog.querySelector(MODAL_PANEL_SEL);
        const backdrop = dialog.querySelector(MODAL_BACKDROP_SEL);
        if (panel instanceof HTMLElement) {
            bubbleOpen(panel, backdrop instanceof HTMLElement ? backdrop : null, this._bubbleSource);
        }

        requestAnimationFrame(() => {
            const initial = dialog.querySelector('[data-autofocus]');
            (initial || dialog).focus({ preventScroll: true });
        });
    },

    _closeDialog() {
        const dialog = this.$refs.dialog;
        if (dialog && dialog.open) {
            const layer =
                dialog.querySelector(MODAL_BACKDROP_SEL) || dialog.querySelector(MODAL_PANEL_SEL);
            if (layer instanceof HTMLElement && performance.now() - this._openedAt > 80) {
                bubbleClose(
                    layer,
                    MODAL_PANEL_SEL,
                    this._bubbleSource,
                    getBubbleCloseContainer(dialog),
                );
            }
            dialog.close();
        }

        syncModalScrollLock();

        if (this._previouslyFocused && this._previouslyFocused.isConnected) {
            this._previouslyFocused.focus({ preventScroll: true });
        }
        this._previouslyFocused = null;
        this._bubbleSource = null;
    },
}));

Alpine.data('profileMenu', () => ({
    open: false,
    supportsPopover,
    _onResize: null,

    init() {
        const popover = this.$refs.popover;
        const trigger = this.$refs.trigger;

        if (!this.supportsPopover || !popover || !trigger) {
            return;
        }

        popover.setAttribute('popover', 'auto');

        popover.addEventListener('beforetoggle', (event) => {
            if (event.newState !== 'open') {
                playPopoverCloseGhost(popover, trigger, 'profile-menu-ghost');
                return;
            }

            const rect = trigger.getBoundingClientRect();
            const height = trigger.offsetHeight || rect.height;
            const width = trigger.offsetWidth || rect.width;
            const top = rect.top + rect.height / 2 - height / 2;
            const right = window.innerWidth - (rect.left + rect.width / 2 + width / 2);

            popover.style.setProperty('--profile-menu-top', `${Math.round(top)}px`);
            popover.style.setProperty(
                '--profile-menu-right',
                `${Math.max(8, Math.round(right))}px`,
            );
            popover.style.setProperty('--profile-menu-min', `${Math.round(width)}px`);
            trigger.dataset.island = 'true';
        });

        popover.addEventListener('toggle', (event) => {
            this.open = event.newState === 'open';
            if (this.open) {
                morphPanel(popover, trigger, 'open');
            }
        });

        this._onResize = () => {
            if (popover.matches(':popover-open')) {
                popover.hidePopover();
            }
        };
        window.addEventListener('resize', this._onResize);
    },

    destroy() {
        if (this._onResize) {
            window.removeEventListener('resize', this._onResize);
        }
    },

    toggle() {
        const popover = this.$refs.popover;
        const trigger = this.$refs.trigger;
        if (this.supportsPopover && popover) {
            if (popover.matches(':popover-open')) {
                popover.hidePopover();
            } else {
                popover.showPopover();
            }
            return;
        }

        const nextOpen = !this.open;
        this.open = nextOpen;
        if (popover && trigger) {
            if (nextOpen) {
                trigger.dataset.island = 'true';
                this.$nextTick(() => morphPanel(popover, trigger, 'open'));
            } else {
                delete trigger.dataset.island;
                anchorJelly(trigger);
            }
        }
    },

    close() {
        const popover = this.$refs.popover;
        const trigger = this.$refs.trigger;
        if (this.supportsPopover && popover && popover.matches(':popover-open')) {
            popover.hidePopover();
        }
        this.open = false;
        if (!this.supportsPopover && trigger) {
            delete trigger.dataset.island;
        }
    },

    closeFallback() {
        if (!this.supportsPopover && this.open) {
            this.open = false;
            const trigger = this.$refs.trigger;
            if (trigger) {
                delete trigger.dataset.island;
                anchorJelly(trigger);
            }
        }
    },
}));

const SIDEBAR_BUBBLE_KEY = 'eservis:sidebar-bubble';
const BOTTOM_NAV_KEY = 'eservis:bottom-nav';

Alpine.data('sidebarBubble', () => ({
    visible: false,
    top: 0,
    left: 0,
    width: 0,
    height: 0,
    _activeKey: '',
    _observer: null,
    _onResize: null,

    get bubbleStyle() {
        return {
            '--sidebar-bubble-height': `${this.height}px`,
            '--sidebar-bubble-left': `${this.left}px`,
            '--sidebar-bubble-top': `${this.top}px`,
            '--sidebar-bubble-width': `${this.width}px`,
        };
    },

    init() {
        this._onResize = () => this.update();
        window.addEventListener('resize', this._onResize);

        this.$nextTick(() => {
            this._initWithGlide();
            if (typeof ResizeObserver !== 'undefined' && this.$refs.nav) {
                this._observer = new ResizeObserver(() => this.update());
                this._observer.observe(this.$refs.nav);
            }
        });
    },

    destroy() {
        if (this._observer) {
            this._observer.disconnect();
        }
        if (this._onResize) {
            window.removeEventListener('resize', this._onResize);
        }
    },

    _measureItem(item) {
        const nav = this.$refs.nav;
        if (!nav || !item) {
            return null;
        }
        const navRect = nav.getBoundingClientRect();
        const itemRect = item.getBoundingClientRect();
        return {
            height: itemRect.height,
            left: itemRect.left - navRect.left,
            top: itemRect.top - navRect.top + nav.scrollTop,
            width: itemRect.width,
            key: item.dataset.sidebarKey || item.getAttribute('href') || item.textContent?.trim() || '',
        };
    },

    _replayJelly() {
        const jelly = this.$refs.jelly;
        if (!(jelly instanceof HTMLElement) || prefersReducedMotion()) {
            return;
        }
        jelly.style.animation = 'none';
        void jelly.offsetWidth;
        jelly.style.animation = '';
    },

    _initWithGlide() {
        const nav = this.$refs.nav;
        if (!nav) {
            return;
        }
        const activeItem = nav.querySelector('[data-active-sidebar="true"]');
        const target = this._measureItem(activeItem);
        if (!target || target.width <= 0 || target.height <= 0) {
            this.visible = false;
            return;
        }

        let prev = null;
        try {
            const raw = sessionStorage.getItem(SIDEBAR_BUBBLE_KEY);
            sessionStorage.removeItem(SIDEBAR_BUBBLE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && Date.now() - Number(parsed.at || 0) < 3000) {
                    prev = parsed;
                }
            }
        } catch {
            prev = null;
        }

        const bubble = this.$refs.bubble;
        if (
            prev &&
            prev.key !== target.key &&
            !prefersReducedMotion() &&
            bubble instanceof HTMLElement
        ) {
            bubble.style.transition = 'none';
            this.height = Number(prev.height) || target.height;
            this.left = Number(prev.left) || target.left;
            this.top = Number(prev.top) || target.top;
            this.width = Number(prev.width) || target.width;
            this.visible = true;
            this._activeKey = target.key;

            this.$nextTick(() => {
                void bubble.offsetWidth;
                bubble.style.transition = '';
                this.height = target.height;
                this.left = target.left;
                this.top = target.top;
                this.width = target.width;
                this._replayJelly();
            });
            return;
        }

        this.height = target.height;
        this.left = target.left;
        this.top = target.top;
        this.width = target.width;
        this._activeKey = target.key;
        this.visible = true;
    },

    rememberForNav(event) {
        if (!this.visible) {
            return;
        }
        try {
            sessionStorage.setItem(
                SIDEBAR_BUBBLE_KEY,
                JSON.stringify({
                    top: this.top,
                    left: this.left,
                    width: this.width,
                    height: this.height,
                    key: this._activeKey,
                    at: Date.now(),
                }),
            );
        } catch {
            // Abaikan jika sessionStorage tidak tersedia.
        }

        const link = event?.currentTarget;
        if (link instanceof HTMLElement && !prefersReducedMotion()) {
            const targetEl = link.closest('.sidebar-dropdown')
                ? link.closest('.sidebar-dropdown').querySelector('summary')
                : link;
            const next = this._measureItem(targetEl);
            if (next && next.width > 0 && next.height > 0 && next.key !== this._activeKey) {
                this.height = next.height;
                this.left = next.left;
                this.top = next.top;
                this.width = next.width;
                this._replayJelly();
            }
        }
    },

    update() {
        const nav = this.$refs.nav;
        if (!nav) {
            return;
        }

        const activeItem = nav.querySelector('[data-active-sidebar="true"]');
        const target = this._measureItem(activeItem);
        if (!target || target.width <= 0 || target.height <= 0) {
            this.visible = false;
            return;
        }

        this.height = target.height;
        this.left = target.left;
        this.top = target.top;
        this.width = target.width;
        this._activeKey = target.key;
        this.visible = true;
    },
}));

Alpine.data('mobileBottomNav', ({ activeIndex = -1, count = 2 } = {}) => ({
    navActiveIndex: Number(activeIndex),
    navCount: Math.max(1, Number(count) || 1),

    init() {
        const nav = this.$el;
        const indicator = this.$refs.indicator;
        const jelly = this.$refs.jelly;
        if (!(nav instanceof HTMLElement)) {
            return;
        }

        let prev = null;
        try {
            const raw = sessionStorage.getItem(BOTTOM_NAV_KEY);
            sessionStorage.removeItem(BOTTOM_NAV_KEY);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && Date.now() - Number(parsed.at || 0) < 3000) {
                    prev = parsed;
                }
            }
        } catch {
            prev = null;
        }

        if (
            prev &&
            typeof prev.index === 'number' &&
            prev.index >= 0 &&
            this.navActiveIndex >= 0 &&
            prev.index !== this.navActiveIndex &&
            !prefersReducedMotion() &&
            indicator instanceof HTMLElement
        ) {
            indicator.style.transition = 'none';
            nav.style.setProperty('--nav-i', String(prev.index));
            void indicator.offsetWidth;
            indicator.style.transition = '';
            nav.style.setProperty('--nav-i', String(this.navActiveIndex));

            if (jelly instanceof HTMLElement) {
                jelly.style.animation = 'none';
                void jelly.offsetWidth;
                jelly.style.animation = '';
            }

            this._pulseNav(this.navActiveIndex);
        }
    },

    _pulseNav(index) {
        const nav = this.$el;
        if (!(nav instanceof HTMLElement) || typeof nav.animate !== 'function' || prefersReducedMotion()) {
            return;
        }
        const originX = `${((Math.max(0, index) + 0.5) / this.navCount) * 100}%`;
        nav.getAnimations().forEach((a) => a.cancel());
        nav.animate(
            [
                { scale: '1 1', transformOrigin: `${originX} 50%` },
                { scale: '1.018 0.972', transformOrigin: `${originX} 50%`, offset: 0.22 },
                { scale: '0.994 1.01', transformOrigin: `${originX} 50%`, offset: 0.5 },
                { scale: '1.003 0.998', transformOrigin: `${originX} 50%`, offset: 0.76 },
                { scale: '1 1', transformOrigin: `${originX} 50%` },
            ],
            { duration: 560, easing: 'cubic-bezier(0.22, 0.9, 0.3, 1)' },
        );
    },

    onSelect(index) {
        const nav = this.$el;
        try {
            sessionStorage.setItem(
                BOTTOM_NAV_KEY,
                JSON.stringify({ index: this.navActiveIndex, at: Date.now() }),
            );
        } catch {
            // Abaikan jika sessionStorage tidak tersedia.
        }
        if (nav instanceof HTMLElement && index !== this.navActiveIndex && !prefersReducedMotion()) {
            nav.style.setProperty('--nav-i', String(index));
            if (index === 0) {
                nav.dataset.edge = 'start';
            } else if (index === this.navCount - 1) {
                nav.dataset.edge = 'end';
            } else {
                delete nav.dataset.edge;
            }
            const jelly = this.$refs.jelly;
            if (jelly instanceof HTMLElement) {
                jelly.style.animation = 'none';
                void jelly.offsetWidth;
                jelly.style.animation = '';
            }
            this._pulseNav(index);
        }
    },
}));

Alpine.data('filterableTable', () => ({
    tableLoading: false,
    _onLoading: null,
    _onPageShow: null,

    init() {
        this._onLoading = () => {
            this.tableLoading = true;
        };
        this._onPageShow = () => {
            this.tableLoading = false;
        };
        window.addEventListener('table-filter-loading', this._onLoading);
        window.addEventListener('pageshow', this._onPageShow);
    },

    destroy() {
        if (this._onLoading) {
            window.removeEventListener('table-filter-loading', this._onLoading);
        }
        if (this._onPageShow) {
            window.removeEventListener('pageshow', this._onPageShow);
        }
    },
}));

Alpine.data('segmentedTabs', ({ active = '', ids = [] } = {}) => ({
    active,
    ids,
    left: 0,
    width: 0,
    ready: false,
    _observer: null,

    get indicatorStyle() {
        return {
            width: `${this.width}px`,
            transform: `translateX(${this.left}px)`,
            opacity: this.width ? 1 : 0,
        };
    },

    init() {
        this.$nextTick(() => {
            this.measure();
            requestAnimationFrame(() => {
                this.ready = true;
            });

            const list = this.$refs.list;
            if (typeof ResizeObserver !== 'undefined' && list) {
                this._observer = new ResizeObserver(() => this.measure());
                this._observer.observe(list);
                list.querySelectorAll('button').forEach((button) => {
                    this._observer.observe(button);
                });
            }

            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(() => this.measure()).catch(() => {});
            }
        });

        this.$watch('active', () => {
            this.$nextTick(() => this.measure(true));
        });
    },

    destroy() {
        if (this._observer) {
            this._observer.disconnect();
        }
    },

    measure(scrollActive = false) {
        const list = this.$refs.list;
        if (!list) {
            return;
        }

        const button = list.querySelector(`[data-tab-id="${this.active}"]`);
        if (!button) {
            return;
        }

        this.left = button.offsetLeft;
        this.width = button.offsetWidth;

        if (scrollActive && list.scrollWidth > list.clientWidth) {
            const target = button.offsetLeft - (list.clientWidth - button.offsetWidth) / 2;
            list.scrollTo({
                left: Math.max(0, target),
                behavior: this.ready ? 'smooth' : 'auto',
            });
        }
    },

    select(id) {
        this.active = id;
        this.$dispatch('tab-change', { id });
    },

    onKeyDown(event) {
        if (!this.ids.length) {
            return;
        }

        const index = this.ids.indexOf(this.active);
        let next = -1;

        if (event.key === 'ArrowRight') next = (index + 1) % this.ids.length;
        if (event.key === 'ArrowLeft') next = (index - 1 + this.ids.length) % this.ids.length;
        if (event.key === 'Home') next = 0;
        if (event.key === 'End') next = this.ids.length - 1;

        if (next < 0) {
            return;
        }

        event.preventDefault();
        const nextId = this.ids[next];
        this.select(nextId);
        this.$refs.list?.querySelector(`[data-tab-id="${nextId}"]`)?.focus();
    },
}));

Alpine.data('starRatingInput', (initial = 0) => ({
    value: Number(initial) || 0,
    hovered: 0,

    get shown() {
        return this.hovered || this.value;
    },

    get caption() {
        return this.shown
            ? RATING_LABELS[this.shown] || ''
            : 'Ketuk bintang untuk menilai';
    },

    pick(rating) {
        this.value = rating;
        this.$dispatch('rating-change', { value: rating });
    },
}));

Alpine.data('loginForm', ({
    action = '/login',
    initialUsername = '',
    initialError = '',
    sessionNotice = '',
} = {}) => ({
    action,
    username: initialUsername,
    password: '',
    showPassword: false,
    error: initialError,
    sessionNotice,
    loading: false,
    activeElsewhere: null,

    get lastSeenText() {
        return this.activeElsewhere ? formatLastSeen(this.activeElsewhere.lastSeenAt) : '';
    },

    submit() {
        this.login(false);
    },

    async login(force = false) {
        if (this.loading) {
            return;
        }

        this.error = '';
        this.loading = true;

        try {
            const response = await appFetch(this.action, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    username: this.username,
                    password: this.password,
                    force: Boolean(force),
                }),
            });

            let data = null;
            try {
                data = await response.json();
            } catch {
                data = null;
            }

            if (response.ok) {
                this._closeTakeoverModal();
                this.activeElsewhere = null;
                window.location.assign(data?.redirect || '/dashboard');
                return;
            }

            if (
                !force &&
                response.status === 409 &&
                data?.code === 'SESSION_ACTIVE_ELSEWHERE'
            ) {
                this.activeElsewhere = {
                    lastSeenAt: String(data.lastSeenAt || ''),
                };
                this._openTakeoverModal();
                this.loading = false;
                return;
            }

            this._closeTakeoverModal();
            this.activeElsewhere = null;

            const fallback =
                response.status === 419
                    ? 'Sesi halaman telah kedaluwarsa. Muat ulang halaman lalu coba lagi.'
                    : 'Login gagal.';
            this._resetPasswordField(extractErrorMessage(data, fallback));
        } catch {
            this._closeTakeoverModal();
            this.activeElsewhere = null;
            this._resetPasswordField('Tidak dapat terhubung ke server.');
        }

        this.loading = false;
    },

    cancelTakeover() {
        if (this.loading) {
            return;
        }

        this._closeTakeoverModal();
        this.activeElsewhere = null;
        this.password = '';
        this.showPassword = false;
        requestAnimationFrame(() => this.$refs.passwordInput?.focus());
    },

    _resetPasswordField(message) {
        this.error = message;
        this.password = '';
        this.showPassword = false;
        requestAnimationFrame(() => this.$refs.passwordInput?.focus());
    },

    _openTakeoverModal() {
        const dialog = this.$refs.takeoverDialog;
        if (!dialog) {
            return;
        }

        if (dialog.open && !dialog.matches(':modal')) {
            dialog.close();
        }

        if (!dialog.open) {
            try {
                dialog.showModal();
            } catch {
                dialog.setAttribute('open', '');
            }
        }

        syncModalScrollLock();

        requestAnimationFrame(() => {
            const initial = dialog.querySelector('[data-autofocus]');
            (initial || dialog).focus({ preventScroll: true });
        });
    },

    _closeTakeoverModal() {
        const dialog = this.$refs.takeoverDialog;
        if (dialog && dialog.open) {
            dialog.close();
        }

        syncModalScrollLock();
    },
}));

Alpine.data('sessionWatcher', ({
    statusUrl = '/session/status',
    loginUrl = '/login',
} = {}) => ({
    statusUrl,
    loginUrl,
    _ended: false,
    _timer: null,
    _onFocus: null,
    _onVisibility: null,

    init() {
        this._onFocus = () => this.check();
        this._onVisibility = () => this.check();

        window.addEventListener('focus', this._onFocus);
        document.addEventListener('visibilitychange', this._onVisibility);
        this._timer = window.setInterval(() => this.check(), 20_000);
    },

    destroy() {
        if (this._onFocus) {
            window.removeEventListener('focus', this._onFocus);
        }
        if (this._onVisibility) {
            document.removeEventListener('visibilitychange', this._onVisibility);
        }
        if (this._timer !== null) {
            window.clearInterval(this._timer);
        }
    },

    async check() {
        if (this._ended || document.visibilityState === 'hidden') {
            return;
        }

        try {
            const response = await appFetch(this.statusUrl, {
                method: 'GET',
                cache: 'no-store',
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            if (data && data.active === false) {
                this._ended = true;
                const reason = encodeURIComponent(data.reason || 'none');
                window.location.assign(`${this.loginUrl}?ended=${reason}`);
            }
        } catch {
            // Abaikan galat jaringan sementara saat polling.
        }
    },
}));

Alpine.data('confirmSubmit', ({
    eyebrow = '',
    title = 'Konfirmasi',
    message = '',
    confirmLabel = 'Ya, lanjutkan',
    cancelLabel = 'Batal',
    tone = 'primary',
} = {}) => ({
    eyebrow,
    title,
    message,
    confirmLabel,
    cancelLabel,
    tone,

    async handleSubmit(event) {
        event.preventDefault();
        const form = event.target;
        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.eyebrow,
            title: this.title,
            message: this.message,
            confirmLabel: this.confirmLabel,
            cancelLabel: this.cancelLabel,
            tone: this.tone,
        });

        if (confirmed && form instanceof HTMLFormElement) {
            form.submit();
        }
    },
}));

Alpine.data('userForm', ({
    isEdit = false,
    originalName = '',
    originalRole = '',
    originalActive = true,
    roleLabels = {},
} = {}) => ({
    isEdit,
    originalName,
    originalRole,
    originalActive,
    roleLabels,

    async handleSubmit(event) {
        if (!this.isEdit) {
            return;
        }

        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const formData = new FormData(form);
        const nextRole = String(formData.get('role') || '');
        const nextActive = String(formData.get('is_active') || '0') === '1';
        const nextPassword = String(formData.get('password') || '').trim();

        const changes = [];
        if (this.originalRole !== nextRole) {
            const fromLabel = this.roleLabels[this.originalRole] || this.originalRole;
            const toLabel = this.roleLabels[nextRole] || nextRole;
            changes.push(
                `Role berubah dari ${fromLabel} menjadi ${toLabel}; hak akses langsung ikut berubah.`,
            );
        }
        if (this.originalActive && !nextActive) {
            changes.push('Akun dinonaktifkan dan tidak bisa login lagi.');
        }
        if (nextPassword !== '') {
            changes.push('Password diganti; pengguna harus login dengan password baru.');
        }

        if (changes.length === 0) {
            return;
        }

        event.preventDefault();
        const confirmed = await this.$store.confirm.ask({
            eyebrow: 'Pengguna',
            title: `Simpan perubahan ${this.originalName}?`,
            message: changes.map((change) => `• ${change}`).join('\n'),
            confirmLabel: 'Ya, Simpan',
            tone: this.originalActive && !nextActive ? 'danger' : 'primary',
        });

        if (confirmed) {
            form.submit();
        }
    },
}));

Alpine.data('customerForm', ({
    currentId = 0,
    initialPhone = '',
    customers = [],
} = {}) => ({
    currentId: Number(currentId) || 0,
    phone: String(initialPhone || ''),
    customers: Array.isArray(customers) ? customers : [],

    get duplicateHint() {
        const digits = String(this.phone || '').replace(/\D/g, '');
        if (digits.length < 8) {
            return null;
        }

        const needle = digits.slice(-8);

        return (
            this.customers.find((customer) => {
                if (Number(customer.id) === this.currentId) {
                    return false;
                }

                const phoneDigits = String(customer.phone || '').replace(/\D/g, '');
                const normalizedDigits = String(customer.normalized_phone || '').replace(/\D/g, '');

                return phoneDigits.includes(needle) || normalizedDigits.includes(needle);
            }) || null
        );
    },

    get duplicateHintMessage() {
        const match = this.duplicateHint;
        if (!match) {
            return '';
        }

        return `Nomor mirip/sama ditemukan: ${match.name} - ${match.phone}. Cek data existing sebelum membuat pelanggan baru.`;
    },
}));

const ACCEPTED_PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_PHOTO_BYTES = 5 * 1024 * 1024;

function validateClientPhotos(files, maxFiles = 5) {
    if (!Array.isArray(files) || files.length === 0) {
        return 'Minimal satu foto wajib diunggah.';
    }
    if (files.length > maxFiles) {
        return 'Maksimal lima foto per aktivitas.';
    }
    if (
        files.some(
            (file) =>
                !ACCEPTED_PHOTO_MIMES.includes(file.type) ||
                file.size <= 0 ||
                file.size > MAX_PHOTO_BYTES,
        )
    ) {
        return 'Foto harus JPG, PNG, atau WebP dengan ukuran maksimal 5 MB per file.';
    }
    return '';
}

Alpine.data('photoUploader', ({ maxFiles = 5, maxBytes = MAX_PHOTO_BYTES } = {}) => ({
    maxFiles: Number(maxFiles) || 5,
    maxBytes: Number(maxBytes) || MAX_PHOTO_BYTES,
    photos: [],
    photoMessage: '',

    destroy() {
        for (const item of this.photos) {
            if (item.url) {
                URL.revokeObjectURL(item.url);
            }
        }
    },

    _fileKey(file) {
        return `${file.name}-${file.size}-${file.lastModified}`;
    },

    _emitChange() {
        this.$dispatch('photos-changed', {
            files: this.photos.map((item) => item.file),
        });
    },

    addFiles(incoming) {
        this.photoMessage = '';

        const valid = incoming.filter(
            (file) =>
                ACCEPTED_PHOTO_MIMES.includes(file.type) &&
                file.size > 0 &&
                file.size <= this.maxBytes,
        );

        if (valid.length !== incoming.length) {
            this.photoMessage =
                'Sebagian file dilewati. Gunakan JPG, PNG, atau WebP maksimal 5 MB.';
        }

        const merged = [...this.photos];
        for (const file of valid) {
            const key = this._fileKey(file);
            if (!merged.some((current) => current.key === key)) {
                merged.push({
                    key,
                    file,
                    url: URL.createObjectURL(file),
                });
            }
        }

        if (merged.length > this.maxFiles) {
            this.photoMessage = `Maksimal ${this.maxFiles} foto. Foto selebihnya tidak ditambahkan.`;
            for (const extra of merged.slice(this.maxFiles)) {
                if (extra.url) {
                    URL.revokeObjectURL(extra.url);
                }
            }
        }

        this.photos = merged.slice(0, this.maxFiles);
        this.syncInput();
        this._emitChange();
    },

    handleInput(event) {
        const incoming = Array.from(event.target?.files || []);
        if (incoming.length > 0) {
            this.addFiles(incoming);
        } else {
            this.syncInput();
        }
    },

    handleDrop(event) {
        const incoming = Array.from(event.dataTransfer?.files || []);
        if (incoming.length > 0) {
            this.addFiles(incoming);
        }
    },

    removePhoto(targetKey) {
        const removed = this.photos.find((item) => item.key === targetKey);
        if (removed?.url) {
            URL.revokeObjectURL(removed.url);
        }
        this.photos = this.photos.filter((item) => item.key !== targetKey);
        this.photoMessage = '';
        this.syncInput();
        this._emitChange();
    },

    clearPhotos() {
        for (const item of this.photos) {
            if (item.url) {
                URL.revokeObjectURL(item.url);
            }
        }
        this.photos = [];
        this.photoMessage = '';
        this.syncInput();
        this._emitChange();
    },

    syncInput() {
        const input = this.$refs.photoInput;
        if (!input || typeof DataTransfer === 'undefined') {
            return;
        }

        const dt = new DataTransfer();
        for (const item of this.photos) {
            dt.items.add(item.file);
        }
        input.files = dt.files;
    },
}));

Alpine.data('intakeForm', ({
    claimServiceType = 'Claim Garansi',
    customerPhone = '',
    customerName = '',
    customerAddress = '',
    deviceType = '',
    brand = '',
    model = '',
    serialNumber = '',
    warranty = '',
    accessories = '',
    complaint = '',
    serviceType = '',
    technicianId = '',
    estimatedCompletion = '',
    initialErrors = {},
    initialSubmitError = '',
} = {}) => ({
    claimServiceType,
    customerPhone: String(customerPhone || ''),
    customerName: String(customerName || ''),
    customerAddress: String(customerAddress || ''),
    deviceType: String(deviceType || ''),
    brand: String(brand || ''),
    model: String(model || ''),
    serialNumber: String(serialNumber || ''),
    warranty: String(warranty || ''),
    accessories: String(accessories || ''),
    complaint: String(complaint || ''),
    serviceType: String(serviceType || ''),
    technicianId: String(technicianId || ''),
    estimatedCompletion: String(estimatedCompletion || ''),
    selectedPhotos: [],
    fieldErrors:
        initialErrors && typeof initialErrors === 'object' ? { ...initialErrors } : {},
    submitError: String(initialSubmitError || ''),
    saving: false,

    get isClaim() {
        return this.serviceType === this.claimServiceType;
    },

    clearFieldError(field) {
        if (this.fieldErrors[field]) {
            const next = { ...this.fieldErrors };
            delete next[field];
            this.fieldErrors = next;
        }
        this.submitError = '';
    },

    onServiceTypeChange() {
        this.clearFieldError('serviceType');
        if (this.isClaim) {
            this.technicianId = '';
            this.clearFieldError('technicianId');
        }
    },

    onPhotosChanged(files) {
        this.selectedPhotos = Array.isArray(files) ? files : [];
        this.clearFieldError('photos');
    },

    validateForm() {
        const errors = {};
        if (!this.customerPhone.trim()) {
            errors.customerPhone = 'Nomor telepon pelanggan wajib diisi.';
        }
        if (!this.customerName.trim()) {
            errors.customerName = 'Nama pelanggan wajib diisi.';
        }
        if (!this.deviceType) {
            errors.deviceType = 'Pilih jenis perangkat.';
        }
        if (!this.brand.trim()) {
            errors.brand = 'Merk perangkat wajib diisi.';
        }
        if (!this.model.trim()) {
            errors.model = 'Model perangkat wajib diisi.';
        }
        if (!this.serialNumber.trim()) {
            errors.serialNumber = 'Serial number wajib diisi.';
        }
        if (!this.warranty.trim()) {
            errors.warranty = 'Informasi masa garansi wajib diisi.';
        }
        if (!this.accessories.trim()) {
            errors.accessories = 'Kelengkapan perangkat wajib diisi.';
        }
        if (!this.complaint.trim()) {
            errors.complaint = 'Deskripsi masalah wajib diisi.';
        }
        if (!this.serviceType) {
            errors.serviceType = 'Pilih jenis servis.';
        }

        if (!this.selectedPhotos.length) {
            errors.photos = 'Minimal satu foto kondisi awal wajib diunggah.';
        } else if (this.selectedPhotos.length > 5) {
            errors.photos = 'Maksimal lima foto kondisi awal.';
        } else if (
            this.selectedPhotos.some(
                (file) =>
                    !ACCEPTED_PHOTO_MIMES.includes(file.type) ||
                    file.size <= 0 ||
                    file.size > MAX_PHOTO_BYTES,
            )
        ) {
            errors.photos = 'Gunakan JPG, PNG, atau WebP maksimal 5 MB per foto.';
        }

        return errors;
    },

    handleSubmit(event) {
        if (this.saving) {
            event.preventDefault();
            return;
        }

        this.submitError = '';
        const errors = this.validateForm();
        this.fieldErrors = errors;

        if (Object.keys(errors).length > 0) {
            event.preventDefault();
            return;
        }

        this.saving = true;
    },
}));

Alpine.data('serviceFilterBar', ({
    baseUrl = '/services',
    isOffice = false,
    isAdminService = false,
    q = '',
    status = '',
    paymentStatus = '',
    technicianId = '',
    dateFrom = '',
    dateTo = '',
    onlyMine = false,
} = {}) => ({
    baseUrl,
    isOffice: Boolean(isOffice),
    isAdminService: Boolean(isAdminService),
    q: String(q || ''),
    status: String(status || ''),
    paymentStatus: String(paymentStatus || ''),
    technicianId: String(technicianId || ''),
    dateFrom: String(dateFrom || ''),
    dateTo: String(dateTo || ''),
    onlyMine: Boolean(onlyMine),
    periodMode: inferPeriodMode(String(dateFrom || ''), String(dateTo || '')),
    _debounceTimer: null,

    get hasActiveFilters() {
        return Boolean(
            this.q.trim() ||
                this.status ||
                (this.isOffice && this.paymentStatus) ||
                this.technicianId ||
                this.dateFrom ||
                this.dateTo ||
                (this.isAdminService && this.onlyMine),
        );
    },

    destroy() {
        if (this._debounceTimer !== null) {
            window.clearTimeout(this._debounceTimer);
        }
    },

    onSearchInput() {
        if (this._debounceTimer !== null) {
            window.clearTimeout(this._debounceTimer);
        }
        this._debounceTimer = window.setTimeout(() => {
            this._debounceTimer = null;
            this.applyNow();
        }, 350);
    },

    submitNow() {
        if (this._debounceTimer !== null) {
            window.clearTimeout(this._debounceTimer);
            this._debounceTimer = null;
        }
        this.applyNow();
    },

    selectPeriod(mode) {
        this.periodMode = mode;
        if (mode === 'custom') {
            return;
        }
        if (mode === 'all') {
            this.dateFrom = '';
            this.dateTo = '';
            this.applyNow();
            return;
        }
        const range = periodPresetRange(mode);
        this.dateFrom = range.from;
        this.dateTo = range.to;
        this.applyNow();
    },

    resetPeriod() {
        this.periodMode = 'all';
        this.dateFrom = '';
        this.dateTo = '';
        this.applyNow();
    },

    toggleOnlyMine() {
        if (!this.isAdminService) {
            return;
        }
        this.onlyMine = !this.onlyMine;
        this.applyNow();
    },

    resetFilters() {
        this.q = '';
        this.status = '';
        this.paymentStatus = '';
        this.technicianId = '';
        this.dateFrom = '';
        this.dateTo = '';
        this.onlyMine = false;
        this.periodMode = 'all';
        this.submitNow();
    },

    applyNow() {
        const params = new URLSearchParams();
        if (this.isAdminService && this.onlyMine) {
            params.set('owner', 'me');
        }
        if (this.q.trim()) {
            params.set('q', this.q.trim());
        }
        if (this.status) {
            params.set('status', this.status);
        }
        if (this.isOffice && this.paymentStatus) {
            params.set('paymentStatus', this.paymentStatus);
        }
        if (this.technicianId) {
            params.set('technicianId', this.technicianId);
        }
        if (this.dateFrom) {
            params.set('dateFrom', this.dateFrom);
        }
        if (this.dateTo) {
            params.set('dateTo', this.dateTo);
        }

        const qs = params.toString();
        window.dispatchEvent(new CustomEvent('table-filter-loading'));
        window.location.assign(qs ? `${this.baseUrl}?${qs}` : this.baseUrl);
    },
}));

Alpine.data('clickableTable', () => ({
    openRow(event, href) {
        if (!href || event.defaultPrevented) {
            return;
        }
        if (
            event.target instanceof HTMLElement &&
            event.target.closest("a, button, input, select, textarea, label, summary, [role='button']")
        ) {
            return;
        }
        if (window.getSelection()?.toString()) {
            return;
        }
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button === 1) {
            window.open(href, '_blank', 'noopener');
            return;
        }
        navigateWithPageSlide(href);
    },
}));

Alpine.data('statusTimeline', () => ({
    edges: { start: true, end: true },
    _observer: null,

    init() {
        this.$nextTick(() => {
            const rail = this.$refs.rail;
            if (!rail) {
                return;
            }

            if (typeof ResizeObserver !== 'undefined') {
                this._observer = new ResizeObserver(() => this.updateEdges());
                this._observer.observe(rail);
            }

            const target = rail.scrollWidth - rail.clientWidth;
            if (target > 0) {
                const reduceMotion =
                    typeof window.matchMedia === 'function' &&
                    window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                if (reduceMotion) {
                    rail.scrollLeft = target;
                } else {
                    rail.scrollTo({ left: target, behavior: 'smooth' });
                }
            }

            this.updateEdges();
        });
    },

    destroy() {
        if (this._observer) {
            this._observer.disconnect();
        }
    },

    updateEdges() {
        const rail = this.$refs.rail;
        if (!rail) {
            return;
        }

        this.edges = {
            start: rail.scrollLeft <= 4,
            end: rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 4,
        };
    },

    scrollByStep(direction) {
        const rail = this.$refs.rail;
        if (!rail) {
            return;
        }

        const reduceMotion =
            typeof window.matchMedia === 'function' &&
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        rail.scrollBy({
            left: direction * 240,
            behavior: reduceMotion ? 'auto' : 'smooth',
        });
    },
}));

Alpine.data('transferTicketForm', ({
    transferType = 'TECHNICIAN',
    technicianId = '',
} = {}) => ({
    transferType: String(transferType || 'TECHNICIAN'),
    technicianId: String(technicianId || ''),

    onSelectWarranty() {
        if (this.transferType === 'WARRANTY_CLAIM') {
            this.technicianId = '';
        }
    },
}));

Alpine.data('diagnosisPanel', ({
    showForm = false,
    editingId = null,
    createUrl = '',
    editableMap = {},
    diagnosis = '',
    damageFound = '',
    recommendedAction = '',
    technicianNote = '',
} = {}) => ({
    showForm: Boolean(showForm),
    editingId: editingId !== null && editingId !== '' ? Number(editingId) : null,
    createUrl: String(createUrl || ''),
    editableMap: editableMap && typeof editableMap === 'object' ? editableMap : {},
    diagnosis: String(diagnosis || ''),
    damageFound: String(damageFound || ''),
    recommendedAction: String(recommendedAction || ''),
    technicianNote: String(technicianNote || ''),

    get formAction() {
        if (this.editingId !== null) {
            const item = this.editableMap[this.editingId] || this.editableMap[String(this.editingId)];
            if (item && item.updateUrl) {
                return item.updateUrl;
            }
        }

        return this.createUrl;
    },

    openCreate() {
        this.editingId = null;
        this.diagnosis = '';
        this.damageFound = '';
        this.recommendedAction = '';
        this.technicianNote = '';
        this.showForm = true;
        this.$nextTick(() => this.$refs.diagnosisInput?.focus());
    },

    openEdit(id) {
        const item = this.editableMap[id] || this.editableMap[String(id)];
        if (!item) {
            return;
        }

        this.editingId = Number(item.id);
        this.diagnosis = String(item.diagnosis || '');
        this.damageFound = String(item.damage_found || '');
        this.recommendedAction = String(item.recommended_action || '');
        this.technicianNote = String(item.technician_note || '');
        this.showForm = true;
        this.$nextTick(() => this.$refs.diagnosisInput?.focus());
    },

    cancel() {
        this.editingId = null;
        this.diagnosis = '';
        this.damageFound = '';
        this.recommendedAction = '';
        this.technicianNote = '';
        this.showForm = false;
    },
}));

Alpine.data('photoLightbox', () => ({
    open: false,
    url: '',
    note: '',
    _previouslyFocused: null,
    _bubbleSource: null,
    _openedAt: 0,

    init() {
        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            this.hide();
        });
    },

    show(detail = {}) {
        const nextUrl = typeof detail?.url === 'string' ? detail.url : '';
        if (!nextUrl) {
            return;
        }

        this.url = nextUrl;
        this.note = typeof detail?.note === 'string' ? detail.note : '';
        this.open = true;

        const dialog = this.$refs.dialog;
        if (!dialog) {
            return;
        }

        this._previouslyFocused =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        this._bubbleSource = pickBubbleSource(this._previouslyFocused);
        this._openedAt = performance.now();

        if (dialog.open && !dialog.matches(':modal')) {
            dialog.close();
        }

        if (!dialog.open) {
            try {
                dialog.showModal();
            } catch {
                dialog.setAttribute('open', '');
            }
        }

        syncModalScrollLock();

        const panel = dialog.querySelector(MODAL_PANEL_SEL);
        const backdrop = dialog.querySelector(MODAL_BACKDROP_SEL);
        if (panel instanceof HTMLElement) {
            bubbleOpen(panel, backdrop instanceof HTMLElement ? backdrop : null, this._bubbleSource);
        }

        requestAnimationFrame(() => {
            const initial = dialog.querySelector('[data-autofocus]');
            (initial || dialog).focus({ preventScroll: true });
        });
    },

    hide() {
        this.open = false;
        const dialog = this.$refs.dialog;
        if (dialog && dialog.open) {
            const layer =
                dialog.querySelector(MODAL_BACKDROP_SEL) || dialog.querySelector(MODAL_PANEL_SEL);
            if (layer instanceof HTMLElement && performance.now() - this._openedAt > 80) {
                bubbleClose(
                    layer,
                    MODAL_PANEL_SEL,
                    this._bubbleSource,
                    getBubbleCloseContainer(dialog),
                );
            }
            dialog.close();
        }

        this.url = '';
        this.note = '';
        syncModalScrollLock();

        if (this._previouslyFocused && this._previouslyFocused.isConnected) {
            this._previouslyFocused.focus({ preventScroll: true });
        }
        this._previouslyFocused = null;
        this._bubbleSource = null;
    },
}));

const nominalFormatter = new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 0,
});

const nominal = {
    format(value) {
        const parsed = Number(value) || 0;
        return parsed > 0 ? nominalFormatter.format(parsed) : '';
    },
    parse(value) {
        return Number(String(value || '').replace(/\D/g, '')) || 0;
    },
};

Alpine.data('estimatePanel', ({
    showComponentForm = false,
    editingItemId = null,
    createItemUrl = '',
    editableFees = {},
    feeName = '',
    feeQty = '1',
    feeUnitPrice = 0,
    feeDescription = '',
} = {}) => ({
    showComponentForm: Boolean(showComponentForm),
    editingItemId:
        editingItemId !== null && editingItemId !== '' ? Number(editingItemId) : null,
    createItemUrl: String(createItemUrl || ''),
    editableFees:
        editableFees && typeof editableFees === 'object' ? editableFees : {},
    feeName: String(feeName || ''),
    feeQty: String(feeQty || '1'),
    feeUnitPrice: Number(feeUnitPrice) || 0,
    feePriceDisplay: nominal.format(Number(feeUnitPrice) || 0),
    feeDescription: String(feeDescription || ''),

    get feeFormAction() {
        if (this.editingItemId !== null) {
            const item =
                this.editableFees[this.editingItemId] ||
                this.editableFees[String(this.editingItemId)];
            if (item && item.updateUrl) {
                return item.updateUrl;
            }
        }

        return this.createItemUrl;
    },

    openComponentForm() {
        this.showComponentForm = true;
        this.$nextTick(() => this.$refs.componentNameInput?.focus());
    },

    closeComponentForm() {
        this.showComponentForm = false;
    },

    onPriceInput(event) {
        const parsed = nominal.parse(event?.target?.value ?? this.feePriceDisplay);
        this.feeUnitPrice = parsed;
        this.feePriceDisplay = nominal.format(parsed);
    },

    startEditFee(id) {
        const item = this.editableFees[id] || this.editableFees[String(id)];
        if (!item) {
            return;
        }

        this.editingItemId = Number(item.id);
        this.feeName = String(item.item_name || '');
        this.feeQty = String(item.qty || 1);
        this.feeUnitPrice = Number(item.unit_price) || 0;
        this.feePriceDisplay = nominal.format(this.feeUnitPrice);
        this.feeDescription = String(item.description || '');
        this.$nextTick(() => this.$refs.feeNameInput?.focus());
    },

    cancelEditFee() {
        this.editingItemId = null;
        this.feeName = '';
        this.feeQty = '1';
        this.feeUnitPrice = 0;
        this.feePriceDisplay = '';
        this.feeDescription = '';
    },
}));

Alpine.data('approvalForm', ({
    serviceCode = '',
    decision = 'APPROVED',
    totalFormatted = 'Rp 0',
} = {}) => ({
    serviceCode: String(serviceCode || ''),
    decision: String(decision || 'APPROVED'),
    totalFormatted: String(totalFormatted || 'Rp 0'),

    async handleSubmit(event) {
        event.preventDefault();
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const isApproved = this.decision === 'APPROVED';
        const isRejected = this.decision === 'REJECTED';

        const title = isApproved
            ? 'Catat pengajuan disetujui?'
            : isRejected
              ? 'Catat pengajuan ditolak?'
              : 'Catat permintaan revisi?';

        const message = isApproved
            ? `Keputusan pelanggan dicatat sebagai DISETUJUI dengan total pengajuan jasa ${this.totalFormatted} dan teknisi dapat melanjutkan pengerjaan sesuai rincian biaya.`
            : isRejected
              ? `Keputusan pelanggan dicatat sebagai DITOLAK (total pengajuan jasa ${this.totalFormatted}). Pengerjaan sesuai pengajuan ini tidak dilanjutkan.`
              : `Pengajuan (total pengajuan jasa ${this.totalFormatted}) dikembalikan untuk direvisi sebelum diajukan ulang ke pelanggan.`;

        const confirmLabel = isApproved
            ? 'Ya, Disetujui'
            : isRejected
              ? 'Ya, Ditolak'
              : 'Ya, Minta Revisi';

        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title,
            message,
            confirmLabel,
            tone: isRejected ? 'danger' : 'primary',
        });

        if (confirmed) {
            form.submit();
        }
    },
}));

Alpine.data('paymentForm', ({
    serviceCode = '',
    remaining = 0,
    paymentType = 'PAYMENT',
    paymentMethod = 'CASH',
    amount = 0,
    amountDisplay = '',
    note = '',
} = {}) => ({
    serviceCode: String(serviceCode || ''),
    remaining: Number(remaining) || 0,
    paymentType: String(paymentType || 'PAYMENT'),
    paymentMethod: String(paymentMethod || 'CASH'),
    amount: Number(amount) || 0,
    amountDisplay:
        amountDisplay !== '' && amountDisplay !== null && amountDisplay !== undefined
            ? String(amountDisplay)
            : nominal.format(Number(amount) || 0),
    note: String(note || ''),

    onAmountInput(event) {
        const parsed = nominal.parse(event?.target?.value ?? this.amountDisplay);
        this.amount = parsed;
        this.amountDisplay = nominal.format(parsed);
    },

    fillFinalPayment() {
        const target = Math.max(0, Number(this.remaining) || 0);
        this.amount = target;
        this.amountDisplay = nominal.format(target);
        this.paymentType = 'FINAL_PAYMENT';
        this.paymentMethod = 'CASH';
        this.note = 'Pelunasan biaya jasa service.';
    },

    reset() {
        this.amount = 0;
        this.amountDisplay = '';
        this.paymentType = 'PAYMENT';
        this.paymentMethod = 'CASH';
        this.note = '';
    },

    async handleSubmit(event) {
        event.preventDefault();
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || this.amount <= 0) {
            return;
        }

        const isRefund = this.paymentType === 'REFUND';
        const typeLabel = isRefund
            ? 'refund/koreksi'
            : this.paymentType === 'FINAL_PAYMENT'
              ? 'pelunasan'
              : 'pembayaran';
        const methodLabels = {
            CASH: 'Tunai',
            TRANSFER: 'Transfer',
            QRIS: 'QRIS',
        };
        const methodLabel = methodLabels[this.paymentMethod] || this.paymentMethod;
        const formattedAmount = `Rp ${nominal.format(this.amount) || '0'}`;

        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title: isRefund ? 'Catat refund/koreksi?' : `Simpan ${typeLabel}?`,
            message: `Catat ${typeLabel} sebesar ${formattedAmount} via ${methodLabel}. Catatan pembayaran masuk ke laporan dan tidak bisa dihapus dari aplikasi.`,
            confirmLabel: isRefund ? 'Ya, Catat Refund' : 'Ya, Simpan',
            tone: isRefund ? 'danger' : 'primary',
        });

        if (confirmed) {
            form.submit();
        }
    },
}));

Alpine.data('manualStatusForm', ({
    serviceCode = '',
    status = '',
    allowedStatuses = [],
    statusLabels = {},
} = {}) => ({
    serviceCode: String(serviceCode || ''),
    status: String(status || ''),
    allowedStatuses: Array.isArray(allowedStatuses) ? allowedStatuses : [],
    statusLabels: statusLabels && typeof statusLabels === 'object' ? statusLabels : {},

    get isAllowed() {
        return this.allowedStatuses.includes(this.status);
    },

    async handleSubmit(event) {
        event.preventDefault();
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !this.isAllowed) {
            return;
        }

        const cancelling = this.status === 'DIBATALKAN';
        const label = this.statusLabels[this.status] || this.status;

        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title: cancelling ? 'Batalkan tiket servis?' : `Ubah status ke ${label}?`,
            message: cancelling
                ? 'Tiket akan ditutup sebagai DIBATALKAN dan pengerjaan dihentikan. Status ini final dan tidak bisa dikembalikan dari aplikasi.'
                : `Tiket akan ditutup dengan status ${label}. Status ini final dan tidak bisa dikembalikan dari aplikasi.`,
            confirmLabel: cancelling ? 'Ya, Batalkan Tiket' : 'Ya, Ubah Status',
            cancelLabel: 'Kembali',
            tone: 'danger',
        });

        if (confirmed) {
            form.submit();
        }
    },
}));

Alpine.data('technicianProgressForm', ({ serviceCode = '' } = {}) => ({
    serviceCode: String(serviceCode || ''),

    async confirmFinish(event) {
        event.preventDefault();
        // $el di handler @click = tombol, bukan form → ambil form induknya.
        const form = event.target instanceof Element ? event.target.closest('form') : null;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title: 'Tandai pengerjaan selesai?',
            message:
                'Status berubah menjadi SELESAI dan Admin Service akan menyiapkan pengambilan. Pastikan semua aktivitas dan foto hasil pengerjaan sudah dicatat.',
            confirmLabel: 'Ya, Selesai',
            tone: 'primary',
        });

        if (confirmed) {
            const hidden = this.$refs.confirmedStatus;
            if (hidden instanceof HTMLInputElement) {
                hidden.disabled = false;
                hidden.value = 'SELESAI';
            }
            form.submit();
        }
    },
}));

Alpine.data('componentWaitForm', ({
    note = '',
    durationAmount = '',
    durationUnit = 'DAY',
    initialError = '',
} = {}) => ({
    note: String(note || ''),
    durationAmount: String(durationAmount || ''),
    durationUnit: String(durationUnit || 'DAY'),
    errorText: String(initialError || ''),

    clearError() {
        this.errorText = '';
    },

    handleSubmit(event) {
        this.errorText = '';
        const trimmedNote = this.note.trim();
        const parsed = Number(this.durationAmount);

        if (trimmedNote.length < 3) {
            event.preventDefault();
            this.errorText = 'Komponen atau alasan menunggu wajib diisi.';
            return;
        }

        if (!Number.isInteger(parsed) || parsed <= 0 || parsed > 10000) {
            event.preventDefault();
            this.errorText = 'Durasi menunggu wajib berupa angka lebih dari 0.';
        }
    },
}));

Alpine.data('workActivityForm', ({
    note = '',
    durationAmount = '',
    durationUnit = 'HOUR',
    initialError = '',
} = {}) => ({
    note: String(note || ''),
    durationAmount: String(durationAmount || ''),
    durationUnit: String(durationUnit || 'HOUR'),
    selectedPhotos: [],
    errorText: String(initialError || ''),

    clearError() {
        this.errorText = '';
    },

    onPhotosChanged(files) {
        this.selectedPhotos = Array.isArray(files) ? files : [];
        this.clearError();
    },

    handleSubmit(event) {
        this.errorText = '';
        const trimmedNote = this.note.trim();
        const parsed = Number(this.durationAmount);

        if (trimmedNote.length < 3) {
            event.preventDefault();
            this.errorText = 'Catatan aktivitas wajib diisi.';
            return;
        }

        if (!Number.isInteger(parsed) || parsed <= 0 || parsed > 10000) {
            event.preventDefault();
            this.errorText = 'Durasi pengerjaan wajib berupa angka lebih dari 0.';
            return;
        }

        const photoError = validateClientPhotos(this.selectedPhotos, 5);
        if (photoError) {
            event.preventDefault();
            this.errorText = photoError;
        }
    },
}));

Alpine.data('pickupDeviceForm', ({
    serviceCode = '',
    note = '',
    initialError = '',
} = {}) => ({
    serviceCode: String(serviceCode || ''),
    note: String(note || ''),
    selectedPhotos: [],
    errorText: String(initialError || ''),

    clearError() {
        this.errorText = '';
    },

    onPhotosChanged(files) {
        this.selectedPhotos = Array.isArray(files) ? files : [];
        this.clearError();
    },

    async handleSubmit(event) {
        event.preventDefault();
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        this.errorText = '';
        const photoError = validateClientPhotos(this.selectedPhotos, 5);
        if (photoError) {
            this.errorText = photoError;
            return;
        }

        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title: 'Serahkan perangkat ke pelanggan?',
            message:
                'Tiket akan ditutup sebagai DIAMBIL. Biaya dan pembayaran terkunci setelah serah terima.',
            confirmLabel: 'Ya, Serahkan',
            tone: 'primary',
        });

        if (confirmed) {
            form.submit();
        }
    },
}));

Alpine.data('trackingDecisionForm', ({ serviceCode = '' } = {}) => ({
    serviceCode: String(serviceCode || ''),
    decisionSaving: false,

    async confirmDecision(event, status) {
        event.preventDefault();
        if (this.decisionSaving) {
            return;
        }

        // $el di handler @click = tombol, bukan form -> ambil form induknya.
        const form = event.target instanceof Element ? event.target.closest('form') : null;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const approving = status === 'APPROVED';
        const confirmed = await this.$store.confirm.ask({
            eyebrow: this.serviceCode,
            title: approving ? 'Setujui pengajuan servis?' : 'Tolak pengajuan servis?',
            message: approving
                ? 'Teknisi akan melanjutkan pengerjaan sesuai rincian biaya yang diajukan. Keputusan langsung tercatat dan tidak bisa diubah dari halaman ini.'
                : 'Pengerjaan sesuai pengajuan ini tidak akan dilanjutkan. Keputusan langsung tercatat dan tidak bisa diubah dari halaman ini.',
            confirmLabel: approving ? 'Ya, Setujui' : 'Ya, Tolak',
            tone: approving ? 'primary' : 'danger',
        });

        if (confirmed) {
            this.decisionSaving = true;
            const hidden = this.$refs.confirmedDecision;
            if (hidden instanceof HTMLInputElement) {
                hidden.disabled = false;
                hidden.value = status;
            }
            form.submit();
        }
    },
}));

Alpine.data('trackingReviewCard', ({
    pinned = false,
    rating = 0,
    resolution = '',
    adminService = '',
    comment = '',
    initialError = '',
    maxLength = 500,
} = {}) => ({
    overlayPinned: Boolean(pinned),
    selectedRating: Number(rating) || 0,
    selectedResolution: String(resolution || ''),
    selectedAdminService: String(adminService || ''),
    commentText: String(comment || ''),
    reviewErrorText: String(initialError || ''),
    reviewSaving: false,
    maxLength: Number(maxLength) || 500,

    init() {
        this._syncScrollLock();
        this.$watch('overlayPinned', () => this._syncScrollLock());
    },

    destroy() {
        document.documentElement.classList.remove('modal-open');
    },

    _syncScrollLock() {
        if (this.overlayPinned) {
            document.documentElement.classList.add('modal-open');
        } else {
            syncModalScrollLock();
        }
    },

    dismissOverlay() {
        this.overlayPinned = false;
    },

    pickRating(nextValue) {
        this.selectedRating = Number(nextValue) || 0;
        this.reviewErrorText = '';
    },

    pickResolution(nextValue) {
        this.selectedResolution = String(nextValue || '');
        this.reviewErrorText = '';
    },

    pickAdminService(nextValue) {
        this.selectedAdminService = String(nextValue || '');
        this.reviewErrorText = '';
    },

    clearError() {
        this.reviewErrorText = '';
    },

    handleSubmit(event) {
        if (this.reviewSaving) {
            event.preventDefault();
            return;
        }

        if (!this.selectedRating || this.selectedRating < 1) {
            event.preventDefault();
            this.reviewErrorText = 'Rating minimal 1 bintang.';
            return;
        }

        if (this.selectedRating > 5) {
            event.preventDefault();
            this.reviewErrorText = 'Rating maksimal 5 bintang.';
            return;
        }

        if (!this.selectedResolution) {
            event.preventDefault();
            this.reviewErrorText = 'Pilih apakah masalah perangkat sudah teratasi.';
            return;
        }

        if (!this.selectedAdminService) {
            event.preventDefault();
            this.reviewErrorText = 'Pilih penilaian pelayanan admin.';
            return;
        }

        if (this.commentText.trim().length > this.maxLength) {
            event.preventDefault();
            this.reviewErrorText = `Komentar maksimal ${this.maxLength} karakter.`;
            return;
        }

        this.reviewErrorText = '';
        this.reviewSaving = true;
    },
}));

Alpine.data('trackingFloatingActions', () => ({
    actionsHidden: false,
    _timer: null,
    _onActivity: null,

    init() {
        this._onActivity = () => {
            this.actionsHidden = true;
            if (this._timer !== null) {
                window.clearTimeout(this._timer);
            }
            this._timer = window.setTimeout(() => {
                this.actionsHidden = false;
                this._timer = null;
            }, 700);
        };

        document.addEventListener('scroll', this._onActivity, { capture: true, passive: true });
        window.addEventListener('touchmove', this._onActivity, { passive: true });
        window.addEventListener('wheel', this._onActivity, { passive: true });
    },

    destroy() {
        if (this._onActivity) {
            document.removeEventListener('scroll', this._onActivity, true);
            window.removeEventListener('touchmove', this._onActivity);
            window.removeEventListener('wheel', this._onActivity);
        }
        if (this._timer !== null) {
            window.clearTimeout(this._timer);
        }
    },
}));

Alpine.data('approvalStatusPoller', ({
    pollUrl = '',
    initialStatus = '',
    intervalMs = 15000,
} = {}) => ({
    pollUrl: String(pollUrl || ''),
    initialStatus: String(initialStatus || ''),
    intervalMs: Math.max(5000, Number(intervalMs) || 15000),
    _timer: null,
    _inFlight: false,
    _stopped: false,
    _onWake: null,

    init() {
        if (!this.pollUrl || this.initialStatus !== 'MENUNGGU_PERSETUJUAN') {
            return;
        }

        this._onWake = () => {
            if (document.visibilityState === 'visible') {
                this.check();
            }
        };

        window.addEventListener('focus', this._onWake);
        document.addEventListener('visibilitychange', this._onWake);
        this._timer = window.setInterval(() => this.check(), this.intervalMs);
    },

    destroy() {
        this.stop();
    },

    stop() {
        this._stopped = true;
        if (this._timer !== null) {
            window.clearInterval(this._timer);
            this._timer = null;
        }
        if (this._onWake) {
            window.removeEventListener('focus', this._onWake);
            document.removeEventListener('visibilitychange', this._onWake);
            this._onWake = null;
        }
    },

    async check() {
        if (this._stopped || this._inFlight || document.visibilityState !== 'visible') {
            return;
        }

        this._inFlight = true;
        try {
            const response = await appFetch(this.pollUrl, {
                method: 'GET',
                cache: 'no-store',
            });

            if (!response.ok) {
                return;
            }

            const data = await response.json();
            if (data && typeof data.status === 'string' && data.status !== this.initialStatus) {
                this.stop();
                window.location.reload();
            }
        } catch {
            // Abaikan galat jaringan sementara saat polling.
        } finally {
            this._inFlight = false;
        }
    },
}));

Alpine.data('qrLinkCopy', ({ url = '' } = {}) => ({
    url: String(url || ''),
    copied: false,
    _timer: null,

    destroy() {
        if (this._timer !== null) {
            window.clearTimeout(this._timer);
        }
    },

    async copyUrl() {
        if (!this.url) {
            return;
        }

        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(this.url);
                this.copied = true;
                if (this._timer !== null) {
                    window.clearTimeout(this._timer);
                }
                this._timer = window.setTimeout(() => {
                    this.copied = false;
                    this._timer = null;
                }, 2000);
            }
        } catch {
            // Pengguna tetap dapat menyalin langsung dari tautan di layar.
        }
    },
}));

window.nominal = nominal;
window.appFetch = appFetch;

Alpine.data('dashboardQueue', ({ initialTab = 'all' } = {}) => ({
    queueTab: String(initialTab || 'all'),

    selectQueueTab(id) {
        if (!id) {
            return;
        }
        this.queueTab = String(id);
    },
}));

Alpine.data('reportFilterBar', ({
    baseUrl = '/reports',
    dateFrom = '',
    dateTo = '',
    status = '',
    technicianId = '',
} = {}) => ({
    baseUrl,
    dateFrom: String(dateFrom || ''),
    dateTo: String(dateTo || ''),
    status: String(status || ''),
    technicianId: String(technicianId || ''),
    periodMode: inferPeriodMode(String(dateFrom || ''), String(dateTo || '')),

    selectPeriod(mode) {
        this.periodMode = mode;
        if (mode === 'custom') {
            return;
        }
        if (mode === 'all') {
            this.dateFrom = '';
            this.dateTo = '';
            this.applyNow();
            return;
        }
        const range = periodPresetRange(mode);
        this.dateFrom = range.from;
        this.dateTo = range.to;
        this.applyNow();
    },

    resetPeriod() {
        this.periodMode = 'all';
        this.dateFrom = '';
        this.dateTo = '';
        this.applyNow();
    },

    submitNow() {
        this.applyNow();
    },

    applyNow() {
        const params = new URLSearchParams();
        if (this.dateFrom) {
            params.set('dateFrom', this.dateFrom);
        }
        if (this.dateTo) {
            params.set('dateTo', this.dateTo);
        }
        if (this.status) {
            params.set('status', this.status);
        }
        if (this.technicianId) {
            params.set('technicianId', this.technicianId);
        }

        const qs = params.toString();
        window.dispatchEvent(new CustomEvent('table-filter-loading'));
        window.location.assign(qs ? `${this.baseUrl}?${qs}` : this.baseUrl);
    },
}));

Alpine.data('reportExportMenu', () => ({
    close() {
        if (this.$el instanceof HTMLDetailsElement && this.$el.open) {
            this.$el.open = false;
        }
    },
}));

Alpine.data('waSettingsPanel', ({
    enabled = false,
    statusUrl = '',
    initialState = 'disabled',
    initialLabel = 'Nonaktif',
    initialTone = 'warn',
    initialMessage = null,
    initialQrSvg = null,
    initialLinkedPhone = '-',
    initialConnectedSince = null,
    initialCounts = { PENDING: 0, SENDING: 0, SENT: 0, FAILED: 0 },
} = {}) => ({
    waEnabled: Boolean(enabled),
    waStatusUrl: String(statusUrl || ''),
    waConnState: String(initialState || 'disabled'),
    waConnLabel: String(initialLabel || 'Nonaktif'),
    waConnTone: String(initialTone || 'warn'),
    waConnMessage: initialMessage || '',
    waQrSvg: initialQrSvg || '',
    waLinkedPhone: String(initialLinkedPhone || '-'),
    waConnectedSince: initialConnectedSince || '',
    waCounts: initialCounts || { PENDING: 0, SENDING: 0, SENT: 0, FAILED: 0 },
    _waPollTimer: null,

    init() {
        if (!this.waEnabled || !this.waStatusUrl) {
            return;
        }

        this._scheduleNextPoll();
    },

    destroy() {
        if (this._waPollTimer !== null) {
            window.clearTimeout(this._waPollTimer);
            this._waPollTimer = null;
        }
    },

    _pollIntervalMs() {
        const isTransient =
            this.waConnState === 'connecting' ||
            this.waConnState === 'qr' ||
            Number(this.waCounts?.PENDING || 0) > 0;

        return isTransient ? 2000 : 10000;
    },

    _scheduleNextPoll() {
        if (this._waPollTimer !== null) {
            window.clearTimeout(this._waPollTimer);
        }
        this._waPollTimer = window.setTimeout(() => {
            void this.refreshStatus();
        }, this._pollIntervalMs());
    },

    async refreshStatus() {
        if (!this.waEnabled || !this.waStatusUrl) {
            return;
        }

        try {
            const response = await appFetch(this.waStatusUrl, { method: 'GET' });
            if (response.ok) {
                const payload = await response.json();
                if (payload?.connection) {
                    const prevState = this.waConnState;
                    this.waConnState = String(payload.connection.state || 'closed');
                    this.waConnLabel = String(payload.connection.label || 'Terputus');
                    this.waConnTone = String(payload.connection.tone || 'warn');
                    this.waConnMessage = payload.connection.message || '';
                    this.waQrSvg = payload.connection.qrSvg || '';
                    this.waLinkedPhone = String(payload.connection.linkedPhoneFormatted || '-');
                    this.waConnectedSince = payload.connection.connectedSince || '';
                    if (prevState !== this.waConnState && (this.waConnState === 'open' || prevState === 'open')) {
                        window.location.reload();
                        return;
                    }
                }
                if (payload?.counts) {
                    this.waCounts = payload.counts;
                }
            }
        } catch {
            // Abaikan galat sementara saat polling status.
        } finally {
            this._scheduleNextPoll();
        }
    },
}));

Alpine.data('waDeliveryForm', ({ initialAutoSend = false, initialTestMode = true } = {}) => ({
    autoSend: Boolean(initialAutoSend),
    testMode: Boolean(initialTestMode),
    _wasAutoSend: Boolean(initialAutoSend),
    _wasTestMode: Boolean(initialTestMode),

    async handleSubmit(event) {
        const form = event.target?.closest ? event.target.closest('form') : null;
        if (!form) {
            return;
        }

        const turningLive =
            this.autoSend &&
            !this.testMode &&
            (!this._wasAutoSend || this._wasTestMode);

        if (turningLive) {
            const ok = await this.$store.confirm.ask({
                eyebrow: 'WhatsApp',
                title: 'Kirim ke nomor pelanggan asli?',
                message: 'Dengan mode uji mati, pesan otomatis dikirim ke nomor pelanggan pada tiket baru. Tiket lama tetap tidak pernah dikirimi pesan.',
                confirmLabel: 'Ya, Kirim ke Pelanggan',
                tone: 'danger',
            });
            if (!ok) {
                return;
            }
        }

        form.submit();
    },
}));

Alpine.data('waContactPanel', ({
    initialText = '',
    defaultTemplate = '',
    phone = '',
    customerName = '',
    customerPhoneFormatted = '',
    testMode = true,
} = {}) => ({
    contactText: String(initialText || ''),
    defaultTemplate: String(defaultTemplate || ''),
    contactPhone: String(phone || ''),
    contactCustomerName: String(customerName || ''),
    contactPhoneFormatted: String(customerPhoneFormatted || ''),
    contactTestMode: Boolean(testMode),

    get isDirty() {
        return this.contactText !== this.defaultTemplate;
    },

    get waMeHref() {
        return `https://wa.me/${this.contactPhone}?text=${encodeURIComponent(this.contactText)}`;
    },

    resetTemplate() {
        this.contactText = this.defaultTemplate;
    },

    async confirmSend(event) {
        const form = event.target?.closest ? event.target.closest('form') : null;
        if (!form || this.contactText.trim().length < 5) {
            return;
        }

        const suffix = this.contactTestMode
            ? ' Mode uji aktif: pesan dialihkan ke nomor uji.'
            : '';

        const ok = await this.$store.confirm.ask({
            eyebrow: 'Pesan konfirmasi',
            title: 'Kirim pesan ke pelanggan?',
            message: `Pesan dikirim lewat WhatsApp toko ke ${this.contactCustomerName} (${this.contactPhoneFormatted}).${suffix}`,
            confirmLabel: 'Ya, Kirim',
        });

        if (ok) {
            form.submit();
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();
