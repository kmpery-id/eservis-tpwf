@props([
    'idPrefix' => 'photo-upload',
    'name' => 'photos[]',
    'label' => 'Pilih foto',
    'metaText' => 'JPG, PNG, WebP · maksimal 5 MB per foto',
    'maxFiles' => 5,
])

<div
    class="photo-uploader"
    x-data="photoUploader({ maxFiles: @js((int) $maxFiles) })"
    @reset-photo-uploader.window="if (! $event.detail || $event.detail === @js($idPrefix)) clearPhotos()"
    {{ $attributes }}
>
    <div
        class="photo-upload-compact"
        @dragover.prevent
        @drop.prevent="handleDrop($event)"
    >
        <label class="photo-upload-trigger" for="{{ $idPrefix }}-picker">
            <span class="photo-upload-trigger-icon">
                <x-icon name="ImagePlus" :size="18" />
            </span>
            <span class="photo-upload-trigger-copy">
                <strong>{{ $label }}</strong>
                <small>Klik untuk memilih dari kamera, galeri, atau file</small>
            </span>
            <span class="photo-upload-count" x-text="`${photos.length}/${maxFiles}`">0/{{ (int) $maxFiles }}</span>
        </label>
        <input
            x-ref="photoInput"
            id="{{ $idPrefix }}-picker"
            name="{{ $name }}"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            multiple
            class="visually-hidden-file"
            @change="handleInput($event)"
        >
    </div>

    <div class="photo-uploader-meta">
        <span>{{ $metaText }}</span>
    </div>

    <p
        class="photo-uploader-message"
        x-cloak
        x-show="photoMessage !== ''"
        x-text="photoMessage"
    ></p>

    <div
        class="photo-preview-grid photo-preview-grid-compact"
        x-cloak
        x-show="photos.length > 0"
    >
        <template x-for="(item, index) in photos" :key="item.key">
            <figure class="photo-preview-card">
                <img :src="item.url" :alt="`Preview ${@js($label)} ${index + 1}`">
                <figcaption x-text="item.file.name"></figcaption>
                <button
                    type="button"
                    :aria-label="`Hapus ${item.file.name}`"
                    @click="removePhoto(item.key)"
                >
                    <x-icon name="X" :size="14" />
                </button>
            </figure>
        </template>
    </div>
</div>
