<?php

namespace App\Services\WhatsApp;

use App\Enums\ServiceStatus;
use App\Enums\WaEventType;
use App\Enums\WaOutboxStatus;
use App\Models\WaOutboxMessage;
use App\Models\WaSetting;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WaOutbox
{
    public const int MAX_ATTEMPTS = 3;

    /** @var list<int> */
    public const array RETRY_DELAYS_SECONDS = [60, 300, 900];

    public function getSettings(): WaSetting
    {
        return WaSetting::current();
    }

    /**
     * @param  array{auto_send?: bool, test_mode?: bool, test_number?: ?string}  $patch
     */
    public function updateSettings(array $patch, ?int $userId): WaSetting
    {
        $settings = WaSetting::current();

        if (array_key_exists('auto_send', $patch)) {
            $settings->auto_send = (bool) $patch['auto_send'];
        }
        if (array_key_exists('test_mode', $patch)) {
            $settings->test_mode = (bool) $patch['test_mode'];
        }
        if (array_key_exists('test_number', $patch)) {
            $raw = is_string($patch['test_number']) ? trim($patch['test_number']) : '';
            $settings->test_number = $raw !== '' ? Phone::normalize($raw) : null;
        }

        $settings->updated_by = $userId;
        $settings->updated_at = now();
        $settings->save();

        return $settings->refresh();
    }

    public function setLinkedPhone(?string $phone): WaSetting
    {
        $settings = WaSetting::current();
        $normalized = $phone !== null && trim($phone) !== '' ? Phone::normalize($phone) : null;

        if ($settings->linked_phone !== $normalized) {
            $settings->linked_phone = $normalized;
            $settings->updated_at = now();
            $settings->save();
        }

        return $settings;
    }

    /**
     * Masukkan pesan otomatis tahap tiket ke antrean.
     * Hanya mengantrekan bila tiket memiliki wa_notify = true dan kirim otomatis (auto_send) aktif.
     * Kunci dedupe `<EVENT>:<SERVICE_ID>` mencegah pesan ganda.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function enqueueTicketMessage(
        int $serviceId,
        bool $waNotify,
        WaEventType $event,
        string $recipientPhone,
        array $snapshot,
        ?int $createdBy = null,
    ): ?int {
        if (! $waNotify || ! $event->isTicketEvent()) {
            return null;
        }

        if (! $this->getSettings()->auto_send) {
            return null;
        }

        $phone = Phone::normalize($recipientPhone);
        if ($phone === '') {
            return null;
        }

        return $this->insertOrIgnore([
            'service_id' => $serviceId,
            'event_type' => $event->value,
            'dedupe_key' => "{$event->value}:{$serviceId}",
            'recipient_phone' => $phone,
            'recipient_name' => isset($snapshot['customerName']) ? (string) $snapshot['customerName'] : null,
            'payload_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => WaOutboxStatus::PENDING->value,
            'attempts' => 0,
            'next_attempt_at' => null,
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
    }

    /**
     * Kirim manual dari Detail Tiket untuk pesan yang terlewat (tetap dibatasi dedupe_key).
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function enqueueManualTicketMessage(
        int $serviceId,
        WaEventType $event,
        string $recipientPhone,
        array $snapshot,
        ?int $createdBy = null,
    ): ?int {
        if (! $event->isTicketEvent()) {
            return null;
        }

        $phone = Phone::normalize($recipientPhone);
        if ($phone === '') {
            return null;
        }

        return $this->insertOrIgnore([
            'service_id' => $serviceId,
            'event_type' => $event->value,
            'dedupe_key' => "{$event->value}:{$serviceId}",
            'recipient_phone' => $phone,
            'recipient_name' => isset($snapshot['customerName']) ? (string) $snapshot['customerName'] : null,
            'payload_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => WaOutboxStatus::PENDING->value,
            'attempts' => 0,
            'next_attempt_at' => null,
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
    }

    /**
     * Pesan konfirmasi pelanggan (opsional) dengan dedupe SHA-1 teks per tiket.
     */
    public function enqueueContactMessage(
        int $serviceId,
        string $recipientPhone,
        string $recipientName,
        string $text,
        int $createdBy,
    ): ?int {
        $phone = Phone::normalize($recipientPhone);
        if ($phone === '') {
            return null;
        }

        $hash = substr(sha1($text), 0, 16);

        return $this->insertOrIgnore([
            'service_id' => $serviceId,
            'event_type' => WaEventType::CONTACT->value,
            'dedupe_key' => "CONTACT:{$serviceId}:{$hash}",
            'recipient_phone' => $phone,
            'recipient_name' => $recipientName,
            'payload_json' => json_encode(['text' => $text], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'status' => WaOutboxStatus::PENDING->value,
            'attempts' => 0,
            'next_attempt_at' => null,
            'created_by' => $createdBy,
            'created_at' => now(),
        ]);
    }

    public function enqueueTestMessage(string $phone, int $userId): int
    {
        $normalized = Phone::normalize($phone);
        $dedupeKey = sprintf('TEST:%d:%s', (int) round(microtime(true) * 1000), Str::lower(Str::random(6)));

        /** @var WaOutboxMessage $row */
        $row = WaOutboxMessage::query()->create([
            'service_id' => null,
            'event_type' => WaEventType::TEST,
            'dedupe_key' => $dedupeKey,
            'recipient_phone' => $normalized,
            'recipient_name' => null,
            'payload_json' => '{}',
            'status' => WaOutboxStatus::PENDING,
            'attempts' => 0,
            'next_attempt_at' => null,
            'created_by' => $userId,
            'created_at' => now(),
        ]);

        return $row->id;
    }

    public function nextPendingMessage(?CarbonInterface $now = null, bool $includeTicketMessages = true): ?WaOutboxMessage
    {
        $threshold = $now ?? now();

        $query = WaOutboxMessage::query()
            ->where('status', WaOutboxStatus::PENDING)
            ->where(function ($subQuery) use ($threshold): void {
                $subQuery->whereNull('next_attempt_at')
                    ->orWhere('next_attempt_at', '<=', $threshold);
            })
            ->orderBy('id');

        if (! $includeTicketMessages) {
            $query->whereIn('event_type', [
                WaEventType::TEST->value,
                WaEventType::CONTACT->value,
            ]);
        }

        return $query->first();
    }

    public function markSending(int $id): bool
    {
        $updated = WaOutboxMessage::query()
            ->whereKey($id)
            ->where('status', WaOutboxStatus::PENDING)
            ->update(['status' => WaOutboxStatus::SENDING->value]);

        return $updated === 1;
    }

    public function markSent(int $id, string $sentTo, string $renderedText, ?string $messageId = null): void
    {
        WaOutboxMessage::query()
            ->whereKey($id)
            ->update([
                'status' => WaOutboxStatus::SENT->value,
                'attempts' => DB::raw('attempts + 1'),
                'sent_to' => $sentTo,
                'rendered_text' => $renderedText,
                'wa_message_id' => $messageId,
                'last_error' => null,
                'sent_at' => now(),
            ]);
    }

    /**
     * Gagal sementara → jadwalkan ulang dengan backoff (maks. MAX_ATTEMPTS = 3).
     * Gagal permanen atau attempts >= MAX_ATTEMPTS → status FAILED.
     */
    public function markFailed(int $id, string $error, bool $permanent = false, ?CarbonInterface $now = null): void
    {
        $row = WaOutboxMessage::query()->find($id);
        if ($row === null) {
            return;
        }

        $attempts = $row->attempts + 1;
        if ($permanent || $attempts >= self::MAX_ATTEMPTS) {
            WaOutboxMessage::query()
                ->whereKey($id)
                ->update([
                    'status' => WaOutboxStatus::FAILED->value,
                    'attempts' => $attempts,
                    'last_error' => $error,
                ]);

            return;
        }

        $delaySeconds = self::RETRY_DELAYS_SECONDS[min($attempts - 1, count(self::RETRY_DELAYS_SECONDS) - 1)];
        $nextAttemptAt = ($now ?? now())->copy()->addSeconds($delaySeconds);

        WaOutboxMessage::query()
            ->whereKey($id)
            ->update([
                'status' => WaOutboxStatus::PENDING->value,
                'attempts' => $attempts,
                'last_error' => $error,
                'next_attempt_at' => $nextAttemptAt,
            ]);
    }

    public function releaseMessage(int $id, ?string $note = null): void
    {
        $payload = ['status' => WaOutboxStatus::PENDING->value];
        if ($note !== null) {
            $payload['last_error'] = $note;
        }

        WaOutboxMessage::query()
            ->whereKey($id)
            ->where('status', WaOutboxStatus::SENDING)
            ->update($payload);
    }

    public function noteWaiting(int $id, string $note): void
    {
        WaOutboxMessage::query()
            ->whereKey($id)
            ->where('status', WaOutboxStatus::PENDING)
            ->where(function ($query) use ($note): void {
                $query->whereNull('last_error')
                    ->orWhere('last_error', '<>', $note);
            })
            ->update(['last_error' => $note]);
    }

    public function retry(int $id): bool
    {
        $updated = WaOutboxMessage::query()
            ->whereKey($id)
            ->where('status', WaOutboxStatus::FAILED)
            ->update([
                'status' => WaOutboxStatus::PENDING->value,
                'attempts' => 0,
                'next_attempt_at' => null,
                'last_error' => null,
            ]);

        return $updated === 1;
    }

    public function find(int $id): ?WaOutboxMessage
    {
        return WaOutboxMessage::query()->with('service:id,service_code')->find($id);
    }

    /**
     * @return Collection<int, WaOutboxMessage>
     */
    public function listRecent(int $limit = 50): Collection
    {
        $clamped = max(1, min(200, $limit));

        return WaOutboxMessage::query()
            ->with('service:id,service_code')
            ->orderByDesc('id')
            ->limit($clamped)
            ->get();
    }

    /**
     * @return Collection<int, WaOutboxMessage>
     */
    public function listForService(int $serviceId): Collection
    {
        return WaOutboxMessage::query()
            ->where('service_id', $serviceId)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{PENDING: int, SENDING: int, SENT: int, FAILED: int}
     */
    public function counts(): array
    {
        $counts = [
            WaOutboxStatus::PENDING->value => 0,
            WaOutboxStatus::SENDING->value => 0,
            WaOutboxStatus::SENT->value => 0,
            WaOutboxStatus::FAILED->value => 0,
        ];

        $rows = WaOutboxMessage::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $key = $row->status instanceof WaOutboxStatus ? $row->status->value : (string) $row->status;
            if (array_key_exists($key, $counts)) {
                $counts[$key] = (int) $row->getAttribute('total');
            }
        }

        return $counts;
    }

    public static function eventHappened(WaEventType $event, ServiceStatus $status): bool
    {
        if ($event === WaEventType::INTAKE) {
            return ! in_array($status, [ServiceStatus::DIBATALKAN, ServiceStatus::DITOLAK_PELANGGAN], true);
        }

        if ($event === WaEventType::READY_FOR_PICKUP) {
            return in_array($status, [ServiceStatus::MENUNGGU_DIAMBIL, ServiceStatus::DIAMBIL], true);
        }

        if ($event === WaEventType::PICKUP) {
            return $status === ServiceStatus::DIAMBIL;
        }

        return false;
    }

    /**
     * @param  Collection<int, WaOutboxMessage>  $existingRows
     * @return list<array{event: WaEventType, label: string}>
     */
    public function missingTicketEvents(bool $waNotify, ServiceStatus $status, Collection $existingRows): array
    {
        if (! $waNotify) {
            return [];
        }

        $presentEvents = $existingRows
            ->map(static fn (WaOutboxMessage $row): string => $row->event_type->value)
            ->all();

        $missing = [];
        foreach (WaEventType::ticketEvents() as $event) {
            if (self::eventHappened($event, $status) && ! in_array($event->value, $presentEvents, true)) {
                $missing[] = [
                    'event' => $event,
                    'label' => $event->label(),
                ];
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function insertOrIgnore(array $attributes): ?int
    {
        $inserted = DB::table('wa_outbox')->insertOrIgnore($attributes);
        if ($inserted !== 1) {
            return null;
        }

        $id = DB::table('wa_outbox')
            ->where('dedupe_key', $attributes['dedupe_key'])
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
