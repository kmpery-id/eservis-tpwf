<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class WaSidecarClient
{
    public const string ERROR_DISABLED = 'WhatsApp dinonaktifkan di konfigurasi server (WHATSAPP_ENABLED=false).';

    public const string ERROR_UNREACHABLE = 'Sidecar WhatsApp tidak dapat dihubungi. Pastikan layanan sidecar sedang berjalan.';

    public const string ERROR_UNAUTHORIZED = 'Token sidecar WhatsApp tidak cocok. Periksa WHATSAPP_SIDECAR_TOKEN.';

    public function isEnabled(): bool
    {
        return (bool) config('whatsapp.enabled', false);
    }

    /**
     * @return array{ok: bool, state: string, qr: ?string, linkedPhone: ?string, connectedSince: ?string, message: ?string}
     */
    public function status(): array
    {
        if (! $this->isEnabled()) {
            return [
                'ok' => true,
                'state' => 'disabled',
                'qr' => null,
                'linkedPhone' => null,
                'connectedSince' => null,
                'message' => self::ERROR_DISABLED,
            ];
        }

        try {
            $response = $this->request()->get($this->url('/status'));
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'state' => 'closed',
                'qr' => null,
                'linkedPhone' => null,
                'connectedSince' => null,
                'message' => self::ERROR_UNREACHABLE,
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'state' => 'closed',
                'qr' => null,
                'linkedPhone' => null,
                'connectedSince' => null,
                'message' => 'Gagal memeriksa status sidecar WhatsApp.',
            ];
        }

        if (! $response->successful()) {
            return [
                'ok' => false,
                'state' => 'closed',
                'qr' => null,
                'linkedPhone' => null,
                'connectedSince' => null,
                'message' => $this->friendlyError($response),
            ];
        }

        $data = $response->json();
        if (! is_array($data)) {
            return [
                'ok' => false,
                'state' => 'closed',
                'qr' => null,
                'linkedPhone' => null,
                'connectedSince' => null,
                'message' => 'Respons sidecar WhatsApp tidak valid.',
            ];
        }

        $state = is_string($data['state'] ?? null) ? $data['state'] : 'closed';
        $allowed = ['disabled', 'connecting', 'qr', 'open', 'closed'];
        if (! in_array($state, $allowed, true)) {
            $state = 'closed';
        }

        return [
            'ok' => true,
            'state' => $state,
            'qr' => is_string($data['qr'] ?? null) && $data['qr'] !== '' ? $data['qr'] : null,
            'linkedPhone' => is_string($data['linkedPhone'] ?? null) && $data['linkedPhone'] !== '' ? $data['linkedPhone'] : null,
            'connectedSince' => is_string($data['connectedSince'] ?? null) && $data['connectedSince'] !== '' ? $data['connectedSince'] : null,
            'message' => is_string($data['message'] ?? null) && $data['message'] !== '' ? $data['message'] : null,
        ];
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public function connect(): array
    {
        if (! $this->isEnabled()) {
            return ['ok' => false, 'error' => self::ERROR_DISABLED];
        }

        try {
            $response = $this->request()->post($this->url('/connect'));
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => self::ERROR_UNREACHABLE];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Gagal memulai koneksi WhatsApp.'];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'error' => $this->friendlyError($response)];
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public function disconnect(): array
    {
        if (! $this->isEnabled()) {
            return ['ok' => false, 'error' => self::ERROR_DISABLED];
        }

        try {
            $response = $this->request()->post($this->url('/disconnect'));
        } catch (ConnectionException) {
            return ['ok' => false, 'error' => self::ERROR_UNREACHABLE];
        } catch (Throwable) {
            return ['ok' => false, 'error' => 'Gagal memutuskan koneksi WhatsApp.'];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'error' => $this->friendlyError($response)];
        }

        return ['ok' => true, 'error' => null];
    }

    /**
     * @return array{ok: bool, messageId: ?string, permanent: bool, error: ?string}
     */
    public function send(string $to, string $text): array
    {
        if (! $this->isEnabled()) {
            return [
                'ok' => false,
                'messageId' => null,
                'permanent' => false,
                'error' => self::ERROR_DISABLED,
            ];
        }

        try {
            $response = $this->request()->post($this->url('/send'), [
                'to' => $to,
                'text' => $text,
            ]);
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'messageId' => null,
                'permanent' => false,
                'error' => self::ERROR_UNREACHABLE,
            ];
        } catch (Throwable) {
            return [
                'ok' => false,
                'messageId' => null,
                'permanent' => false,
                'error' => 'Gagal mengirim pesan melalui sidecar WhatsApp.',
            ];
        }

        if (! $response->successful()) {
            $json = $response->json();
            $permanent = $response->status() === 422
                || (is_array($json) && (bool) ($json['permanent'] ?? false));

            return [
                'ok' => false,
                'messageId' => null,
                'permanent' => $permanent,
                'error' => $this->friendlyError($response),
            ];
        }

        $data = $response->json();
        $messageId = is_array($data) && is_string($data['messageId'] ?? null) && $data['messageId'] !== ''
            ? $data['messageId']
            : null;

        return [
            'ok' => true,
            'messageId' => $messageId,
            'permanent' => false,
            'error' => null,
        ];
    }

    private function request(): PendingRequest
    {
        $timeout = max(1, (int) config('whatsapp.timeout_seconds', 5));

        return Http::acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->connectTimeout(min(3, $timeout))
            ->withHeaders([
                'X-Sidecar-Token' => (string) config('whatsapp.sidecar_token', ''),
            ]);
    }

    private function url(string $path): string
    {
        $base = rtrim((string) config('whatsapp.sidecar_url', 'http://127.0.0.1:3399'), '/');

        return $base.$path;
    }

    private function friendlyError(Response $response): string
    {
        if ($response->status() === 401) {
            return self::ERROR_UNAUTHORIZED;
        }

        $json = $response->json();
        if (is_array($json) && is_string($json['error'] ?? null) && trim($json['error']) !== '') {
            return trim($json['error']);
        }

        if ($response->status() === 503) {
            return 'WhatsApp belum terhubung.';
        }

        return 'Sidecar WhatsApp mengembalikan galat (HTTP '.$response->status().').';
    }
}
