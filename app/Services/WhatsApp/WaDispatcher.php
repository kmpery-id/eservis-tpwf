<?php

namespace App\Services\WhatsApp;

use App\Enums\WaEventType;
use App\Models\WaOutboxMessage;
use Carbon\CarbonInterface;
use Throwable;

class WaDispatcher
{
    public function __construct(
        private readonly WaOutbox $outbox,
        private readonly WaTemplates $templates,
        private readonly WaSidecarClient $client,
    ) {}

    /**
     * Proses maksimal 1 pesan PENDING yang jatuh tempo.
     * Tidak melakukan apa pun bila WHATSAPP_ENABLED=false, atau bila pesan tiket saat auto_send=false.
     */
    public function dispatchNext(?CarbonInterface $now = null): ?WaOutboxMessage
    {
        if (! $this->client->isEnabled()) {
            return null;
        }

        $clock = $now ?? now();
        $settings = $this->outbox->getSettings();

        $row = $this->outbox->nextPendingMessage($clock, $settings->auto_send);
        if ($row === null) {
            return null;
        }

        $isTest = $row->event_type === WaEventType::TEST;
        $target = $row->recipient_phone;
        $prefix = '';

        if (! $isTest && $settings->test_mode) {
            if ($settings->test_number === null || trim($settings->test_number) === '') {
                $this->outbox->noteWaiting(
                    $row->id,
                    'Mode uji aktif tetapi nomor uji belum diatur. Pesan ditahan.',
                );

                return null;
            }

            $target = $settings->test_number;
            $recipientLabel = $row->recipient_name ?: 'pelanggan';
            $prefix = "[UJI → untuk {$recipientLabel} (+{$row->recipient_phone})]\n\n";
        }

        if (! $this->outbox->markSending($row->id)) {
            return null;
        }

        try {
            $text = $prefix.$this->templates->renderOutboxText($row, null, $clock);
        } catch (Throwable $exception) {
            $this->outbox->markFailed(
                $row->id,
                'Gagal menyusun pesan: '.$exception->getMessage(),
                permanent: true,
                now: $clock,
            );

            return $this->outbox->find($row->id);
        }

        $result = $this->client->send($target, $text);
        if ($result['ok']) {
            $this->outbox->markSent(
                id: $row->id,
                sentTo: $target,
                renderedText: $text,
                messageId: $result['messageId'],
            );
        } else {
            $this->outbox->markFailed(
                id: $row->id,
                error: $result['error'] ?? 'Gagal mengirim pesan WhatsApp.',
                permanent: $result['permanent'],
                now: $clock,
            );
        }

        return $this->outbox->find($row->id);
    }
}
