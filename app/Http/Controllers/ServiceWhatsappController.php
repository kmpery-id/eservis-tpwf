<?php

namespace App\Http\Controllers;

use App\Enums\WaEventType;
use App\Http\Requests\WhatsApp\SendWaContactRequest;
use App\Http\Requests\WhatsApp\SendWaTicketEventRequest;
use App\Models\Service;
use App\Models\User;
use App\Models\WaOutboxMessage;
use App\Services\WhatsApp\WaOutbox;
use App\Services\WhatsApp\WaTemplates;
use App\Support\BackUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceWhatsappController extends Controller
{
    public function sendTicketEvent(
        SendWaTicketEventRequest $request,
        Service $service,
        WaOutbox $outbox,
        WaTemplates $templates,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        Gate::authorize('operate', $service);

        $event = WaEventType::from((string) $request->validated('event'));
        $redirectParams = $this->serviceRouteParams($request, $service);

        if (! $service->wa_notify) {
            return $this->errorResponse(
                $request,
                'Tiket ini dibuat sebelum fitur WhatsApp otomatis aktif, jadi tidak dikirimi pesan otomatis.',
                'wa_ticket',
                $redirectParams,
            );
        }

        if (! WaOutbox::eventHappened($event, $service->status)) {
            return $this->errorResponse(
                $request,
                'Pesan "'.$event->label().'" belum sesuai dengan status tiket saat ini.',
                'wa_ticket',
                $redirectParams,
            );
        }

        $settings = $outbox->getSettings();
        if ($settings->test_mode && ($settings->test_number === null || trim($settings->test_number) === '')) {
            return $this->errorResponse(
                $request,
                'Mode uji aktif tetapi nomor uji belum diatur di Pengaturan.',
                'wa_ticket',
                $redirectParams,
            );
        }

        $service->loadMissing(['customer', 'device', 'payments', 'items']);
        $phone = (string) ($service->customer?->normalized_phone ?: $service->customer?->phone ?: '');

        $outboxId = $outbox->enqueueManualTicketMessage(
            serviceId: $service->id,
            event: $event,
            recipientPhone: $phone,
            snapshot: $templates->buildSnapshot($service, $event),
            createdBy: $actor->id,
        );

        if ($outboxId === null) {
            return $this->errorResponse(
                $request,
                'Pesan ini sudah pernah dibuat untuk tiket ini. Gunakan Kirim ulang bila gagal.',
                'wa_ticket',
                $redirectParams,
            );
        }

        $notice = 'Pesan "'.$event->label().'" dimasukkan ke antrean WhatsApp.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $outboxId, 'message' => $notice], 201);
        }

        return redirect()
            ->route('services.show', $redirectParams)
            ->with('status', $notice);
    }

    public function sendContact(
        SendWaContactRequest $request,
        Service $service,
        WaOutbox $outbox,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        Gate::authorize('operate', $service);

        $redirectParams = $this->serviceRouteParams($request, $service);
        $settings = $outbox->getSettings();

        if ($settings->test_mode && ($settings->test_number === null || trim($settings->test_number) === '')) {
            return $this->errorResponse(
                $request,
                'Mode uji aktif tetapi nomor uji belum diatur di Pengaturan.',
                'wa_contact',
                $redirectParams,
            );
        }

        $service->loadMissing('customer');
        $phone = (string) ($service->customer?->normalized_phone ?: $service->customer?->phone ?: '');
        $customerName = (string) ($service->customer?->name ?? '');
        $text = (string) $request->validated('text');

        $outboxId = $outbox->enqueueContactMessage(
            serviceId: $service->id,
            recipientPhone: $phone,
            recipientName: $customerName,
            text: $text,
            createdBy: $actor->id,
        );

        if ($outboxId === null) {
            return $this->errorResponse(
                $request,
                'Pesan dengan isi yang sama sudah pernah dikirim untuk tiket ini. Ubah teksnya atau gunakan Kirim ulang bila gagal.',
                'wa_contact',
                $redirectParams,
            );
        }

        $notice = 'Pesan masuk antrean dan akan terkirim dalam beberapa detik.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $outboxId, 'message' => $notice], 201);
        }

        return redirect()
            ->route('services.show', $redirectParams)
            ->with('status', $notice);
    }

    public function retry(
        Request $request,
        WaOutboxMessage $message,
        WaOutbox $outbox,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        if ($message->service_id !== null) {
            $service = $message->service;
            if ($service === null) {
                abort(404, 'Service tidak ditemukan.');
            }
            Gate::authorize('operate', $service);
        } elseif (! $actor->isKepalaToko()) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $redirectToSettings = $request->input('redirect') === 'settings' || $message->service_id === null;

        if (! $outbox->retry($message->id)) {
            $error = 'Hanya pesan yang gagal yang bisa dikirim ulang.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $error], 409);
            }

            if ($redirectToSettings) {
                return redirect()->route('settings.index')->withErrors(['retry' => $error], 'wa_outbox');
            }

            return redirect()
                ->route('services.show', $this->serviceRouteParams($request, $message->service))
                ->withErrors(['retry' => $error], 'wa_ticket');
        }

        $notice = 'Pesan dimasukkan ulang ke antrean.';
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $notice]);
        }

        if ($redirectToSettings) {
            return redirect()->route('settings.index')->with('status', $notice);
        }

        return redirect()
            ->route('services.show', $this->serviceRouteParams($request, $message->service))
            ->with('status', $notice);
    }

    /**
     * @return array<string, mixed>
     */
    private function serviceRouteParams(Request $request, Service $service): array
    {
        $rawBack = $request->input('back');
        $back = is_scalar($rawBack) ? BackUrl::sanitize((string) $rawBack) : null;
        $params = ['service' => $service];

        if ($back !== null && $back !== BackUrl::DEFAULT_SERVICES_PATH) {
            $params['back'] = $back;
        }

        return $params;
    }

    /**
     * @param  array<string, mixed>  $redirectParams
     */
    private function errorResponse(
        Request $request,
        string $message,
        string $errorBag,
        array $redirectParams,
    ): RedirectResponse|JsonResponse {
        if ($request->expectsJson()) {
            return response()->json(['error' => $message], 409);
        }

        return redirect()
            ->route('services.show', $redirectParams)
            ->withInput()
            ->withErrors(['message' => $message], $errorBag);
    }
}
