<?php

namespace Tests\Unit;

use App\Enums\ServiceStatus;
use App\Support\StatusLabel;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class StatusLabelTest extends TestCase
{
    public function test_every_service_status_has_defined_label(): void
    {
        foreach (ServiceStatus::cases() as $status) {
            $this->assertArrayHasKey($status->value, StatusLabel::LABELS);
            $this->assertSame($status->label(), StatusLabel::text($status));
        }
    }

    public function test_menunggu_sparepart_maps_to_menunggu_komponen(): void
    {
        $this->assertSame('Menunggu Komponen', StatusLabel::text('MENUNGGU_SPAREPART'));
        $this->assertSame('Menunggu Komponen', StatusLabel::text(ServiceStatus::MENUNGGU_SPAREPART));
    }

    public function test_non_ticket_statuses_have_expected_labels(): void
    {
        $expected = [
            'DRAFT' => 'Belum Diajukan',
            'SUBMITTED' => 'Menunggu Admin',
            'REVIEWED' => 'Diterima Admin',
            'APPROVED' => 'Disetujui',
            'REJECTED' => 'Ditolak',
            'REVISION_REQUESTED' => 'Perlu Revisi',
            'PENDING' => 'Menunggu',
            'BELUM_BAYAR' => 'Belum Bayar',
            'SEBAGIAN' => 'Sebagian',
            'LUNAS' => 'Lunas',
            'TANPA_BIAYA' => 'Tanpa Biaya',
        ];

        foreach ($expected as $code => $label) {
            $this->assertSame($label, StatusLabel::text($code));
        }
    }

    public function test_status_badge_component_renders_expected_class_and_text(): void
    {
        $html = Blade::render('<x-status-badge status="MENUNGGU_SPAREPART" />');

        $this->assertStringContainsString('class="status-badge status-menunggu_sparepart"', $html);
        $this->assertStringContainsString('Menunggu Komponen', $html);
    }

    public function test_status_badge_component_supports_custom_label_override(): void
    {
        $activeHtml = Blade::render('<x-status-badge status="APPROVED" label="Aktif" />');
        $inactiveHtml = Blade::render('<x-status-badge status="REJECTED" label="Nonaktif" />');

        $this->assertStringContainsString('class="status-badge status-approved"', $activeHtml);
        $this->assertStringContainsString('>Aktif<', $activeHtml);
        $this->assertStringContainsString('class="status-badge status-rejected"', $inactiveHtml);
        $this->assertStringContainsString('>Nonaktif<', $inactiveHtml);
    }
}
