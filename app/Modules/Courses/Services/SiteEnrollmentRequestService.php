<?php

namespace App\Modules\Courses\Services;

use App\Models\User;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Support\CourseClassPricing;
use App\Modules\Courses\Support\EnrollmentCardToCardPayment;
use App\Support\Notifications\InstructorModerationNotifier;
use Illuminate\Validation\ValidationException;

class SiteEnrollmentRequestService
{
    public function findRequestableClass(Course $course, int $courseClassId): ?CourseClass
    {
        return CourseClass::query()
            ->where('course_id', $course->id)
            ->whereKey($courseClassId)
            ->public()
            ->openForRegistration()
            ->first();
    }

    public function request(User $user, CourseClass $courseClass): Enrollment
    {
        $existing = Enrollment::query()
            ->where('course_class_id', $courseClass->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing !== null) {
            if ($existing->status === EnrollmentStatus::Confirmed) {
                throw ValidationException::withMessages([
                    'course_class_id' => 'شما قبلاً برای این کلاس ثبت‌نام قطعی دارید.',
                ]);
            }

            // Paid pending without receipt → reopen payment window instead of blocking.
            if ($existing->status === EnrollmentStatus::Pending
                && EnrollmentCardToCardPayment::needsReceiptUpload($existing)) {
                $amount = CourseClassPricing::chargeableAmount($courseClass);
                $existing->forceFill([
                    'price_amount' => $amount > 0 ? $amount : $existing->price_amount,
                ])->save();

                return EnrollmentCardToCardPayment::ensurePaymentWindow($existing->fresh() ?? $existing);
            }

            if ($existing->status === EnrollmentStatus::Pending) {
                throw ValidationException::withMessages([
                    'course_class_id' => 'شما قبلاً برای این کلاس درخواست داده‌اید.',
                ]);
            }

            $existing->update($this->pendingAttributes($courseClass));

            $enrollment = $existing->fresh() ?? $existing;
        } else {
            $enrollment = Enrollment::query()->create([
                'course_class_id' => $courseClass->id,
                'user_id' => $user->id,
                ...$this->pendingAttributes($courseClass),
            ]);
        }

        if (! $enrollment->needsCardToCardPayment()) {
            InstructorModerationNotifier::enrollmentPendingForAdmin($enrollment);
        }

        return EnrollmentCardToCardPayment::needsReceiptUpload($enrollment)
            ? EnrollmentCardToCardPayment::ensurePaymentWindow($enrollment)
            : $enrollment;
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingAttributes(CourseClass $courseClass): array
    {
        $amount = CourseClassPricing::chargeableAmount($courseClass);
        $needsPayment = $amount > 0;

        return [
            'status' => EnrollmentStatus::Pending,
            'price_amount' => $amount,
            'confirmed_at' => null,
            'cancelled_at' => null,
            'receipt_file_id' => null,
            'payment_submitted_at' => null,
            'reserved_until' => $needsPayment
                ? now()->addMinutes(EnrollmentCardToCardPayment::windowMinutes())
                : null,
        ];
    }
}
