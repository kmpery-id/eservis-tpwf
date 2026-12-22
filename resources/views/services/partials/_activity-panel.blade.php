@php
    use App\Support\ActorLabel;
    use App\Support\BackUrl;
    use App\Support\Format;

    $orderedActivities = $workActivities->reverse()->values();
    $activityRouteParams = ['service' => $service];
    if ($backUrl !== BackUrl::DEFAULT_SERVICES_PATH) {
        $activityRouteParams['back'] = $backUrl;
    }
    $openActivityUrl = route('services.show', array_merge($activityRouteParams, ['modal' => 'activity']));
@endphp

<section class="panel activity-panel">
    <div class="section-title compact-section-title">
        <div>
            <h3>{{ $isClaimTicket ? 'Aktivitas Claim Garansi' : 'Aktivitas Pengerjaan' }}</h3>
            <p class="muted">
                {{ $isClaimTicket
                    ? 'Catat perjalanan perangkat, mis. dikirim ke service center dan kembali dari service center. Tampil di tracking pelanggan.'
                    : 'Dokumentasi pekerjaan teknisi yang ditampilkan pada tracking pelanggan.' }}
            </p>
        </div>
        @if ($canAddWorkActivity)
            <a
                aria-controls="activity-modal"
                aria-haspopup="dialog"
                class="primary-button icon-button"
                href="{{ $openActivityUrl }}"
                @click.prevent="$dispatch('open-modal', 'activity-modal')"
            >
                <x-icon name="Camera" :size="15" />
                Tambah Aktivitas
            </a>
        @endif
    </div>

    @if ($orderedActivities->isNotEmpty())
        <div class="service-activity-list">
            @foreach ($orderedActivities as $activity)
                @php
                    $actor = ActorLabel::format($activity->creator, $service->creator);
                    $roleText = ActorLabel::roleLabel($actor['role']);
                    $durationLabel = Format::durationText($activity->duration_minutes);
                @endphp
                <article class="service-activity-item">
                    <div>
                        <strong>{{ $activity->note }}</strong>
                        <small>
                            @if ($durationLabel !== '')Durasi {{ $durationLabel }} · @endif{{ $roleText }} · {{ $actor['name'] }} · {{ Format::dateText($activity->created_at) }}
                        </small>
                    </div>
                    <div class="service-photo-grid">
                        @foreach ($activity->photos as $photo)
                            @php
                                $photoUrl = route('photos.show', $photo->public_token);
                            @endphp
                            <button
                                type="button"
                                @click="$dispatch('open-photo-preview', { url: @js($photoUrl), note: @js($activity->note) })"
                            >
                                <img alt="Foto aktivitas {{ $activity->note }}" src="{{ $photoUrl }}">
                            </button>
                        @endforeach
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <p class="empty-inline">Belum ada aktivitas pengerjaan dengan foto.</p>
    @endif
</section>
