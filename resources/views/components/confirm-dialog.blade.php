<dialog
    x-data="confirmDialogLayer()"
    x-ref="dialog"
    class="modal-layer"
    :aria-label="$store.confirm.title || 'Konfirmasi'"
    tabindex="-1"
    @keydown.escape.prevent.stop="$store.confirm.settle(false)"
>
    <div class="intake-modal-backdrop" @mousedown.self="$store.confirm.settle(false)">
        <section
            aria-modal="true"
            aria-labelledby="confirm-dialog-title"
            :aria-describedby="$store.confirm.message ? 'confirm-dialog-message' : null"
            class="intake-modal confirm-modal"
            :class="'is-' + ($store.confirm.tone || 'primary')"
            role="alertdialog"
        >
            <header class="intake-modal-header">
                <div>
                    <p class="eyebrow" x-show="$store.confirm.eyebrow" x-text="$store.confirm.eyebrow"></p>
                    <h2 id="confirm-dialog-title" x-text="$store.confirm.title"></h2>
                </div>
                <button
                    aria-label="Tutup konfirmasi"
                    class="intake-modal-close"
                    type="button"
                    @click="$store.confirm.settle(false)"
                >
                    <x-icon name="X" :size="18" />
                </button>
            </header>
            <div class="confirm-modal-body">
                <div
                    class="confirm-modal-message"
                    id="confirm-dialog-message"
                    x-show="$store.confirm.message"
                    x-text="$store.confirm.message"
                ></div>
                <div class="search-inline form-actions confirm-modal-actions">
                    <button
                        class="secondary-button"
                        data-autofocus
                        type="button"
                        @click="$store.confirm.settle(false)"
                        x-text="$store.confirm.cancelLabel || 'Batal'"
                    ></button>
                    <button
                        :class="$store.confirm.tone === 'danger' ? 'danger-button' : 'primary-button'"
                        type="button"
                        @click="$store.confirm.settle(true)"
                        x-text="$store.confirm.confirmLabel || 'Ya, lanjutkan'"
                    ></button>
                </div>
            </div>
        </section>
    </div>
</dialog>
