<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UiInteractiveComponentsTest extends TestCase
{
    public function test_select_component_renders_native_select_selected_option_and_aria_trigger(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-select
                name="status"
                aria-label="Filter status"
                :options="['' => 'Semua Status', 'MASUK' => 'Masuk', 'PROSES' => 'Proses']"
                value="PROSES"
                required
            />
        BLADE);

        $this->assertStringContainsString('<select', $html);
        $this->assertStringContainsString('name="status"', $html);
        $this->assertStringContainsString('required', $html);
        $this->assertStringContainsString('aria-label="Filter status"', $html);
        $this->assertMatchesRegularExpression('/<option[^>]*value="PROSES"[^>]*selected[^>]*>\s*Proses\s*<\/option>/', $html);
        $this->assertStringContainsString('class="custom-select"', $html);
        $this->assertStringContainsString('class="custom-select-trigger"', $html);
        $this->assertStringContainsString('aria-haspopup="listbox"', $html);
        $this->assertStringContainsString('aria-expanded="false"', $html);
        $this->assertStringContainsString('-listbox"', $html);
        $this->assertStringContainsString('>Proses</span>', $html);
    }

    public function test_select_component_cleans_placeholder_and_supports_disabled_and_invalid_states(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-select
                name="device[device_type]"
                aria-label="Jenis perangkat"
                :options="[
                    ['value' => '', 'label' => '-- Pilih Jenis --', 'disabled' => false],
                    ['value' => 'Laptop', 'label' => 'Laptop', 'disabled' => false],
                    ['value' => 'Server', 'label' => 'Server', 'disabled' => true],
                ]"
                value=""
                :disabled="true"
                :invalid="true"
                :autofocus="true"
                x-model="deviceType"
            />
        BLADE);

        $this->assertStringContainsString('custom-select has-error', $html);
        $this->assertStringContainsString('custom-select-trigger is-placeholder', $html);
        $this->assertStringContainsString('>Pilih Jenis</span>', $html);
        $this->assertStringContainsString('-- Pilih Jenis --</option>', $html);
        $this->assertMatchesRegularExpression('/<option[^>]*value="Server"[^>]*disabled[^>]*>\s*Server\s*<\/option>/', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('data-autofocus', $html);
        $this->assertStringContainsString('x-model="deviceType"', $html);
        $this->assertStringContainsString('x-effect="void (deviceType); $nextTick(() => csSyncFromNative())"', $html);
    }

    public function test_date_picker_component_renders_native_date_input_indonesian_label_and_aria(): void
    {
        $filledHtml = Blade::render(<<<'BLADE'
            <x-date-picker
                name="service[estimated_completion]"
                aria-label="Estimasi selesai"
                value="2026-12-23"
                min="2026-12-01"
                max="2026-12-31"
            />
        BLADE);

        $this->assertStringContainsString('type="date"', $filledHtml);
        $this->assertStringContainsString('name="service[estimated_completion]"', $filledHtml);
        $this->assertStringContainsString('value="2026-12-23"', $filledHtml);
        $this->assertStringContainsString('min="2026-12-01"', $filledHtml);
        $this->assertStringContainsString('max="2026-12-31"', $filledHtml);
        $this->assertStringContainsString('aria-haspopup="dialog"', $filledHtml);
        $this->assertStringContainsString('aria-expanded="false"', $filledHtml);
        $this->assertStringContainsString('23 Desember 2026', $filledHtml);

        $emptyHtml = Blade::render(<<<'BLADE'
            <x-date-picker name="dateFrom" aria-label="Tanggal mulai" value="" :invalid="true" />
        BLADE);

        $this->assertStringContainsString('custom-date-picker has-error', $emptyHtml);
        $this->assertStringContainsString('custom-date-trigger is-placeholder', $emptyHtml);
        $this->assertStringContainsString('Pilih tanggal', $emptyHtml);
    }

    public function test_date_range_filter_renders_presets_and_native_date_inputs(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-date-range-filter date-from="2026-12-01" date-to="2026-12-23" :standalone="true" />
        BLADE);

        $this->assertStringContainsString('role="group"', $html);
        $this->assertStringContainsString('Hari ini', $html);
        $this->assertStringContainsString('Kemarin', $html);
        $this->assertStringContainsString('7 hari terakhir', $html);
        $this->assertStringContainsString('30 hari terakhir', $html);
        $this->assertStringContainsString('Bulan ini', $html);
        $this->assertStringContainsString('Pilih tanggal sendiri…', $html);
        $this->assertStringContainsString('name="dateFrom"', $html);
        $this->assertStringContainsString('name="dateTo"', $html);
        $this->assertStringContainsString('01 Desember 2026', $html);
        $this->assertStringContainsString('23 Desember 2026', $html);
    }

    public function test_anchor_bubble_and_filter_skeleton_table_render_expected_structure(): void
    {
        $bubbleHtml = Blade::render(<<<'BLADE'
            <x-anchor-bubble
                id="approval-modal"
                name="approval-modal"
                title="Approval Pelanggan"
                eyebrow="SRV-2026-0001"
                tone="brand"
                pill-icon="ClipboardCheck"
                pill-label="Approval"
                :open="true"
            >
                <p>Isi panel</p>
            </x-anchor-bubble>
        BLADE);

        $this->assertStringContainsString('id="approval-modal"', $bubbleHtml);
        $this->assertStringContainsString('data-nojs-open="true"', $bubbleHtml);
        $this->assertStringContainsString('anchor-bubble-head is-brand', $bubbleHtml);
        $this->assertStringContainsString('data-morph-static=""', $bubbleHtml);
        $this->assertStringContainsString('role="dialog"', $bubbleHtml);
        $this->assertStringContainsString('Isi panel', $bubbleHtml);

        $tableHtml = Blade::render(<<<'BLADE'
            <x-data-table :columns="['Kode', 'Status']" :filter-skeleton="true" :skeleton-rows="3">
                <tr><td>SRV-1</td><td>Masuk</td></tr>
            </x-data-table>
        BLADE);

        $this->assertStringContainsString('x-data="filterableTable()"', $tableHtml);
        $this->assertStringContainsString('skeleton-row', $tableHtml);
        $this->assertStringContainsString('SRV-1', $tableHtml);
    }
}
