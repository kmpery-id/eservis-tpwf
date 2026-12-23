<?php

namespace App\Services\WhatsApp;

use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\PaymentType;
use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Models\Diagnosis;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\WaOutboxMessage;
use App\Services\FinancialSummary;
use App\Support\Format;
use Carbon\Carbon;
use DateTimeInterface;
use Throwable;

class WaTemplates
{
    private const string TIME_ZONE = 'Asia/Makassar';

    /** @var array<int, string> */
    private const array SHORT_MONTHS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /** @var array<int, string> */
    private const array FULL_MONTHS = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /** @var array<string, string> */
    private const array METHOD_LABELS = [
        'CASH' => 'Tunai',
        'TRANSFER' => 'Transfer',
        'QRIS' => 'QRIS',
    ];

    /**
     * @return array{name: string, phone: string, email: string, website: string, address: string, hours: string, mapsUrl: string, warranty: string}
     */
    public function profileFromConfig(): array
    {
        return [
            'name' => (string) config('business.name', 'E-Service TPWF'),
            'phone' => (string) config('business.phone', ''),
            'email' => (string) config('business.email', ''),
            'website' => (string) config('business.website', ''),
            'address' => (string) config('business.address', ''),
            'hours' => (string) (config('business.hours') ?? config('whatsapp.profile.hours', '')),
            'mapsUrl' => (string) (config('business.maps_url') ?? config('business.mapsUrl') ?? config('whatsapp.profile.maps_url', '')),
            'warranty' => (string) (config('business.warranty') ?? config('whatsapp.profile.warranty', '')),
        ];
    }

    public static function rupiah(int|float $amount): string
    {
        $rounded = max(0, (int) round($amount));

        return 'Rp'.number_format($rounded, 0, ',', '.');
    }

    public static function dateTimeText(DateTimeInterface|string $value): string
    {
        try {
            $carbon = $value instanceof DateTimeInterface
                ? Carbon::instance($value)->timezone(self::TIME_ZONE)
                : Carbon::parse($value)->timezone(self::TIME_ZONE);
        } catch (Throwable) {
            return (string) $value;
        }

        $month = self::SHORT_MONTHS[$carbon->month] ?? $carbon->format('M');

        return "{$carbon->day} {$month} {$carbon->year}, ".$carbon->format('H.i');
    }

    public static function dateText(DateTimeInterface|string $value): string
    {
        try {
            if ($value instanceof DateTimeInterface) {
                $carbon = Carbon::instance($value)->timezone(self::TIME_ZONE);
            } else {
                $trimmed = trim($value);
                if (strlen($trimmed) <= 10 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
                    $carbon = Carbon::createFromFormat('!Y-m-d', $trimmed, self::TIME_ZONE);
                    if ($carbon === false) {
                        return $value;
                    }
                } else {
                    $carbon = Carbon::parse($trimmed)->timezone(self::TIME_ZONE);
                }
            }
        } catch (Throwable) {
            return (string) $value;
        }

        $month = self::FULL_MONTHS[$carbon->month] ?? $carbon->format('F');

        return "{$carbon->day} {$month} {$carbon->year}";
    }

