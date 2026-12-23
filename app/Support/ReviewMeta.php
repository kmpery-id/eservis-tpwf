<?php

namespace App\Support;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;

final class ReviewMeta
{
    public const string RESOLUTION_QUESTION = 'Apakah masalah perangkat Anda sudah teratasi?';

    public const string ADMIN_SERVICE_QUESTION = 'Bagaimana pelayanan admin kami (keramahan & kejelasan informasi)?';

    public const int COMMENT_MAX_LENGTH = 500;

    /**
     * @var array<int, string>
     */
    public const array RATING_LABELS = [
        1 => 'Sangat kurang',
        2 => 'Kurang',
        3 => 'Cukup',
        4 => 'Baik',
        5 => 'Sangat baik',
    ];

    /**
     * @var list<array{value: string, label: string, shortLabel: string, tone: string}>
     */
    public const array RESOLUTION_OPTIONS = [
        ['value' => 'RESOLVED', 'label' => 'Ya, teratasi', 'shortLabel' => 'Teratasi', 'tone' => 'good'],
        ['value' => 'PARTIAL', 'label' => 'Sebagian', 'shortLabel' => 'Sebagian', 'tone' => 'fair'],
        ['value' => 'UNRESOLVED', 'label' => 'Belum', 'shortLabel' => 'Belum teratasi', 'tone' => 'poor'],
    ];

    /**
     * @var list<array{value: string, label: string, shortLabel: string, tone: string}>
     */
    public const array ADMIN_SERVICE_OPTIONS = [
        ['value' => 'GOOD', 'label' => 'Ramah & jelas', 'shortLabel' => 'Ramah & jelas', 'tone' => 'good'],
        ['value' => 'FAIR', 'label' => 'Cukup', 'shortLabel' => 'Cukup', 'tone' => 'fair'],
        ['value' => 'POOR', 'label' => 'Kurang', 'shortLabel' => 'Kurang', 'tone' => 'poor'],
    ];

    public static function ratingLabel(int $rating): string
    {
        return self::RATING_LABELS[$rating] ?? '';
    }

    /**
     * @return array{label: string, tone: string}|null
     */
    public static function resolutionBadge(ReviewResolution|string|null $value): ?array
    {
        $raw = $value instanceof ReviewResolution ? $value->value : $value;
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        foreach (self::RESOLUTION_OPTIONS as $option) {
            if ($option['value'] === $raw) {
                return ['label' => $option['shortLabel'], 'tone' => $option['tone']];
            }
        }

        return null;
    }

    /**
     * @return array{label: string, tone: string}|null
     */
    public static function adminServiceBadge(AdminServiceRating|string|null $value): ?array
    {
        $raw = $value instanceof AdminServiceRating ? $value->value : $value;
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        foreach (self::ADMIN_SERVICE_OPTIONS as $option) {
            if ($option['value'] === $raw) {
                return ['label' => $option['shortLabel'], 'tone' => $option['tone']];
            }
        }

        return null;
    }
}
