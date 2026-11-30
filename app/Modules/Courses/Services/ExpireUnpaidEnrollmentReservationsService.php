<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Support\EnrollmentCardToCardPayment;

class ExpireUnpaidEnrollmentReservationsService
{
    /**
     * @return array{expired: int}
     */
    public function expire(): array
    {
        $expired = 0;

        Enrollment::query()
            ->pending()
            ->whereNotNull('reserved_until')
            ->where('reserved_until', '<=', now())
            ->whereNull('receipt_file_id')
            ->whereNull('payment_submitted_at')
            ->where('price_amount', '>', 0)
            ->orderBy('id')
            ->chunkById(100, function ($enrollments) use (&$expired): void {
                foreach ($enrollments as $enrollment) {
                    if (! EnrollmentCardToCardPayment::isUnpaidExpired($enrollment)) {
                        continue;
                    }

                    $enrollment->forceFill([
                        'status' => EnrollmentStatus::Cancelled,
                        'cancelled_at' => now(),
                        'reserved_until' => null,
                    ])->save();

                    $expired++;
                }
            });

        return ['expired' => $expired];
    }
}
