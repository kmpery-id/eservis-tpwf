@php
    use App\Services\ServiceStatusService;
    use App\Support\ActorLabel;
    use App\Support\Format;
    use App\Support\StatusLabel;

    $photoAnchor = [];
    foreach ($timeline as $index => $item) {
        $statusKey = $item->status->value;
        if (isset($photoActivitiesByStatus[$statusKey]) && $photoActivitiesByStatus[$statusKey]->isNotEmpty()) {
            $photoAnchor[$statusKey] = $index;
        }
    }

    $lastIndex = $timeline->count() - 1;
@endphp

<div class="info-section status-flow-section" x-data="statusTimeline()">
    <div class="status-flow-heading">
        <h3>Riwayat Status</h3>
        <div class="status-flow-tools">
            <span>{{ $timeline->count() }} perubahan</span>
            <button
                aria-label="Geser riwayat ke kiri"
                type="button"
                :disabled="edges.start"
                @click="scrollByStep(-1)"
            >&lsaquo;</button>
            <button
                aria-label="Geser riwayat ke kanan"
                type="button"
                :disabled="edges.end"
                @click="scrollByStep(1)"
            >&rsaquo;</button>
        </div>
    </div>

    <div
        class="status-flow-wrap"
        :class="{ 'has-start-fade': !edges.start, 'has-end-fade': !edges.end }"
    >
        <ol class="status-flow" x-ref="rail" @scroll="updateEdges()">
            @foreach ($timeline as $index => $item)
                @php
                    $statusValue = $item->status->value;
                    $statusLabel = StatusLabel::text($item->status);
                    $isLatest = $index === $lastIndex;
                    $actorText = ActorLabel::timelineActor($item->changer, $service->creator);
                    $durationLabel = Format::durationText($item->duration_minutes);
                    $linkedActivities = ($photoAnchor[$statusValue] ?? null) === $index
                        ? ($photoActivitiesByStatus[$statusValue] ?? collect())
                        : collect();
                @endphp

                <li
                    @if ($isLatest) aria-current="step" @endif
                    class="status-flow-item status-tone-{{ ServiceStatusService::tone($item->status) }}{{ $isLatest ? ' is-latest' : '' }}"
                >
                    <div class="status-flow-arrow">
                        <div class="status-flow-title">
                            <strong>{{ $statusLabel }}</strong>
                            @if ($isLatest)
                                <span class="status-flow-latest">Terbaru</span>
                            @endif
                        </div>

                        <small class="status-flow-meta">
                            <time datetime="{{ $item->created_at?->toIso8601String() }}">{{ Format::shortDateText($item->created_at) }}</time>@if ($actorText !== '') · {{ $actorText }}@endif
                        </small>

                        @if ($item->note)
                            <p class="status-flow-note">{{ $item->note }}</p>
                        @endif

                        @if ($durationLabel !== '')
                            <span class="status-flow-duration">Estimasi menunggu {{ $durationLabel }}</span>
                        @endif

                        @if ($linkedActivities->isNotEmpty())
                            <div class="status-flow-photos" aria-label="Foto {{ $statusLabel }}">
                                @foreach ($linkedActivities as $activity)
                                    @foreach ($activity->photos as $photoIndex => $photo)
                                        @php
                                            $photoUrl = route('photos.show', $photo->public_token);
                                        @endphp
                                        <button
                                            aria-label="Buka foto {{ $statusLabel }} {{ $photoIndex + 1 }}: {{ $activity->note }}"
                                            title="{{ $activity->note }}"
                                            type="button"
                                            @click="$dispatch('open-photo-preview', { url: @js($photoUrl), note: @js($activity->note) })"
                                        >
                                            <img alt="" src="{{ $photoUrl }}">
                                        </button>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</div>
