<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\DiagnosisSubmission;
use App\Enums\ItemType;
use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class EstimateService
{
    public function __construct(
        private readonly ServiceFeeGuard $feeGuard,
        private readonly ServiceStatusService $statusService,
    ) {}

    /**
     * Tambah kebutuhan komponen (tanpa harga) atau biaya jasa pada tiket.
     *
     * @param  array<string, mixed>  $data
     */
    public function addItem(Service $service, User $actor, array $data): ServiceItem
    {
        if ($actor->isTechnician()) {
            throw new AuthorizationException('Teknisi hanya menangani diagnosis dan progress pengerjaan.');
        }

        $this->authorizeOperator($actor, $service);

        $rawType = $data['item_type'] ?? null;
        $itemType = $rawType instanceof ItemType
            ? $rawType
            : (is_scalar($rawType) ? ItemType::tryFrom(trim((string) $rawType)) : null);

        if ($itemType === null) {
            throw ValidationException::withMessages([
                'item_type' => 'Jenis item estimasi tidak valid.',
            ])->errorBag('estimate');
        }

        $itemName = is_scalar($data['item_name'] ?? null)
            ? trim((string) $data['item_name'])
            : '';

        if (mb_strlen($itemName) < 2) {
            throw ValidationException::withMessages([
                'item_name' => 'Nama item wajib diisi minimal 2 karakter.',
            ])->errorBag('estimate');
        }

        $description = $this->normalizeOptional($data['description'] ?? null);
        $qty = $this->parsePositiveQty($data['qty'] ?? null);
        $diagnosisId = $this->parseOptionalId($data['diagnosis_id'] ?? null);

        $unitPrice = null;
        if ($itemType === ItemType::SERVICE) {
            $unitPrice = $this->parseRequiredUnitPrice($data);
            $this->feeGuard->assertMutable($service, 'estimate');
        }

        if ($itemType === ItemType::COMPONENT && $diagnosisId === null) {
            throw ValidationException::withMessages([
                'diagnosis_id' => 'Komponen wajib dikaitkan dengan diagnosis.',
            ])->errorBag('estimate');
        }

        if ($diagnosisId !== null) {
            $diagnosis = Diagnosis::query()
                ->where('id', $diagnosisId)
                ->where('service_id', $service->id)
                ->first();

            if ($diagnosis === null) {
                throw ValidationException::withMessages([
                    'diagnosis_id' => 'Diagnosis tidak sesuai dengan service.',
                ])->errorBag('estimate');
            }

            if (
                $itemType === ItemType::COMPONENT
                && ! in_array($diagnosis->submission_status, [DiagnosisSubmission::SUBMITTED, DiagnosisSubmission::REVIEWED], true)
            ) {
                throw ValidationException::withMessages([
                    'diagnosis_id' => 'Komponen hanya dapat ditambahkan setelah diagnosis diajukan teknisi.',
                ])->errorBag('estimate');
            }
        }

        $freshService = Service::query()->find($service->id);
        if ($freshService === null) {
            throw new NotFoundHttpException('Service tidak ditemukan.');
        }

        if ($itemType === ItemType::COMPONENT && ServiceStatusService::isTerminal($freshService->status)) {
            throw ValidationException::withMessages([
                'estimate' => 'Tiket selesai tidak dapat ditambahkan komponen.',
            ])->errorBag('estimate');
        }

        $resolvedUnitPrice = $itemType === ItemType::SERVICE ? $unitPrice : null;
        $resolvedSubtotal = $itemType === ItemType::SERVICE ? $qty * $resolvedUnitPrice : null;
        $createdByRole = $actor->isOffice() ? Role::ADMIN_SERVICE : $actor->role;

        return DB::transaction(function () use (
            $freshService,
            $diagnosisId,
            $itemType,
            $itemName,
            $description,
            $qty,
            $resolvedUnitPrice,
            $resolvedSubtotal,
            $createdByRole,
        ): ServiceItem {
            $item = ServiceItem::query()->create([
                'service_id' => $freshService->id,
                'diagnosis_id' => $diagnosisId,
                'item_type' => $itemType,
                'item_name' => $itemName,
                'description' => $description,
                'qty' => $qty,
                'unit_price' => $resolvedUnitPrice,
                'subtotal' => $resolvedSubtotal,
                'created_by_role' => $createdByRole,
                'approval_status' => ApprovalStatus::PENDING,
                'is_locked' => false,
            ]);

            return $item->refresh();
        });
    }

    /**
     * Revisi item biaya jasa: kembalikan ke PENDING, buka kunci, dan tiket kembali ke MENUNGGU_PERSETUJUAN.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateServiceFee(?ServiceItem $item, User $actor, array $data): ServiceItem
    {
        if ($item === null) {
            throw new NotFoundHttpException('Item jasa tidak ditemukan.');
        }

        $item->loadMissing('service');
        $service = $item->service;
        if ($service === null) {
            throw new NotFoundHttpException('Item jasa tidak ditemukan.');
        }

        $this->authorizeOperator($actor, $service);

        if ($item->item_type !== ItemType::SERVICE) {
            throw ValidationException::withMessages([
                'estimate' => 'Hanya item jasa yang dapat direvisi Admin Service.',
            ])->errorBag('estimate');
        }

        $this->feeGuard->assertMutable($service, 'estimate');

        if ($item->is_locked && $item->approval_status !== ApprovalStatus::REVISION_REQUESTED) {
            throw ValidationException::withMessages([
                'estimate' => 'Item jasa yang sudah final tidak dapat direvisi.',
            ])->errorBag('estimate');
        }

        $itemName = is_scalar($data['item_name'] ?? null)
            ? trim((string) $data['item_name'])
            : '';

        if (mb_strlen($itemName) < 2) {
            throw ValidationException::withMessages([
                'item_name' => 'Nama item wajib diisi minimal 2 karakter.',
            ])->errorBag('estimate');
        }

        $description = $this->normalizeOptional($data['description'] ?? null);
        $qty = $this->parsePositiveQty($data['qty'] ?? null);
        $unitPrice = $this->parseRequiredUnitPrice($data);
        $subtotal = $qty * $unitPrice;

        return DB::transaction(function () use ($item, $service, $actor, $itemName, $description, $qty, $unitPrice, $subtotal): ServiceItem {
            $item->forceFill([
                'item_name' => $itemName,
                'description' => $description,
                'qty' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $subtotal,
                'approval_status' => ApprovalStatus::PENDING,
                'is_locked' => false,
            ]);
            $item->save();

            // Keputusan orkestrator (DECISIONS D-12): bila masih ada diagnosis SUBMITTED yang BELUM disiapkan estimasinya,
            // mengubah biaya jasa tidak boleh melompati langkah "Siapkan Approval" (aplikasi asli melompatinya sehingga
            // diagnosis tertinggal SUBMITTED). Siklus revisi (diagnosis sudah REVIEWED) tetap kembali ke MENUNGGU_PERSETUJUAN.
            $awaitingPrepare = Diagnosis::query()
                ->where('service_id', $service->id)
                ->where('submission_status', DiagnosisSubmission::SUBMITTED)
                ->exists();

            if ($awaitingPrepare) {
                $service->touch();
            } else {
                $this->statusService->transition(
                    service: $service,
                    toStatus: ServiceStatus::MENUNGGU_PERSETUJUAN,
                    note: 'Admin Service merevisi estimasi biaya jasa.',
                    actor: $actor,
                );
            }

            return $item->refresh();
        });
    }

    /**
     * Hapus item estimasi yang masih PENDING, tidak terkunci, dan belum pernah masuk histori approval.
     */
    public function deleteItem(?ServiceItem $item, User $actor): void
    {
        if ($item === null) {
            throw new NotFoundHttpException('Item estimasi tidak ditemukan.');
        }

        $item->loadMissing('service');
        $service = $item->service;
        if ($service === null) {
            throw new NotFoundHttpException('Item estimasi tidak ditemukan.');
        }

        $this->authorizeOperator($actor, $service);

        $hasApprovalHistory = $item->approvalItems()->exists();

        if (
            $item->is_locked
            || $hasApprovalHistory
            || $item->approval_status !== ApprovalStatus::PENDING
        ) {
            throw ValidationException::withMessages([
                'estimate' => 'Item yang sudah masuk histori approval tidak dapat dihapus.',
            ])->errorBag('estimate');
        }

        if ($item->item_type === ItemType::SERVICE) {
            $this->feeGuard->assertMutable($service, 'estimate');
        } else {
            $freshService = Service::query()->find($service->id);
            if ($freshService === null || ServiceStatusService::isTerminal($freshService->status)) {
                throw ValidationException::withMessages([
                    'estimate' => 'Komponen pada tiket selesai tidak dapat dihapus.',
                ])->errorBag('estimate');
            }
        }

        DB::transaction(function () use ($item, $service, $actor): void {
            $label = $item->item_type === ItemType::COMPONENT
                ? 'Kebutuhan komponen'
                : 'Biaya jasa';
            $itemName = $item->item_name;

            $item->delete();

            $freshService = Service::query()->findOrFail($service->id);
            $freshService->updated_at = now();
            $freshService->save();

            $this->statusService->recordHistory(
                service: $freshService,
                status: $freshService->status,
                note: "{$label} dihapus: {$itemName}.",
                actor: $actor,
            );
        });
    }

    /**
     * Siapkan estimasi dari diagnosis SUBMITTED -> REVIEWED dan tiket -> MENUNGGU_PERSETUJUAN.
     */
    public function prepare(?Diagnosis $diagnosis, User $actor): Diagnosis
    {
        if ($diagnosis === null) {
            throw new NotFoundHttpException('Diagnosis tidak ditemukan.');
        }

        $diagnosis->loadMissing('service');
        $service = $diagnosis->service;
        if ($service === null) {
            throw new NotFoundHttpException('Diagnosis tidak ditemukan.');
        }

        $this->authorizeOperator($actor, $service);

        // Validasi + penulisan di DALAM satu transaksi dengan kunci baris (cegah klik ganda / permintaan bersamaan).
        return DB::transaction(function () use ($diagnosis, $service, $actor): Diagnosis {
            $lockedService = Service::query()->lockForUpdate()->find($service->id);
            $lockedDiagnosis = Diagnosis::query()->lockForUpdate()->find($diagnosis->id);
            if ($lockedService === null || $lockedDiagnosis === null) {
                throw new NotFoundHttpException('Diagnosis tidak ditemukan.');
            }

            if ($lockedDiagnosis->submission_status !== DiagnosisSubmission::SUBMITTED) {
                throw ValidationException::withMessages([
                    'estimate' => 'Hanya diagnosis SUBMITTED yang dapat disiapkan estimasinya.',
                ])->errorBag('estimate');
            }

            $pendingServiceFeeCount = ServiceItem::query()
                ->where('service_id', $lockedService->id)
                ->where('item_type', ItemType::SERVICE)
                ->where('approval_status', ApprovalStatus::PENDING)
                ->count();

            if ($pendingServiceFeeCount <= 0) {
                throw ValidationException::withMessages([
                    'estimate' => 'Tambahkan minimal satu biaya jasa sebelum menyiapkan estimasi.',
                ])->errorBag('estimate');
            }

            $lockedDiagnosis->forceFill([
                'submission_status' => DiagnosisSubmission::REVIEWED,
                'reviewed_at' => now(),
            ]);
            $lockedDiagnosis->save();

            $this->statusService->transition(
                service: $lockedService,
                toStatus: ServiceStatus::MENUNGGU_PERSETUJUAN,
                note: 'Admin Service menyiapkan estimasi biaya jasa.',
                actor: $actor,
            );

            return $lockedDiagnosis->refresh();
        });
    }

    private function authorizeOperator(User $actor, Service $service): void
    {
        $response = Gate::forUser($actor)->inspect('operate', $service);
        if ($response->denied()) {
            throw new AuthorizationException($response->message() ?: 'Akses tidak diizinkan.');
        }
    }

    private function normalizeOptional(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function parseOptionalId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_scalar($value) && ctype_digit(trim((string) $value))) {
            $parsed = (int) trim((string) $value);

            return $parsed > 0 ? $parsed : null;
        }

        return null;
    }

    private function parsePositiveQty(mixed $value): int
    {
        if (is_int($value) && $value >= 1) {
            return $value;
        }

        if (is_scalar($value) && preg_match('/^\d+$/', trim((string) $value)) === 1) {
            $parsed = (int) trim((string) $value);
            if ($parsed >= 1) {
                return $parsed;
            }
        }

        throw ValidationException::withMessages([
            'qty' => 'Jumlah minimal 1.',
        ])->errorBag('estimate');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function parseRequiredUnitPrice(array $data): int
    {
        if (! array_key_exists('unit_price', $data) || $data['unit_price'] === null || $data['unit_price'] === '') {
            throw ValidationException::withMessages([
                'unit_price' => 'Biaya jasa wajib memiliki unit price.',
            ])->errorBag('estimate');
        }

        $raw = $data['unit_price'];

        if (is_int($raw)) {
            $parsed = $raw;
        } elseif (is_scalar($raw) && preg_match('/^-?\d+$/', trim((string) $raw)) === 1) {
            $parsed = (int) trim((string) $raw);
        } else {
            throw ValidationException::withMessages([
                'unit_price' => 'Harga jasa harus berupa angka bulat.',
            ])->errorBag('estimate');
        }

        if ($parsed < 0) {
            throw ValidationException::withMessages([
                'unit_price' => 'Harga jasa tidak boleh negatif.',
            ])->errorBag('estimate');
        }

        return $parsed;
    }
}
