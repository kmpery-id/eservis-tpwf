@php
    use App\Support\Format;
    use App\Support\ReviewMeta;

    $review = $tracking['review'] ?? null;
    $canSubmitReview = ! empty($tracking['canReview']) && $hasValidToken;
    $shouldStartPinned = $canSubmitReview || $reviewJustSubmitted;

    $initialRating = (int) old('rating', 0);
    $initialResolution = (string) old('resolution', '');
    $initialAdminService = (string) old('admin_service', old('adminService', ''));
    $initialComment = (string) old('comment', '');
    $initialReviewError = $reviewError !== ''
        ? $reviewError
        : ($errors->review->any() ? (string) $errors->review->first() : '');
@endphp

<div
    x-data="trackingReviewCard({
        pinned: @js($shouldStartPinned),
        rating: @js($initialRating),
        resolution: @js($initialResolution),
        adminService: @js($initialAdminService),
        comment: @js($initialComment),
        initialError: @js($initialReviewError),
        maxLength: @js(ReviewMeta::COMMENT_MAX_LENGTH),
    })"
    @keydown.escape.window="if (overlayPinned) dismissOverlay()"
    :class="overlayPinned ? 'tracking-review-overlay' : ''"
    :role="overlayPinned ? 'dialog' : null"
    :aria-modal="overlayPinned ? 'true' : null"
    :aria-label="overlayPinned ? 'Ulasan layanan' : null"
