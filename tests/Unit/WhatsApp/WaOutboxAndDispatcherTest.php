<?php

namespace Tests\Unit\WhatsApp;

use App\Enums\WaEventType;
use App\Enums\WaOutboxStatus;
use App\Models\Service;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Services\WhatsApp\WaDispatcher;
use App\Services\WhatsApp\WaOutbox;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WaOutboxAndDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_enqueue_dedupe_and_wa_notify_guard(): void
    {
        $outbox = app(WaOutbox::class);
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create(['wa_notify' => true, 'created_by' => $admin->id]);

        $outbox->updateSettings(['auto_send' => true], $admin->id);

        $snapshot = [
            'customerName' => 'Pelanggan Uji',
            'serviceCode' => $service->service_code,
            'device' => 'Laptop Dell',
            'occurredAt' => now()->toIso8601String(),
            'trackingUrl' => 'https://example.test/tracking/'.$service->service_code,
        ];

        $firstId = $outbox->enqueueTicketMessage(
            serviceId: $service->id,
            waNotify: true,
            event: WaEventType::INTAKE,
            recipientPhone: '081234567890',
            snapshot: $snapshot,
            createdBy: $admin->id,
        );

        $duplicateId = $outbox->enqueueTicketMessage(
            serviceId: $service->id,
            waNotify: true,
            event: WaEventType::INTAKE,
            recipientPhone: '081234567890',
            snapshot: $snapshot,
            createdBy: $admin->id,
        );

        $this->assertNotNull($firstId);
        $this->assertNull($duplicateId);
        $this->assertSame(1, WaOutboxMessage::query()->where('service_id', $service->id)->count());

        $otherService = Service::factory()->create(['wa_notify' => false, 'created_by' => $admin->id]);
        $skippedId = $outbox->enqueueTicketMessage(
            serviceId: $otherService->id,
            waNotify: false,
            event: WaEventType::INTAKE,
            recipientPhone: '081234567890',
            snapshot: $snapshot,
            createdBy: $admin->id,
        );

        $this->assertNull($skippedId);
        $this->assertSame(0, WaOutboxMessage::query()->where('service_id', $otherService->id)->count());
    }

    public function test_dispatcher_does_not_call_http_when_disabled(): void
    {
        config([
            'whatsapp.enabled' => false,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'secret-token',
        ]);
        Http::fake();

        $outbox = app(WaOutbox::class);
        $dispatcher = app(WaDispatcher::class);
        $kepala = User::factory()->kepalaToko()->create();

        $outbox->updateSettings(['auto_send' => true, 'test_mode' => false], $kepala->id);
        $id = $outbox->enqueueTestMessage('081234567890', $kepala->id);

        $result = $dispatcher->dispatchNext();

        $this->assertNull($result);
        Http::assertNothingSent();
        $this->assertSame(WaOutboxStatus::PENDING, WaOutboxMessage::query()->findOrFail($id)->status);
    }

    public function test_dispatcher_sends_with_sidecar_token_and_marks_sent(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'rahasia-sidecar-123',
        ]);

        Http::fake([
            'http://127.0.0.1:3399/send' => Http::response(['messageId' => 'BAE5MSG001'], 200),
        ]);

        $outbox = app(WaOutbox::class);
        $dispatcher = app(WaDispatcher::class);
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create(['wa_notify' => true, 'created_by' => $admin->id]);

        $outbox->updateSettings(['auto_send' => true, 'test_mode' => false], $admin->id);

        $id = $outbox->enqueueTicketMessage(
            serviceId: $service->id,
            waNotify: true,
            event: WaEventType::INTAKE,
            recipientPhone: '081299990001',
            snapshot: [
                'customerName' => 'Dedi',
                'serviceCode' => $service->service_code,
                'device' => 'Laptop HP',
                'occurredAt' => now()->toIso8601String(),
                'trackingUrl' => 'https://example.test/t',
            ],
            createdBy: $admin->id,
        );

        $processed = $dispatcher->dispatchNext();

        $this->assertNotNull($processed);
        $this->assertSame($id, $processed->id);
        $this->assertSame(WaOutboxStatus::SENT, $processed->status);
        $this->assertSame('BAE5MSG001', $processed->wa_message_id);
        $this->assertSame('6281299990001', $processed->sent_to);
        $this->assertSame(1, $processed->attempts);
        $this->assertNotNull($processed->sent_at);
        $this->assertStringContainsString('Halo Dedi,', (string) $processed->rendered_text);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://127.0.0.1:3399/send'
                && $request->hasHeader('X-Sidecar-Token', 'rahasia-sidecar-123')
                && $request['to'] === '6281299990001';
        });
    }

    public function test_dispatcher_skips_ticket_messages_when_auto_send_is_false(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'tok',
        ]);
        Http::fake([
            'http://127.0.0.1:3399/send' => Http::response(['messageId' => 'MSG-CONTACT'], 200),
        ]);

        $outbox = app(WaOutbox::class);
        $dispatcher = app(WaDispatcher::class);
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create(['wa_notify' => true, 'created_by' => $admin->id]);

        $outbox->updateSettings(['auto_send' => false, 'test_mode' => false], $admin->id);

        $ticketId = $outbox->enqueueManualTicketMessage(
            serviceId: $service->id,
            event: WaEventType::INTAKE,
            recipientPhone: '081211112222',
            snapshot: [
                'customerName' => 'Rudi',
                'serviceCode' => $service->service_code,
                'device' => 'PC Rakitan',
                'occurredAt' => now()->toIso8601String(),
                'trackingUrl' => 'https://example.test/t',
            ],
            createdBy: $admin->id,
        );

        $this->assertNull($dispatcher->dispatchNext());
        Http::assertNothingSent();
        $this->assertSame(WaOutboxStatus::PENDING, WaOutboxMessage::query()->findOrFail($ticketId)->status);

        $contactId = $outbox->enqueueContactMessage(
            serviceId: $service->id,
            recipientPhone: '081211112222',
            recipientName: 'Rudi',
            text: 'Halo Rudi, mohon konfirmasi.',
            createdBy: $admin->id,
        );

        $processed = $dispatcher->dispatchNext();
        $this->assertSame($contactId, $processed?->id);
        $this->assertSame(WaOutboxStatus::SENT, $processed?->status);
    }

    public function test_dispatcher_routes_to_test_number_in_test_mode(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'tok',
        ]);
        Http::fake([
            'http://127.0.0.1:3399/send' => Http::response(['messageId' => 'MSG-UJI'], 200),
        ]);

        $outbox = app(WaOutbox::class);
        $dispatcher = app(WaDispatcher::class);
        $admin = User::factory()->adminService()->create();
        $service = Service::factory()->create(['wa_notify' => true, 'created_by' => $admin->id]);

        $outbox->updateSettings([
            'auto_send' => true,
            'test_mode' => true,
            'test_number' => '081100009999',
        ], $admin->id);

        $outbox->enqueueTicketMessage(
            serviceId: $service->id,
            waNotify: true,
            event: WaEventType::INTAKE,
            recipientPhone: '081277778888',
            snapshot: [
                'customerName' => 'Tono',
                'serviceCode' => $service->service_code,
                'device' => 'Laptop Acer',
                'occurredAt' => now()->toIso8601String(),
                'trackingUrl' => 'https://example.test/t',
            ],
            createdBy: $admin->id,
        );

        $processed = $dispatcher->dispatchNext();
        $this->assertSame(WaOutboxStatus::SENT, $processed?->status);
        $this->assertSame('6281100009999', $processed?->sent_to);
        $this->assertStringStartsWith('[UJI → untuk Tono (+6281277778888)]', (string) $processed?->rendered_text);

        Http::assertSent(fn (Request $req): bool => $req['to'] === '6281100009999');
    }

    public function test_dispatcher_retries_with_backoff_fails_after_three_and_retry_resets_to_pending(): void
    {
        config([
            'whatsapp.enabled' => true,
            'whatsapp.sidecar_url' => 'http://127.0.0.1:3399',
            'whatsapp.sidecar_token' => 'tok',
        ]);
        Http::fake([
            'http://127.0.0.1:3399/send' => Http::response(['error' => 'WhatsApp belum terhubung.'], 503),
        ]);

        $outbox = app(WaOutbox::class);
        $dispatcher = app(WaDispatcher::class);
        $kepala = User::factory()->kepalaToko()->create();

        $t0 = Carbon::parse('2026-12-23 10:00:00', 'Asia/Makassar');
        $id = $outbox->enqueueTestMessage('081234567890', $kepala->id);

        // Percobaan 1 → PENDING + backoff 60 detik
        $after1 = $dispatcher->dispatchNext($t0);
        $this->assertSame(WaOutboxStatus::PENDING, $after1?->status);
        $this->assertSame(1, $after1?->attempts);
        $this->assertTrue($after1?->next_attempt_at?->equalTo($t0->copy()->addSeconds(60)));

        // Belum jatuh tempo → dilewati
        $this->assertNull($dispatcher->dispatchNext($t0->copy()->addSeconds(30)));

        // Percobaan 2 → PENDING + backoff 300 detik
        $t1 = $t0->copy()->addSeconds(61);
        $after2 = $dispatcher->dispatchNext($t1);
        $this->assertSame(WaOutboxStatus::PENDING, $after2?->status);
        $this->assertSame(2, $after2?->attempts);
        $this->assertTrue($after2?->next_attempt_at?->equalTo($t1->copy()->addSeconds(300)));

        // Percobaan 3 → FAILED
        $t2 = $t1->copy()->addSeconds(301);
        $after3 = $dispatcher->dispatchNext($t2);
        $this->assertSame(WaOutboxStatus::FAILED, $after3?->status);
        $this->assertSame(3, $after3?->attempts);
        $this->assertSame('WhatsApp belum terhubung.', $after3?->last_error);

        // Retry mengembalikan PENDING dengan attempts = 0
        $this->assertTrue($outbox->retry($id));
        $requeued = WaOutboxMessage::query()->findOrFail($id);
        $this->assertSame(WaOutboxStatus::PENDING, $requeued->status);
        $this->assertSame(0, $requeued->attempts);
        $this->assertNull($requeued->next_attempt_at);
        $this->assertNull($requeued->last_error);

        // Retry pesan yang bukan FAILED mengembalikan false
        $this->assertFalse($outbox->retry($id));
    }

    public function test_artisan_wa_dispatch_once_command_runs_cleanly(): void
    {
        config(['whatsapp.enabled' => false]);

        $this->artisan('wa:dispatch', ['--once' => true])
            ->expectsOutputToContain('WhatsApp dinonaktifkan')
            ->assertExitCode(0);
    }
}
