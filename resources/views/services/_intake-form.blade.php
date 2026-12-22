@php
    $isModal = ($presentation ?? 'page') === 'modal';
    $formClass = $isModal ? 'intake-shell intake-modal-form' : 'intake-shell panel';
    $idPrefix = $idPrefix ?? ($isModal ? 'intake-modal-photo' : 'intake-photo');

    $customerPhoneValue = (string) old('customer.phone', '');
    $customerNameValue = (string) old('customer.name', '');
    $customerAddressValue = (string) old('customer.address', '');

    $deviceTypeValue = (string) old('device.device_type', '');
    $brandValue = (string) old('device.brand', '');
    $modelValue = (string) old('device.model', '');
    $serialNumberValue = (string) old('device.serial_number', '');
    $warrantyValue = (string) old('device.notes', '');

    $accessoriesValue = (string) old('service.accessories', '');
    $complaintValue = (string) old('service.complaint', '');
    $serviceTypeValue = (string) old('service.service_type', '');
    $isClaimInitial = $serviceTypeValue === $claimServiceType;
    $technicianIdValue = $isClaimInitial ? '' : (string) old('service.technician_id', '');
    $estimatedCompletionValue = (string) old('service.estimated_completion', '');

    $photoError = $errors->first('photos') ?: $errors->first('photos.*');

    $initialErrors = array_filter([
        'customerPhone' => $errors->first('customer.phone'),
        'customerName' => $errors->first('customer.name'),
        'deviceType' => $errors->first('device.device_type'),
        'brand' => $errors->first('device.brand'),
        'model' => $errors->first('device.model'),
        'serialNumber' => $errors->first('device.serial_number'),
        'warranty' => $errors->first('device.notes'),
        'accessories' => $errors->first('service.accessories'),
        'complaint' => $errors->first('service.complaint'),
        'photos' => $photoError,
        'serviceType' => $errors->first('service.service_type'),
        'technicianId' => $errors->first('service.technician_id'),
        'estimatedCompletion' => $errors->first('service.estimated_completion'),
    ], fn (string $message): bool => $message !== '');

    $submitError = $errors->first('service.dp_amount')
        ?: $errors->first('service.dp_method')
        ?: (string) session('error', '');
@endphp

<form
    class="{{ $formClass }}"
    method="POST"
    action="{{ route('services.store') }}"
    enctype="multipart/form-data"
    novalidate
    x-data="intakeForm({
        claimServiceType: @js($claimServiceType),
        customerPhone: @js($customerPhoneValue),
        customerName: @js($customerNameValue),
        customerAddress: @js($customerAddressValue),
        deviceType: @js($deviceTypeValue),
        brand: @js($brandValue),
        model: @js($modelValue),
        serialNumber: @js($serialNumberValue),
        warranty: @js($warrantyValue),
        accessories: @js($accessoriesValue),
        complaint: @js($complaintValue),
        serviceType: @js($serviceTypeValue),
        technicianId: @js($technicianIdValue),
        estimatedCompletion: @js($estimatedCompletionValue),
        initialErrors: @js($initialErrors),
        initialSubmitError: @js($submitError),
    })"
    @submit="handleSubmit($event)"