>
    <div
        class="tracking-card tracking-review-card"
        :class="{ 'is-pinned': overlayPinned }"
    >
        @if ($shouldStartPinned)
            <button
                aria-label="Tutup, pindahkan ulasan ke bawah"
                class="tracking-review-close"
                type="button"
                x-show="overlayPinned"
                @click="dismissOverlay()"
            >
                <x-icon name="X" :size="16" />
            </button>
            <span class="tracking-review-eyebrow" x-show="overlayPinned">Servis selesai</span>
        @endif

        @if ($review !== null)
            <h3>Ulasan Layanan</h3>
            @php
                $resolutionBadge = ReviewMeta::resolutionBadge($review['resolution'] ?? null);
                $adminServiceBadge = ReviewMeta::adminServiceBadge($review['adminService'] ?? null);
            @endphp
            <div class="tracking-review-result">
                <div class="tracking-review-score">
                    <x-star-rating :rating="(int) $review['rating']" :size="20" />
                    <strong>{{ ReviewMeta::ratingLabel((int) $review['rating']) }}</strong>
                </div>
                @if ($resolutionBadge !== null)
                    <div class="tracking-review-resolution">
                        <span>Masalah perangkat:</span>
                        <span class="choice-badge tone-{{ $resolutionBadge['tone'] }}">{{ $resolutionBadge['label'] }}</span>
                    </div>
                @endif
                @if ($adminServiceBadge !== null)
                    <div class="tracking-review-resolution">
                        <span>Pelayanan admin:</span>
                        <span class="choice-badge tone-{{ $adminServiceBadge['tone'] }}">{{ $adminServiceBadge['label'] }}</span>
                    </div>
                @endif
                @if (($review['comment'] ?? '') !== '')
                    <p>“{{ $review['comment'] }}”</p>
                @endif
                <small>Dikirim {{ Format::dateText($review['createdAt'] ?? null) }} · Terima kasih atas ulasan Anda.</small>
            </div>
        @elseif ($canSubmitReview)
            <h3 x-text="overlayPinned ? 'Bagaimana layanan kami?' : 'Ulasan Layanan'">Bagaimana layanan kami?</h3>

            <form
                class="tracking-review-form"
                method="POST"
                action="{{ route('tracking.review', ['serviceCode' => $tracking['serviceCode']]) }}"
                @submit="handleSubmit($event)"
            >
                @csrf
                <input type="hidden" name="token" value="{{ $validToken }}">
                <input type="hidden" name="resolution" :value="selectedResolution" value="{{ $initialResolution }}">
                <input type="hidden" name="admin_service" :value="selectedAdminService" value="{{ $initialAdminService }}">

                <p class="muted" x-text="overlayPinned ? 'Perangkat Anda sudah selesai diservis. Bantu kami dengan penilaian singkat.' : 'Bagaimana pengalaman Anda dengan layanan servis kami?'">
                    Perangkat Anda sudah selesai diservis. Bantu kami dengan penilaian singkat.
                </p>

                <div @rating-change="pickRating($event.detail.value)">
                    <x-star-rating
                        :interactive="true"
                        name="rating"
                        :rating="$initialRating"
                    />
                </div>

                <div class="choice-question" x-show="selectedRating > 0" @if ($initialRating === 0) x-cloak @endif>
                    <span class="choice-question-label">{{ ReviewMeta::RESOLUTION_QUESTION }}</span>
                    <div class="choice-options" role="radiogroup" aria-label="{{ ReviewMeta::RESOLUTION_QUESTION }}">
                        @foreach (ReviewMeta::RESOLUTION_OPTIONS as $opt)
                            <button
                                type="button"
                                role="radio"
                                class="choice-option{{ $initialResolution === $opt['value'] ? ' is-selected tone-'.$opt['tone'] : '' }}"
                                :aria-checked="(selectedResolution === @js($opt['value'])).toString()"
                                :class="selectedResolution === @js($opt['value']) ? 'choice-option is-selected tone-{{ $opt['tone'] }}' : 'choice-option'"
                                :disabled="reviewSaving"
                                @click="pickResolution(@js($opt['value']))"
                            >{{ $opt['label'] }}</button>
                        @endforeach
                    </div>
                </div>

                <div class="choice-question" x-show="selectedRating > 0 && selectedResolution !== ''" @if ($initialRating === 0 || $initialResolution === '') x-cloak @endif>
                    <span class="choice-question-label">{{ ReviewMeta::ADMIN_SERVICE_QUESTION }}</span>
                    <div class="choice-options" role="radiogroup" aria-label="{{ ReviewMeta::ADMIN_SERVICE_QUESTION }}">
                        @foreach (ReviewMeta::ADMIN_SERVICE_OPTIONS as $opt)
                            <button
                                type="button"
                                role="radio"
                                class="choice-option{{ $initialAdminService === $opt['value'] ? ' is-selected tone-'.$opt['tone'] : '' }}"
                                :aria-checked="(selectedAdminService === @js($opt['value'])).toString()"
                                :class="selectedAdminService === @js($opt['value']) ? 'choice-option is-selected tone-{{ $opt['tone'] }}' : 'choice-option'"
                                :disabled="reviewSaving"
                                @click="pickAdminService(@js($opt['value']))"
                            >{{ $opt['label'] }}</button>
                        @endforeach
                    </div>
                </div>

                <label>Komentar optional
                    <textarea
                        maxlength="{{ ReviewMeta::COMMENT_MAX_LENGTH }}"
                        name="comment"
                        placeholder="Ceritakan pengalaman Anda (optional)"
                        x-model="commentText"
                        @input="clearError()"
                    >{{ $initialComment }}</textarea>
                    <small class="tracking-review-counter" x-text="`${commentText.length}/${maxLength}`">{{ mb_strlen($initialComment) }}/{{ ReviewMeta::COMMENT_MAX_LENGTH }}</small>
                </label>

                <p
                    class="error-text"
                    role="alert"
                    x-show="reviewErrorText !== ''"
                    x-text="reviewErrorText"
                    @if ($initialReviewError === '') x-cloak @endif
                >{{ $initialReviewError }}</p>

                <div class="tracking-approval-actions">
                    <button
                        class="primary-button"
                        type="submit"
                        :disabled="reviewSaving || !selectedRating || !selectedResolution || !selectedAdminService"
                        x-text="reviewSaving ? 'Mengirim...' : 'Kirim Ulasan'"
                    >Kirim Ulasan</button>
                </div>
                <small class="muted">Ulasan hanya dapat dikirim satu kali.</small>
            </form>
        @else
            <h3>Ulasan Layanan</h3>
            <p class="muted">Untuk memberi ulasan, buka tracking melalui link atau QR pada nota servis Anda.</p>
        @endif
    </div>
</div>
