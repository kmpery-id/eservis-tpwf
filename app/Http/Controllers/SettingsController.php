<?php

namespace App\Http\Controllers;

use App\Http\Requests\WhatsApp\SendWaTestRequest;
use App\Http\Requests\WhatsApp\UpdateWaSettingsRequest;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Services\WhatsApp\WaOutbox;
use App\Services\WhatsApp\WaSidecarClient;
use App\Services\WhatsApp\WaTemplates;
use App\Support\Format;
use App\Support\Phone;
use App\Support\QrCodeSvg;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    /** @var array<string, string> */
    private const array STATE_LABELS = [
        'disabled' => 'Nonaktif',
        'closed' => 'Terputus',
        'connecting' => 'Menghubungkan...',
        'qr' => 'Menunggu scan',
        'open' => 'Terhubung',
    ];

    public function index(
        WaOutbox $outbox,
        WaSidecarClient $client,
        WaTemplates $templates,
    ): View {
        $payload = $this->buildStatusPayload($outbox, $client, $templates);

        return view('settings.index', $payload);
    }

    public function status(
        WaOutbox $outbox,
        WaSidecarClient $client,
        WaTemplates $templates,
    ): JsonResponse {
        $payload = $this->buildStatusPayload($outbox, $client, $templates);

        return response()->json([
            'enabled' => $payload['enabled'],
            'connection' => $payload['connection'],
            'settings' => [
                'auto_send' => $payload['settings']->auto_send,
                'test_mode' => $payload['settings']->test_mode,
                'test_number' => $payload['settings']->test_number,
                'linked_phone' => $payload['settings']->linked_phone,
            ],
            'counts' => $payload['counts'],
            'messages' => $payload['messages'],
        ]);
    }

    public function connect(
        Request $request,
        WaSidecarClient $client,
    ): RedirectResponse|JsonResponse {
        $result = $client->connect();

        if (! $result['ok']) {
            $message = $result['error'] ?? 'Gagal menghubungkan WhatsApp.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 409);
            }

            return redirect()->route('settings.index')->withErrors(['connection' => $message], 'wa_connection');
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Menghubungkan ke WhatsApp...']);
        }

        return redirect()->route('settings.index')->with('status', 'Permintaan penautan WhatsApp dikirim. Tunggu QR muncul.');
    }

    public function disconnect(
        Request $request,
        WaOutbox $outbox,
        WaSidecarClient $client,
    ): RedirectResponse|JsonResponse {
        $result = $client->disconnect();

        if (! $result['ok']) {
            $message = $result['error'] ?? 'Gagal memutuskan WhatsApp.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 409);
            }

            return redirect()->route('settings.index')->withErrors(['connection' => $message], 'wa_connection');
        }

        $outbox->setLinkedPhone(null);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'WhatsApp diputus.']);
        }

        return redirect()->route('settings.index')->with('status', 'WhatsApp diputus.');
    }

    public function updateSettings(
        UpdateWaSettingsRequest $request,
        WaOutbox $outbox,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $patch = $request->settingsPatch();
        $current = $outbox->getSettings();

        $nextAutoSend = array_key_exists('auto_send', $patch) ? $patch['auto_send'] : $current->auto_send;
        $nextTestMode = array_key_exists('test_mode', $patch) ? $patch['test_mode'] : $current->test_mode;
        $nextTestNumber = array_key_exists('test_number', $patch) ? $patch['test_number'] : $current->test_number;

        if ($nextAutoSend && $nextTestMode && ($nextTestNumber === null || trim($nextTestNumber) === '')) {
            $error = 'Isi nomor uji dulu sebelum menyalakan kirim otomatis dalam mode uji.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 422);
            }

            return redirect()->route('settings.index')
                ->withInput()
                ->withErrors(['test_number' => $error], 'wa_settings');
        }

        $updated = $outbox->updateSettings($patch, $actor->id);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Pengaturan disimpan.',
                'settings' => [
                    'auto_send' => $updated->auto_send,
                    'test_mode' => $updated->test_mode,
                    'test_number' => $updated->test_number,
                    'linked_phone' => $updated->linked_phone,
                ],
            ]);
        }

        return redirect()->route('settings.index')->with('status', 'Pengaturan disimpan.');
    }

    public function sendTest(
        SendWaTestRequest $request,
        WaOutbox $outbox,
        WaSidecarClient $client,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        if (! $client->isEnabled()) {
            $error = WaSidecarClient::ERROR_DISABLED;
            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 409);
            }

            return redirect()->route('settings.index')->withErrors(['phone' => $error], 'wa_test');
        }

        $status = $client->status();
        if (! $status['ok'] || $status['state'] !== 'open') {
            $error = 'WhatsApp belum terhubung.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 409);
            }

            return redirect()->route('settings.index')->withErrors(['phone' => $error], 'wa_test');
        }

        $normalized = Phone::normalize((string) $request->validated('phone'));
        $id = $outbox->enqueueTestMessage($normalized, $actor->id);

        $notice = 'Pesan uji masuk antrean dan akan terkirim dalam beberapa detik.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $id, 'message' => $notice], 201);
        }

        return redirect()->route('settings.index')->with('status', $notice);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStatusPayload(
        WaOutbox $outbox,
        WaSidecarClient $client,
        WaTemplates $templates,
    ): array {
        $enabled = $client->isEnabled();
        $rawStatus = $client->status();
        $settings = $outbox->getSettings();

        if ($enabled && $rawStatus['ok']) {
            if ($rawStatus['state'] === 'open' && $rawStatus['linkedPhone'] !== null) {
                $settings = $outbox->setLinkedPhone($rawStatus['linkedPhone']);
            }
        }

        $profile = $templates->profileFromConfig();
        $profilePhone = Phone::normalize($profile['phone']);
        $linkedPhone = $rawStatus['linkedPhone'] ?? $settings->linked_phone;
        $profileMismatch = $linkedPhone !== null && $profilePhone !== '' && $linkedPhone !== $profilePhone;

        $qrSvg = null;
        if ($rawStatus['state'] === 'qr' && $rawStatus['qr'] !== null) {
            try {
                $qrSvg = QrCodeSvg::render($rawStatus['qr'], 240, 4, 'QR Penautan WhatsApp');
            } catch (Throwable) {
                $qrSvg = null;
            }
        }

        $state = $enabled ? $rawStatus['state'] : 'disabled';
        $tone = match (true) {
            $state === 'open' && ! $profileMismatch => 'ok',
            in_array($state, ['connecting', 'qr'], true) => 'busy',
            default => 'warn',
        };

        $recent = $outbox->listRecent(50);
        $messages = $recent->map(function (WaOutboxMessage $row) use ($templates, $profile): array {
            $preview = $row->rendered_text;
            if ($preview === null) {
                try {
                    $preview = $templates->renderOutboxText($row, $profile);
                } catch (Throwable) {
                    $preview = null;
                }
            }

            return [
                'id' => $row->id,
                'serviceId' => $row->service_id,
                'serviceCode' => $row->service?->service_code,
                'event' => $row->event_type->value,
                'eventLabel' => $row->event_type->label(),
                'recipientName' => $row->recipient_name,
                'recipientPhone' => $row->recipient_phone,
                'recipientPhoneFormatted' => WaTemplates::formatPhone($row->recipient_phone),
                'sentTo' => $row->sent_to,
                'sentToFormatted' => $row->sent_to ? WaTemplates::formatPhone($row->sent_to) : null,
                'status' => $row->status->value,
                'statusLabel' => $row->status->label(),
                'attempts' => $row->attempts,
                'lastError' => $row->last_error,
                'timeText' => Format::shortDateText($row->sent_at ?? $row->created_at),
                'text' => $preview,
                'retryUrl' => route('whatsapp.outbox.retry', $row),
            ];
        })->all();

        return [
            'enabled' => $enabled,
            'connection' => [
                'ok' => $rawStatus['ok'],
                'state' => $state,
                'label' => self::STATE_LABELS[$state] ?? 'Terputus',
                'tone' => $tone,
                'qr' => $rawStatus['qr'],
                'qrSvg' => $qrSvg,
                'linkedPhone' => $linkedPhone,
                'linkedPhoneFormatted' => WaTemplates::formatPhone($linkedPhone),
                'connectedSince' => $rawStatus['connectedSince'] ? Format::dateText($rawStatus['connectedSince']) : null,
                'profilePhone' => $profilePhone,
                'profilePhoneFormatted' => WaTemplates::formatPhone($profilePhone),
                'profileMismatch' => $profileMismatch,
                'message' => $rawStatus['message'],
            ],
            'settings' => $settings,
            'counts' => $outbox->counts(),
            'profile' => $profile,
            'messages' => $messages,
        ];
    }
}