>
    @csrf

    <div class="intake-section">
        <h3><span class="section-dot"></span>Informasi Pelanggan</h3>
        <div class="form-grid intake-grid intake-grid-two">
            <label>Nomor Telepon Pelanggan *
                <input
                    name="customer[phone]"
                    type="text"
                    placeholder="e.g., 081234567890"
                    value="{{ $customerPhoneValue }}"
                    x-model="customerPhone"
                    @input="clearFieldError('customerPhone')"
                    aria-invalid="{{ $errors->has('customer.phone') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.customerPhone)"
                    autocomplete="tel"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('customer.phone')) x-cloak @endif
                    x-show="Boolean(fieldErrors.customerPhone)"
                    x-text="fieldErrors.customerPhone"
                >{{ $errors->first('customer.phone') }}</span>
            </label>

            <label>Nama Pelanggan *
                <input
                    name="customer[name]"
                    type="text"
                    placeholder="Masukkan nama pelanggan"
                    value="{{ $customerNameValue }}"
                    x-model="customerName"
                    @input="clearFieldError('customerName')"
                    aria-invalid="{{ $errors->has('customer.name') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.customerName)"
                    autocomplete="name"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('customer.name')) x-cloak @endif
                    x-show="Boolean(fieldErrors.customerName)"
                    x-text="fieldErrors.customerName"
                >{{ $errors->first('customer.name') }}</span>
            </label>

            <label class="span-full">Alamat Pelanggan optional
                <textarea
                    name="customer[address]"
                    placeholder="Masukkan alamat pelanggan"
                    x-model="customerAddress"
                >{{ $customerAddressValue }}</textarea>
            </label>
        </div>
    </div>

    <div class="intake-section">
        <h3><span class="section-dot"></span>Informasi Perangkat</h3>
        <div class="form-grid intake-grid intake-device-grid">
            <label>Jenis Perangkat *
                <select
                    name="device[device_type]"
                    aria-label="Jenis perangkat"
                    x-model="deviceType"
                    @change="clearFieldError('deviceType')"
                    aria-invalid="{{ $errors->has('device.device_type') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.deviceType)"
                >
                    <option value="">-- Pilih Jenis --</option>
                    @foreach ($deviceTypes as $type)
                        <option value="{{ $type }}" @selected($deviceTypeValue === $type)>{{ $type }}</option>
                    @endforeach
                </select>
                <span
                    class="field-error"
                    @if (! $errors->has('device.device_type')) x-cloak @endif
                    x-show="Boolean(fieldErrors.deviceType)"
                    x-text="fieldErrors.deviceType"
                >{{ $errors->first('device.device_type') }}</span>
            </label>

            <label>Merk Perangkat *
                <input
                    name="device[brand]"
                    type="text"
                    placeholder="e.g., Asus, HP, Dell"
                    value="{{ $brandValue }}"
                    x-model="brand"
                    @input="clearFieldError('brand')"
                    aria-invalid="{{ $errors->has('device.brand') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.brand)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('device.brand')) x-cloak @endif
                    x-show="Boolean(fieldErrors.brand)"
                    x-text="fieldErrors.brand"
                >{{ $errors->first('device.brand') }}</span>
            </label>

            <label>Model Perangkat *
                <input
                    name="device[model]"
                    type="text"
                    placeholder="e.g., ROG Strix, Pavilion"
                    value="{{ $modelValue }}"
                    x-model="model"
                    @input="clearFieldError('model')"
                    aria-invalid="{{ $errors->has('device.model') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.model)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('device.model')) x-cloak @endif
                    x-show="Boolean(fieldErrors.model)"
                    x-text="fieldErrors.model"
                >{{ $errors->first('device.model') }}</span>
            </label>

            <label>Serial Number *
                <input
                    name="device[serial_number]"
                    type="text"
                    placeholder="e.g., SN1234567890"
                    value="{{ $serialNumberValue }}"
                    x-model="serialNumber"
                    @input="clearFieldError('serialNumber')"
                    aria-invalid="{{ $errors->has('device.serial_number') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.serialNumber)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('device.serial_number')) x-cloak @endif
                    x-show="Boolean(fieldErrors.serialNumber)"
                    x-text="fieldErrors.serialNumber"
                >{{ $errors->first('device.serial_number') }}</span>
            </label>

            <label>Masa Garansi *
                <input
                    name="device[notes]"
                    type="text"
                    placeholder="e.g., 1 tahun, expired, tidak ada"
                    value="{{ $warrantyValue }}"
                    x-model="warranty"
                    @input="clearFieldError('warranty')"
                    aria-invalid="{{ $errors->has('device.notes') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.warranty)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('device.notes')) x-cloak @endif
                    x-show="Boolean(fieldErrors.warranty)"
                    x-text="fieldErrors.warranty"
                >{{ $errors->first('device.notes') }}</span>
            </label>

            <label>Kelengkapan *
                <input
                    name="service[accessories]"
                    type="text"
                    placeholder="e.g., charger, tas, mouse, dll"
                    value="{{ $accessoriesValue }}"
                    x-model="accessories"
                    @input="clearFieldError('accessories')"
                    aria-invalid="{{ $errors->has('service.accessories') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.accessories)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('service.accessories')) x-cloak @endif
                    x-show="Boolean(fieldErrors.accessories)"
                    x-text="fieldErrors.accessories"
                >{{ $errors->first('service.accessories') }}</span>
            </label>

            <label class="span-full intake-problem-field">Deskripsi Masalah *
                <textarea
                    name="service[complaint]"
                    placeholder="Jelaskan masalah secara detail..."
                    x-model="complaint"
                    @input="clearFieldError('complaint')"
                    aria-invalid="{{ $errors->has('service.complaint') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.complaint)"
                >{{ $complaintValue }}</textarea>
                <span
                    class="field-error"
                    @if (! $errors->has('service.complaint')) x-cloak @endif
                    x-show="Boolean(fieldErrors.complaint)"
                    x-text="fieldErrors.complaint"
                >{{ $errors->first('service.complaint') }}</span>
            </label>

            <div
                class="span-full intake-photo-field {{ $photoError !== '' ? 'has-error' : '' }}"
                :class="{ 'has-error': Boolean(fieldErrors.photos) }"
            >
                <span class="intake-field-label">Foto Kondisi Awal *</span>

                <div class="photo-uploader">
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
                                <strong>Pilih foto</strong>
                                <small>Klik untuk memilih dari kamera, galeri, atau file</small>
                            </span>
                            <span class="photo-upload-count" x-text="`${photos.length}/5`">0/5</span>
                        </label>
                        <input
                            x-ref="photoInput"
                            id="{{ $idPrefix }}-picker"
                            name="photos[]"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            class="visually-hidden-file"
                            @change="handlePhotoInput($event)"
                        >
                    </div>

                    <div class="photo-uploader-meta">
                        <span>Gunakan JPG, PNG, atau WebP maksimal 5 MB per foto.</span>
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
                                <img :src="item.url" :alt="`Preview Pilih foto ${index + 1}`">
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

                <span
                    class="field-error"
                    @if ($photoError === '') x-cloak @endif
                    x-show="Boolean(fieldErrors.photos)"
                    x-text="fieldErrors.photos"
                >{{ $photoError }}</span>
            </div>
        </div>
    </div>

    <div class="intake-section">
        <h3><span class="section-dot"></span>Detail Servis</h3>
        <div class="form-grid intake-grid intake-service-grid">
            <label>Jenis Servis *
                <select
                    name="service[service_type]"
                    aria-label="Jenis servis"
                    x-model="serviceType"
                    @change="onServiceTypeChange()"
                    aria-invalid="{{ $errors->has('service.service_type') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.serviceType)"
                >
                    <option value="">-- Pilih Jenis Servis --</option>
                    @foreach ($serviceTypes as $type)
                        <option value="{{ $type }}" @selected($serviceTypeValue === $type)>{{ $type }}</option>
                    @endforeach
                </select>
                <span
                    class="field-error"
                    @if (! $errors->has('service.service_type')) x-cloak @endif
                    x-show="Boolean(fieldErrors.serviceType)"
                    x-text="fieldErrors.serviceType"
                >{{ $errors->first('service.service_type') }}</span>
            </label>

            <label>
                <span>
                    Tugaskan ke Teknisi
                    <span @if ($isClaimInitial) x-cloak @endif x-show="!isClaim">optional</span>
                </span>
                <select
                    name="service[technician_id]"
                    aria-label="Teknisi"
                    x-model="technicianId"
                    :disabled="isClaim"
                    @disabled($isClaimInitial)
                    @change="clearFieldError('technicianId')"
                    aria-invalid="{{ $errors->has('service.technician_id') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.technicianId)"
                >
                    <option value="" x-text="isClaim ? 'Claim Garansi' : '-- Belum Ditugaskan --'">
                        {{ $isClaimInitial ? 'Claim Garansi' : '-- Belum Ditugaskan --' }}
                    </option>
                    @foreach ($technicians as $technician)
                        <option
                            value="{{ $technician->id }}"
                            @selected($technicianIdValue === (string) $technician->id)
                        >{{ $technician->name }}</option>
                    @endforeach
                </select>
                <span
                    class="field-hint"
                    @if (! $isClaimInitial) x-cloak @endif
                    x-show="isClaim"
                >Dikerjakan service center resmi</span>
                <span
                    class="field-error"
                    @if (! $errors->has('service.technician_id')) x-cloak @endif
                    x-show="Boolean(fieldErrors.technicianId)"
                    x-text="fieldErrors.technicianId"
                >{{ $errors->first('service.technician_id') }}</span>
            </label>

            <label>Estimasi Selesai optional
                <input
                    name="service[estimated_completion]"
                    type="date"
                    aria-label="Estimasi selesai"
                    value="{{ $estimatedCompletionValue }}"
                    x-model="estimatedCompletion"
                    @input="clearFieldError('estimatedCompletion')"
                    aria-invalid="{{ $errors->has('service.estimated_completion') ? 'true' : 'false' }}"
                    :aria-invalid="Boolean(fieldErrors.estimatedCompletion)"
                >
                <span
                    class="field-error"
                    @if (! $errors->has('service.estimated_completion')) x-cloak @endif
                    x-show="Boolean(fieldErrors.estimatedCompletion)"
                    x-text="fieldErrors.estimatedCompletion"
                >{{ $errors->first('service.estimated_completion') }}</span>
            </label>
        </div>
    </div>

    <div class="intake-footer">
        <span
            class="form-submit-error"
            role="alert"
            @if ($submitError === '') x-cloak @endif
            x-show="submitError !== ''"
            x-text="submitError"
        >{{ $submitError }}</span>
        <span @if ($submitError !== '') x-cloak @endif x-show="submitError === ''">* Kolom wajib diisi</span>

        <div class="search-inline form-actions">
            @if ($isModal)
                <button class="secondary-button" type="button" :disabled="saving" @click="$dispatch('intake-cancel')">
                    Batal
                </button>
            @else
                <a class="secondary-button" href="{{ route('services.index') }}">Batal</a>
            @endif
            <button class="primary-button" type="submit" :disabled="saving">
                <x-icon name="Plus" :size="16" x-show="!saving" />
                <span x-text="saving ? 'Membuat...' : 'Buat Tiket'">Buat Tiket</span>
            </button>
        </div>
    </div>
</form>