    public static function formatPhone(?string $digits): string
    {
        if ($digits === null || trim($digits) === '') {
            return '-';
        }

        $clean = preg_replace('/\D+/', '', $digits) ?? '';
        if ($clean === '') {
            return '-';
        }

        if (! str_starts_with($clean, '62')) {
            return $clean;
        }

        $rest = substr($clean, 2);
        $formatted = '+62 '.substr($rest, 0, 3).'-'.substr($rest, 3, 4).'-'.substr($rest, 7);

        return rtrim($formatted, '-');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $profile
     */
    public function renderTicketMessage(WaEventType $event, array $data, ?array $profile = null): string
    {
        $resolvedProfile = $this->normalizeProfile($profile);
        $hours = $this->present($resolvedProfile['hours'] ?? null);
        $customerName = (string) ($data['customerName'] ?? '');
        $device = (string) ($data['device'] ?? '');
        $serviceCode = (string) ($data['serviceCode'] ?? '');
        $trackingUrl = (string) ($data['trackingUrl'] ?? '');

        if ($event === WaEventType::INTAKE) {
            $complaint = $this->present(isset($data['complaint']) ? (string) $data['complaint'] : null);
            $accessories = $this->present(isset($data['accessories']) ? (string) $data['accessories'] : null);
            $dpAmount = (int) ($data['dpAmount'] ?? 0);
            $dpMethodRaw = isset($data['dpMethod']) && is_string($data['dpMethod']) ? $data['dpMethod'] : '';
            $dpMethodLabel = $dpMethodRaw !== '' ? (self::METHOD_LABELS[$dpMethodRaw] ?? $dpMethodRaw) : '';
            $estimatedCompletion = $this->present(isset($data['estimatedCompletion']) ? (string) $data['estimatedCompletion'] : null);

            return $this->lines(
                "Halo {$customerName},",
                '',
                "Perangkat {$device} sudah kami terima dengan kode servis *{$serviceCode}*.",
                $complaint !== '' ? "Keluhan: {$complaint}" : null,
                $accessories !== '' ? "Kelengkapan: {$accessories}" : null,
                $dpAmount > 0 ? 'DP: '.self::rupiah($dpAmount).($dpMethodLabel !== '' ? " ({$dpMethodLabel})" : '') : null,
                $estimatedCompletion !== '' ? 'Estimasi selesai: '.self::dateText($estimatedCompletion) : null,
                '',
                'Pantau status servis Anda melalui:',
                $trackingUrl,
                '',
                ...$this->businessFooter($resolvedProfile),
            );
        }

        if ($event === WaEventType::READY_FOR_PICKUP) {
            $serviceCost = (int) ($data['serviceCost'] ?? 0);
            $hasCost = $serviceCost > 0;
            $paid = (int) ($data['paid'] ?? 0);
            $remaining = (int) ($data['remaining'] ?? 0);
            $address = $this->present($resolvedProfile['address'] ?? null);
            $mapsUrl = $this->present($resolvedProfile['mapsUrl'] ?? null);
            $phone = $this->present($resolvedProfile['phone'] ?? null);

            return $this->lines(
                "Halo {$customerName},",
                '',
                "Perangkat {$device} ({$serviceCode}) sudah *SIAP DIAMBIL* ✅",
                '',
                $hasCost ? 'Total jasa: '.self::rupiah($serviceCost) : null,
                $hasCost ? 'Sudah dibayar: '.self::rupiah($paid) : null,
                $hasCost ? ($remaining > 0
                    ? 'Sisa tagihan: '.self::rupiah($remaining).' (dilunasi saat pengambilan)'
                    : 'Status pembayaran: *LUNAS*') : null,
                $hasCost ? '' : null,
                $address !== '' ? "Ambil di: {$address}" : null,
                $mapsUrl !== '' ? "Lokasi: {$mapsUrl}" : null,
                $hours !== '' ? "Jam operasional: {$hours}" : null,
                'Mohon tunjukkan kode servis saat pengambilan.',
                '',
                "Tracking: {$trackingUrl}",
                '',
                $resolvedProfile['name'],
                $phone !== '' ? "Telp/WA: {$phone}" : null,
            );
        }

        $occurredAt = (string) ($data['occurredAt'] ?? now()->toIso8601String());
        $warranty = $this->present($resolvedProfile['warranty'] ?? null);

        return $this->lines(
            "Halo {$customerName},",
            '',
            "Terima kasih sudah mempercayakan servis {$device} ({$serviceCode}) kepada {$resolvedProfile['name']}. Perangkat sudah diambil pada ".self::dateTimeText($occurredAt).'. 🙏',
            '',
            $warranty !== '' ? "Garansi servis: {$warranty}" : null,
            $warranty !== '' ? '' : null,
            'Kami ingin terus memperbaiki layanan. Mohon luangkan 1 menit untuk memberi ulasan (bintang + penilaian pelayanan admin) melalui link berikut:',
            $trackingUrl,
            '',
            'Ulasan Anda sangat membantu kami. Terima kasih!',
            '',
            $resolvedProfile['name'],
        );
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    public function renderTestMessage(?array $profile = null, ?DateTimeInterface $now = null): string
    {
        $resolvedProfile = $this->normalizeProfile($profile);
        $timestamp = $now ?? now();

        return $this->lines(
            "Pesan uji dari {$resolvedProfile['name']} ✅",
            '',
            'Koneksi WhatsApp otomatis E-Service berhasil. Pesan ini dikirim dari halaman Pengaturan.',
            'Waktu: '.self::dateTimeText($timestamp),
        );
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    public function renderOutboxText(WaOutboxMessage $row, ?array $profile = null, ?DateTimeInterface $now = null): string
    {
        if ($row->event_type === WaEventType::TEST) {
            return $this->renderTestMessage($profile, $now);
        }

        $payload = json_decode($row->payload_json, true);
        if (! is_array($payload)) {
            throw new \RuntimeException('Payload JSON tidak valid.');
        }

        if ($row->event_type === WaEventType::CONTACT) {
            return (string) ($payload['text'] ?? '');
        }

        return $this->renderTicketMessage($row->event_type, $payload, $profile);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function buildSnapshot(Service $service, WaEventType $event, array $overrides = []): array
    {
        $service->loadMissing(['customer', 'device', 'payments', 'items']);

        $deviceParts = array_filter([
            trim((string) ($service->device?->device_type ?? '')),
            trim((string) ($service->device?->brand ?? '')),
            trim((string) ($service->device?->model ?? '')),
        ], static fn (string $part): bool => $part !== '');

        $base = [
            'customerName' => (string) ($service->customer?->name ?? ''),
            'serviceCode' => $service->service_code,
            'device' => implode(' ', $deviceParts),
            'occurredAt' => now()->toIso8601String(),
            'trackingUrl' => $this->trackingUrl($service),
        ];

        if ($event === WaEventType::INTAKE) {
            /** @var Payment|null $dp */
            $dp = $service->payments->first(
                static fn (Payment $payment): bool => $payment->payment_type === PaymentType::DP,
            );

            $snapshot = array_merge($base, [
                'complaint' => $service->complaint,
                'accessories' => $service->accessories ?: null,
                'dpAmount' => $dp !== null ? (int) $dp->amount : 0,
                'dpMethod' => $dp !== null ? $dp->payment_method->value : null,
                'estimatedCompletion' => $service->estimated_completion ?: null,
                'occurredAt' => ($service->received_at ?? $service->created_at ?? now())->toIso8601String(),
            ]);

            return array_merge($snapshot, $overrides);
        }

        if ($event === WaEventType::READY_FOR_PICKUP) {
            $summary = FinancialSummary::forService($service);

            return array_merge($base, [
                'serviceCost' => $summary->serviceCost,
                'paid' => $summary->paid,
                'remaining' => $summary->remaining,
            ], $overrides);
        }

        if ($service->picked_up_at !== null) {
            $base['occurredAt'] = $service->picked_up_at->toIso8601String();
        }

        return array_merge($base, $overrides);
    }

    /**
     * Teks pesan konfirmasi pelanggan sesuai status tiket — paritas 1:1 `buildCustomerWhatsappMessage` di `_ref/server.ts`.
     */
    public function buildCustomerContactMessage(Service $service): string
    {
        $service->loadMissing(['customer', 'device', 'diagnoses', 'items']);

        $customerName = (string) ($service->customer?->name ?? '');
        $device = trim(sprintf(
            '%s %s %s',
            (string) ($service->device?->device_type ?? ''),
            (string) ($service->device?->brand ?? ''),
            (string) ($service->device?->model ?? ''),
        ));
        $publicLink = $this->trackingUrl($service);

        if (in_array($service->status, [ServiceStatus::MASUK, ServiceStatus::DICEK], true)) {
            $statusLabel = $service->status === ServiceStatus::MASUK ? 'Masuk' : 'Sedang diperiksa';

            return implode("\n", [
                "Halo {$customerName},",
                '',
                "Perangkat {$device} dengan kode service {$service->service_code} sudah kami terima.",
                "Keluhan: {$service->complaint}",
                "Status saat ini: {$statusLabel}.",
                '',
                "Tracking: {$publicLink}",
            ]);
        }

        if ($service->status === ServiceStatus::SELESAI) {
            return implode("\n", [
                "Halo {$customerName},",
                '',
                "Service perangkat {$device} dengan kode {$service->service_code} sudah selesai dikerjakan.",
                'Saat ini perangkat sedang disiapkan oleh Admin Service untuk proses pengambilan.',
                "Silakan cek status melalui: {$publicLink}",
                '',
                'Kami akan menginformasikan kembali saat perangkat sudah siap diambil.',
                'Terima kasih.',
            ]);
        }

        if ($service->status === ServiceStatus::MENUNGGU_DIAMBIL) {
            return implode("\n", [
                "Halo {$customerName},",
                '',
                "Perangkat {$device} dengan kode service {$service->service_code} sudah siap diambil.",
                'Silakan datang sesuai jam operasional atau arahan Admin Service.',
                "Tracking: {$publicLink}",
                '',
                'Terima kasih.',
            ]);
        }

        if ($service->status === ServiceStatus::DIAMBIL) {
            return implode("\n", [
                "Halo {$customerName},",
                '',
                "Perangkat {$device} dengan kode service {$service->service_code} sudah diserahkan kepada pelanggan.",
                "Riwayat status dapat dicek melalui: {$publicLink}",
                '',
                'Terima kasih sudah menggunakan layanan kami.',
            ]);
        }

        if ($service->status === ServiceStatus::CLAIM_GARANSI) {
            return implode("\n", [
                "Halo {$customerName},",
                '',
                "Tiket service {$service->service_code} untuk perangkat {$device} dialihkan ke proses claim garansi produk.",
                'Admin Service akan menginformasikan tindak lanjut sesuai ketentuan garansi.',
                "Tracking: {$publicLink}",
                '',
                'Terima kasih.',
            ]);
        }

        $diagnoses = $service->diagnoses->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();
        $items = $service->items->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();

        $components = $items->filter(
            static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT,
        )->values();

        $serviceFees = $items->filter(
            static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE
                && $item->approval_status !== ApprovalStatus::REJECTED,
        )->values();

        $serviceCost = (int) $serviceFees->sum(static fn (ServiceItem $item): int => (int) ($item->subtotal ?? 0));

        $diagnosisLines = $diagnoses->isNotEmpty()
            ? $diagnoses->map(static fn (Diagnosis $row): string => "- {$row->diagnosis}")->all()
            : ['- Belum ada diagnosis.'];

        $recommendationLines = $diagnoses->isNotEmpty()
            ? $diagnoses->map(static function (Diagnosis $row): string {
                $text = $row->recommended_action ?: ($row->damage_found ?: ($row->technician_note ?: $row->diagnosis));

                return "- {$text}";
            })->all()
            : ['- Belum ada rekomendasi.'];

        $componentLines = $components->isNotEmpty()
            ? $components->map(static function (ServiceItem $item): string {
                $desc = $item->description ? " ({$item->description})" : '';

                return "- {$item->item_name} x{$item->qty}{$desc}";
            })->all()
            : ['- Tidak ada komponen tercatat.'];

        $serviceFeeLines = $serviceFees->isNotEmpty()
            ? $serviceFees->map(static function (ServiceItem $item): string {
                return "- {$item->item_name} x{$item->qty}: ".Format::rupiah((int) ($item->subtotal ?? 0));
            })->all()
            : ['- Belum ada biaya jasa.'];

        return implode("\n", [
            "Halo {$customerName},",
            '',
            "Hasil pemeriksaan perangkat dengan kode {$service->service_code}:",
            '',
            'Diagnosis:',
            ...$diagnosisLines,
            '',
            'Rekomendasi tindakan:',
            ...$recommendationLines,
            '',
            'Kebutuhan/penggantian komponen:',
            ...$componentLines,
            '',
            'Estimasi biaya jasa/service:',
            ...$serviceFeeLines,
            'Total biaya jasa/service: '.Format::rupiah($serviceCost),
            '',
            'Mohon konfirmasi apakah Bapak/Ibu menyetujui diagnosis, tindakan, kebutuhan komponen, dan estimasi biaya jasa tersebut.',
            'Catatan: harga/transaksi komponen dilakukan terpisah jika diperlukan dan tidak masuk perhitungan biaya service di sistem ini.',
            '',
            "Tracking: {$publicLink}",
        ]);
    }

    public function trackingUrl(Service $service): string
    {
        return route('tracking.show', [
            'serviceCode' => $service->service_code,
            'token' => $service->public_token,
        ]);
    }

    public function waMeUrl(string $normalizedPhone, string $text): string
    {
        return 'https://wa.me/'.$normalizedPhone.'?text='.rawurlencode($text);
    }

    /**
     * @param  array<string, mixed>|null  $profile
     * @return array{name: string, phone: string, email: string, website: string, address: string, hours: string, mapsUrl: string, warranty: string}
     */
    private function normalizeProfile(?array $profile): array
    {
        $defaults = $this->profileFromConfig();
        if ($profile === null) {
            return $defaults;
        }

        return [
            'name' => (string) ($profile['name'] ?? $defaults['name']),
            'phone' => (string) ($profile['phone'] ?? $defaults['phone']),
            'email' => (string) ($profile['email'] ?? $defaults['email']),
            'website' => (string) ($profile['website'] ?? $defaults['website']),
            'address' => (string) ($profile['address'] ?? $defaults['address']),
            'hours' => (string) ($profile['hours'] ?? $defaults['hours']),
            'mapsUrl' => (string) ($profile['mapsUrl'] ?? $profile['maps_url'] ?? $defaults['mapsUrl']),
            'warranty' => (string) ($profile['warranty'] ?? $defaults['warranty']),
        ];
    }

    /**
     * @param  array{name: string, phone: string, address: string}  $profile
     * @return list<string>
     */
    private function businessFooter(array $profile): array
    {
        $address = $this->present($profile['address'] ?? null);
        $phone = $this->present($profile['phone'] ?? null);

        return array_values(array_filter([
            $profile['name'],
            $address !== '' ? $address : null,
            $phone !== '' ? "Telp/WA: {$phone}" : null,
        ], static fn (?string $line): bool => $line !== null && $line !== ''));
    }

    private function present(?string $value): string
    {
        $text = trim((string) ($value ?? ''));

        return ($text !== '' && $text !== '-') ? $text : '';
    }

    private function lines(?string ...$parts): string
    {
        $filtered = array_values(array_filter(
            $parts,
            static fn (?string $part): bool => $part !== null,
        ));

        $joined = implode("\n", $filtered);
        $collapsed = preg_replace('/\n{3,}/', "\n\n", $joined) ?? $joined;

        return trim($collapsed);
    }
}
