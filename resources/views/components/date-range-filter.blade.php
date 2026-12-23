@props([
    'dateFrom' => '',
    'dateTo' => '',
    'fromName' => 'dateFrom',
    'toName' => 'dateTo',
    'ariaLabel' => 'Filter periode tanggal',
    'presetAriaLabel' => 'Pilih periode',
    'standalone' => false,
    'onChange' => 'applyNow()',
])

@php
    $presetOptions = [
        'all' => 'Periode',
        'today' => 'Hari ini',
        'yesterday' => 'Kemarin',
        'last7' => '7 hari terakhir',
        'last30' => '30 hari terakhir',
        'thisMonth' => 'Bulan ini',
        'custom' => 'Pilih tanggal sendiri…',
    ];

    $initialPreset = ($dateFrom === '' && $dateTo === '') ? 'all' : 'custom';
@endphp

<div
    aria-label="{{ $ariaLabel }}"
    class="native-period-filter"
    role="group"
    @if ($standalone)
        x-data="dateRangeFilter({
            dateFrom: @js((string) $dateFrom),
            dateTo: @js((string) $dateTo),
        })"
    @endif
>
    <label class="native-period-preset">
        <x-select
            :aria-label="$presetAriaLabel"
            :options="$presetOptions"
            :value="$initialPreset"
            x-model="periodMode"
            @change="selectPeriod(periodMode)"
        />
    </label>

    <div
        class="native-date-range"
        x-show="periodMode === 'custom'"
    >
        <label class="native-date-field">
            <span>Dari</span>
            <x-date-picker
                aria-label="Tanggal mulai"
                :name="$fromName"
                :value="$dateFrom"
                :max="$dateTo !== '' ? $dateTo : null"
                x-bind:max="dateTo || null"
                x-model="dateFrom"
                @change="{{ $onChange }}"
            />
        </label>
        <label class="native-date-field">
            <span>Sampai</span>
            <x-date-picker
                aria-label="Tanggal akhir"
                :name="$toName"
                :value="$dateTo"
                :min="$dateFrom !== '' ? $dateFrom : null"
                x-bind:min="dateFrom || null"
                x-model="dateTo"
                @change="{{ $onChange }}"
            />
        </label>
        <button
            aria-label="Reset periode tanggal"
            class="native-date-reset"
            title="Reset periode"
            type="button"
            :disabled="!dateFrom && !dateTo"
            @disabled($dateFrom === '' && $dateTo === '')
            @click="resetPeriod()"
        >
            <x-icon name="X" :size="14" />
        </button>
    </div>
</div>
