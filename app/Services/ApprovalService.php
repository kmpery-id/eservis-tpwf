<?php

namespace App\Services;

use App\Enums\ApprovalSource;
use App\Enums\ApprovalStatus;
use App\Enums\ItemType;
use App\Enums\ServiceStatus;
use App\Models\CustomerApproval;
use App\Models\CustomerApprovalItem;
use App\Models\Diagnosis;
use App\Models\Service;
use App\Models\ServiceItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ApprovalService
{
    /**
     * @var list<ApprovalStatus>
     */
    public const array DECISIONS = [
        ApprovalStatus::APPROVED,
        ApprovalStatus::REJECTED,
        ApprovalStatus::REVISION_REQUESTED,
    ];

    public function __construct(
        private readonly ServiceStatusService $statusService,
    ) {}

    /**
     * Catat keputusan approval pelanggan oleh peran kantor (pemilik tiket atau Kepala Toko).
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Service $service, User $actor, array $data): CustomerApproval
    {
        $response = Gate::forUser($actor)->inspect('operate', $service);
        if ($response->denied()) {
            throw new AuthorizationException($response->message() ?: 'Akses tidak diizinkan.');
        }

        return $this->recordWithSource(
            service: $service,
            actor: $actor,
            data: $data,
            source: ApprovalSource::ADMIN,
        );
    }

    /**
     * @var list<ApprovalStatus>
     */
    public const array CUSTOMER_DECISIONS = [
        ApprovalStatus::APPROVED,
        ApprovalStatus::REJECTED,
    ];

    public const string DEFAULT_CUSTOMER_TRACKING_NOTE = 'Keputusan pelanggan melalui halaman tracking.';

    /**
     * Catat keputusan pelanggan dari halaman tracking publik (hanya APPROVED|REJECTED).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordCustomerDecision(Service $service, array $data): CustomerApproval
    {
        $rawStatus = $data['status'] ?? null;
        $decision = $rawStatus instanceof ApprovalStatus
            ? $rawStatus
            : (is_scalar($rawStatus) ? ApprovalStatus::tryFrom(trim((string) $rawStatus)) : null);

        if ($decision === null || ! in_array($decision, self::CUSTOMER_DECISIONS, true)) {
            throw ValidationException::withMessages([
                'status' => 'Keputusan approval tidak valid.',
            ])->errorBag('approval');
        }

        $actor = $service->creator ?? User::query()->findOrFail($service->created_by);
        $note = $this->normalizeOptional($data['note'] ?? null) ?? self::DEFAULT_CUSTOMER_TRACKING_NOTE;
        $historyNote = $decision === ApprovalStatus::APPROVED
            ? 'Pelanggan menyetujui pengajuan melalui tracking.'
            : 'Pelanggan menolak pengajuan melalui tracking.';

        return $this->recordWithSource(
            service: $service,
            actor: $actor,
            data: [
                'status' => $decision->value,
                'note' => $note,
            ],
            source: ApprovalSource::CUSTOMER_TRACKING,
            historyNote: $historyNote,
            conflictErrors: true,
        );
    }

    /**
     * Inti transaksi append-only pencatatan approval yang dipakai ulang oleh Admin (T09)
     * maupun keputusan pelanggan lewat halaman tracking publik (T12).
     *
     * @param  array<string, mixed>  $data
     */
    public function recordWithSource(
        Service $service,
        User $actor,
        array $data,
        ApprovalSource $source,
        ?string $historyNote = null,
        bool $conflictErrors = false,
    ): CustomerApproval {
        $decision = $this->parseDecision($data['status'] ?? null);
        $note = $this->normalizeOptional($data['note'] ?? null);
        $itemIds = $this->parseItemIds($data['item_ids'] ?? null);
        $hasExplicitIds = $itemIds !== null && count($itemIds) > 0;

        // Seluruh validasi + penulisan dilakukan DI DALAM satu transaksi dengan kunci baris tiket (lockForUpdate)
        // agar dua keputusan yang masuk bersamaan (Admin + tracking publik, atau klik ganda) tidak sama-sama lolos
        // dan menghasilkan dua approval untuk proposal yang sama.
        return DB::transaction(function () use ($service, $actor, $decision, $note, $source, $itemIds, $hasExplicitIds, $historyNote, $conflictErrors): CustomerApproval {
            $freshService = Service::query()->lockForUpdate()->find($service->id);
            if ($freshService === null) {
                throw new NotFoundHttpException('Service tidak ditemukan.');
            }

            if ($freshService->status !== ServiceStatus::MENUNGGU_PERSETUJUAN) {
                if ($conflictErrors) {
                    throw new ConflictHttpException('Pengajuan ini sudah diputuskan atau tidak lagi menunggu konfirmasi.');
                }

                throw ValidationException::withMessages([
                    'approval' => 'Approval pelanggan hanya dapat dicatat setelah estimasi disiapkan.',
                ])->errorBag('approval');
            }

            $itemQuery = ServiceItem::query()
                ->where('service_id', $freshService->id)
                ->where('approval_status', ApprovalStatus::PENDING)
                ->orderBy('created_at')
                ->orderBy('id')
                ->lockForUpdate();

            if ($hasExplicitIds) {
                $itemQuery->whereIn('id', $itemIds);
            }

            $items = $itemQuery->get();

            if ($items->isEmpty()) {
                if ($conflictErrors) {
                    throw new ConflictHttpException('Tidak ada pengajuan pending yang dapat diputuskan.');
                }

                throw ValidationException::withMessages([
                    'approval' => $hasExplicitIds
                        ? 'Tidak ada item yang dapat dicatat approval-nya.'
                        : 'Tidak ada proposal pending untuk dicatat approval-nya.',
                ])->errorBag('approval');
            }

            $totalServiceCost = (int) $items
                ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE)
                ->sum(static fn (ServiceItem $item): int => (int) ($item->subtotal ?? 0));

            $proposalSnapshot = $this->buildProposalSnapshot($freshService, $items);

            $existingCount = CustomerApproval::query()
                ->where('service_id', $freshService->id)
                ->lockForUpdate()
                ->count();

            $approvalCode = 'APP-'.($existingCount + 1);

            $approval = CustomerApproval::query()->create([
                'service_id' => $freshService->id,
                'approval_code' => $approvalCode,
                'status' => $decision,
                'note' => $note,
                'proposal_snapshot_json' => $proposalSnapshot,
                'total_service_cost_snapshot' => $totalServiceCost,
                'confirmed_by' => $actor->id,
                'confirmation_source' => $source,
                'confirmed_at' => now(),
            ]);

            $shouldLock = $source === ApprovalSource::CUSTOMER_TRACKING
                || $decision !== ApprovalStatus::REVISION_REQUESTED;

            foreach ($items as $item) {
                $isService = $item->item_type === ItemType::SERVICE;

                CustomerApprovalItem::query()->create([
                    'approval_id' => $approval->id,
                    'service_item_id' => $item->id,
                    'item_type_snapshot' => $item->item_type,
                    'item_name_snapshot' => $item->item_name,
                    'qty_snapshot' => $item->qty,
                    'description_snapshot' => $item->description,
                    'unit_price_snapshot' => $isService ? $item->unit_price : null,
                    'subtotal_snapshot' => $isService ? $item->subtotal : null,
                    'decision' => $decision,
                ]);

                $item->forceFill([
                    'approval_status' => $decision,
                    'is_locked' => $shouldLock,
                ]);
                $item->save();
            }

            $nextStatus = match ($decision) {
                ApprovalStatus::APPROVED => ServiceStatus::PROSES,
                ApprovalStatus::REJECTED => ServiceStatus::DITOLAK_PELANGGAN,
                ApprovalStatus::REVISION_REQUESTED => ServiceStatus::MENUNGGU_REVIEW_ADMIN,
            };

            $resolvedHistoryNote = $historyNote ?? "Approval pelanggan dicatat: {$decision->value}.";

            $this->statusService->transition(
                service: $freshService,
                toStatus: $nextStatus,
                note: $resolvedHistoryNote,
                actor: $actor,
            );

            return $approval->refresh()->load(['items', 'confirmer']);
        });
    }

    /**
     * Format snapshot pengajuan identik dengan `buildApprovalSnapshot` di aplikasi asli.
     *
     * @param  Collection<int, ServiceItem>  $items
     * @return array<string, mixed>
     */
    public function buildProposalSnapshot(Service $service, Collection $items): array
    {
        $diagnoses = Diagnosis::query()
            ->where('service_id', $service->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $componentItems = $items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::COMPONENT)
            ->values();

        $serviceItems = $items
            ->filter(static fn (ServiceItem $item): bool => $item->item_type === ItemType::SERVICE)
            ->values();

        return [
            'diagnoses' => $diagnoses->map(static fn (Diagnosis $row): array => [
                'id' => $row->id,
                'diagnosis' => $row->diagnosis,
                'damage_found' => $row->damage_found,
                'recommended_action' => $row->recommended_action,
                'technician_note' => $row->technician_note,
                'submission_status' => $row->submission_status->value,
            ])->all(),
            'components' => $componentItems->map(static fn (ServiceItem $item): array => [
                'id' => $item->id,
                'diagnosis_id' => $item->diagnosis_id,
                'item_name' => $item->item_name,
                'qty' => $item->qty,
                'description' => $item->description,
            ])->all(),
            'serviceFees' => $serviceItems->map(static fn (ServiceItem $item): array => [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'qty' => $item->qty,
                'unit_price' => $item->unit_price,
                'subtotal' => $item->subtotal,
                'description' => $item->description,
            ])->all(),
            'totalServiceCost' => (int) $serviceItems->sum(
                static fn (ServiceItem $item): int => (int) ($item->subtotal ?? 0),
            ),
            'intakeEstimatedCost' => (int) ($service->estimated_cost ?? 0),
            'estimatedCompletion' => $service->estimated_completion,
            'capturedAt' => now()->toISOString(),
        ];
    }

    private function parseDecision(mixed $value): ApprovalStatus
    {
        $resolved = $value instanceof ApprovalStatus
            ? $value
            : (is_scalar($value) ? ApprovalStatus::tryFrom(trim((string) $value)) : null);

        if ($resolved === null || ! in_array($resolved, self::DECISIONS, true)) {
            throw ValidationException::withMessages([
                'status' => 'Keputusan approval tidak valid.',
            ])->errorBag('approval');
        }

        return $resolved;
    }

    private function normalizeOptional(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return list<int>|null
     */
    private function parseItemIds(mixed $raw): ?array
    {
        if ($raw === null || $raw === []) {
            return null;
        }

        if (! is_array($raw)) {
            throw ValidationException::withMessages([
                'item_ids' => 'Daftar item approval tidak valid.',
            ])->errorBag('approval');
        }

        $ids = [];
        foreach ($raw as $entry) {
            if (is_int($entry) && $entry > 0) {
                $ids[] = $entry;
            } elseif (is_scalar($entry) && preg_match('/^\d+$/', trim((string) $entry)) === 1) {
                $parsed = (int) trim((string) $entry);
                if ($parsed > 0) {
                    $ids[] = $parsed;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
