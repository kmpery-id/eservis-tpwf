<?php

namespace App\Console\Commands;

use App\Services\WhatsApp\WaDispatcher;
use App\Services\WhatsApp\WaSidecarClient;
use Illuminate\Console\Command;

class WaDispatchCommand extends Command
{
    protected $signature = 'wa:dispatch
        {--once : Proses maksimal satu pesan jatuh tempo lalu berhenti}
        {--sleep=5 : Jeda detik saat antrean kosong pada mode loop}
        {--max=0 : Batas iterasi pada mode loop (0 = tanpa batas)}';

    protected $description = 'Proses antrean pesan WhatsApp (wa_outbox) melalui sidecar Baileys';

    public function handle(WaDispatcher $dispatcher, WaSidecarClient $client): int
    {
        if (! $client->isEnabled()) {
            $this->info('WhatsApp dinonaktifkan (WHATSAPP_ENABLED=false). Tidak ada pesan yang diproses.');

            return self::SUCCESS;
        }

        if ($this->option('once')) {
            $processed = $dispatcher->dispatchNext();
            if ($processed === null) {
                $this->line('Tidak ada pesan WhatsApp yang siap dikirim.');
            } else {
                $this->info("Pesan #{$processed->id} ({$processed->event_type->value}) → {$processed->status->value}");
            }

            return self::SUCCESS;
        }

        $sleepSeconds = max(1, (int) $this->option('sleep'));
        $maxIterations = max(0, (int) $this->option('max'));
        $shouldStop = false;

        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, static function () use (&$shouldStop): void {
                $shouldStop = true;
            });
            pcntl_signal(SIGINT, static function () use (&$shouldStop): void {
                $shouldStop = true;
            });
        }

        $iteration = 0;
        while (! $shouldStop) {
            $iteration++;
            $processed = $dispatcher->dispatchNext();

            if ($processed !== null) {
                $this->info("Pesan #{$processed->id} ({$processed->event_type->value}) → {$processed->status->value}");
            }

            if ($maxIterations > 0 && $iteration >= $maxIterations) {
                break;
            }

            sleep($processed !== null ? random_int(3, 8) : $sleepSeconds);
        }

        return self::SUCCESS;
    }
}
