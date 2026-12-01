<?php

namespace App\Modules\Courses\Support;

use App\Modules\Auth\Support\MobileNormalizer;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Settings\Services\SiteSettingsService;

final class EnrollmentCardToCardPayment
{
    public static function windowMinutes(): int
    {
        return max(1, (int) config('courses.card_to_card_payment_minutes', 15));
    }

    public static function requiresPayment(Enrollment $enrollment): bool
    {
        return (int) ($enrollment->price_amount ?? 0) > 0;
    }

    /**
     * Paid enrollment that still must upload a receipt (regardless of timer).
     */
    public static function needsReceiptUpload(Enrollment $enrollment): bool
    {
        return $enrollment->isPending()
            && self::requiresPayment($enrollment)
            && blank($enrollment->receipt_file_id)
            && blank($enrollment->payment_submitted_at);
    }

    public static function isAwaitingPayment(Enrollment $enrollment): bool
    {
        return self::needsReceiptUpload($enrollment)
            && $enrollment->reserved_until !== null
            && $enrollment->reserved_until->isFuture();
    }

    public static function isAwaitingReview(Enrollment $enrollment): bool
    {
        return $enrollment->isPending()
            && (
                filled($enrollment->receipt_file_id)
                || filled($enrollment->payment_submitted_at)
                || ! self::requiresPayment($enrollment)
            );
    }

    public static function isUnpaidExpired(Enrollment $enrollment): bool
    {
        return self::needsReceiptUpload($enrollment)
            && $enrollment->reserved_until !== null
            && $enrollment->reserved_until->isPast();
    }

    /**
     * Start or renew the 15-minute upload window for unpaid paid enrollments.
     */
    public static function ensurePaymentWindow(Enrollment $enrollment): Enrollment
    {
        if (! self::needsReceiptUpload($enrollment)) {
            return $enrollment;
        }

        if ($enrollment->reserved_until !== null && $enrollment->reserved_until->isFuture()) {
            return $enrollment;
        }

        $enrollment->forceFill([
            'reserved_until' => now()->addMinutes(self::windowMinutes()),
        ])->save();

        return $enrollment->fresh() ?? $enrollment;
    }

    /**
     * @return array{card_number: string|null, card_holder: string|null, bank_name: string|null}
     */
    public static function instructions(?SiteSettingsService $settings = null): array
    {
        $settings ??= app(SiteSettingsService::class);

        $rawNumber = filled($settings->get('payment_card_number'))
            ? trim((string) $settings->get('payment_card_number'))
            : null;

        return [
            'card_number' => self::normalizeCardNumber($rawNumber),
            'card_holder' => filled($settings->get('payment_card_holder'))
                ? trim((string) $settings->get('payment_card_holder'))
                : null,
            'bank_name' => filled($settings->get('payment_bank_name'))
                ? trim((string) $settings->get('payment_bank_name'))
                : null,
        ];
    }

    public static function normalizeCardNumber(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $digits = MobileNormalizer::normalize($value);

        return $digits !== '' ? $digits : null;
    }
}
