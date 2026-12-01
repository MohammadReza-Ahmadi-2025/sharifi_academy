<?php

namespace App\Modules\Courses\Support;

use App\Models\User;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Services\SiteEnrollmentRequestService;
use App\Modules\Profile\Support\UserProfileCompleteness;

final class CourseEnrollmentUiPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function forCourse(Course $course, ?User $user): array
    {
        $publicClasses = $course->relationLoaded('courseClasses')
            ? $course->courseClasses
            : $course->courseClasses()->public()->orderBy('starts_at')->get();

        $profileComplete = $user !== null && UserProfileCompleteness::isComplete($user);
        $enrollmentRequests = app(SiteEnrollmentRequestService::class);
        $requestableClassIds = ($user === null || ! $profileComplete)
            ? []
            : $publicClasses
                ->filter(function (CourseClass $class) use ($enrollmentRequests, $course, $user) {
                    if ($enrollmentRequests->findRequestableClass($course, (int) $class->id) === null) {
                        return false;
                    }

                    if (self::isAtCapacity($class)) {
                        return false;
                    }

                    return ! $class->enrollments()
                        ->where('user_id', $user->id)
                        ->whereIn('status', [
                            EnrollmentStatus::Pending->value,
                            EnrollmentStatus::Confirmed->value,
                        ])
                        ->exists();
                })
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

        if ($user === null) {
            return [
                'authenticated' => false,
                'profile_complete' => false,
                'profile_url' => route('site.profile.edit'),
                'login_url' => url('/login'),
                'state' => 'guest',
                'course_class_id' => null,
                'student_dashboard_url' => null,
                'payment_url' => null,
                'requestable_class_ids' => [],
                'block_reason' => 'برای درخواست ثبت‌نام ابتدا وارد حساب کاربری شوید.',
            ];
        }

        $enrollment = Enrollment::query()
            ->where('user_id', $user->id)
            ->whereIn('course_class_id', $publicClasses->pluck('id'))
            ->whereIn('status', [
                EnrollmentStatus::Pending,
                EnrollmentStatus::Confirmed,
            ])
            ->latest('id')
            ->first();

        if ($enrollment !== null && EnrollmentCardToCardPayment::isUnpaidExpired($enrollment)) {
            $enrollment->forceFill([
                'status' => EnrollmentStatus::Cancelled,
                'cancelled_at' => now(),
                'reserved_until' => null,
            ])->save();
            $enrollment = null;
        }

        if ($enrollment !== null && EnrollmentCardToCardPayment::needsReceiptUpload($enrollment)) {
            $enrollment = EnrollmentCardToCardPayment::ensurePaymentWindow($enrollment);
        }

        $state = match (true) {
            $enrollment?->isConfirmed() => 'confirmed',
            $enrollment !== null && EnrollmentCardToCardPayment::needsReceiptUpload($enrollment) => 'awaiting_payment',
            $enrollment?->isPending() => 'pending',
            default => 'none',
        };

        return [
            'authenticated' => true,
            'profile_complete' => $profileComplete,
            'profile_url' => route('site.profile.edit'),
            'login_url' => null,
            'state' => $state,
            'course_class_id' => $enrollment?->course_class_id,
            'student_dashboard_url' => $state === 'confirmed' ? route('student.dashboard') : null,
            'payment_url' => $state === 'awaiting_payment' && $enrollment !== null
                ? route('enrollments.payment.show', $enrollment, absolute: false)
                : null,
            'requestable_class_ids' => $state === 'none' ? $requestableClassIds : [],
            'block_reason' => self::blockReason(
                $user,
                $profileComplete,
                $state,
                $publicClasses,
                $state === 'none' ? $requestableClassIds : [],
            ),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CourseClass>  $publicClasses
     * @param  list<int>  $requestableClassIds
     */
    private static function blockReason(
        User $user,
        bool $profileComplete,
        string $state,
        $publicClasses,
        array $requestableClassIds,
    ): ?string {
        if ($state !== 'none') {
            return null;
        }

        if (! $profileComplete) {
            $missing = [];
            if (! filled($user->name)) {
                $missing[] = 'نام';
            }
            if (! filled($user->family)) {
                $missing[] = 'نام خانوادگی';
            }
            if (! $user->profile()->whereNotNull('province_city_id')->exists()) {
                $missing[] = 'شهر';
            }

            if ($missing === []) {
                return 'پروفایل شما برای ثبت‌نام ناقص است. از بخش پروفایل تکمیل کنید.';
            }

            return 'پروفایل ناقص است؛ این موارد را تکمیل کنید: '.implode('، ', $missing).'.';
        }

        if ($requestableClassIds !== []) {
            return null;
        }

        if ($publicClasses->isEmpty()) {
            return 'برای این دوره کلاس عمومی تعریف نشده است.';
        }

        $openExists = $publicClasses->contains(
            fn (CourseClass $class) => $class->isOpenForRegistration(),
        );

        if (! $openExists) {
            return 'مهلت ثبت‌نام کلاس‌های این دوره بسته است یا وضعیت کلاس برای ثبت‌نام مناسب نیست.';
        }

        $allFull = $publicClasses
            ->filter(fn (CourseClass $class) => $class->isOpenForRegistration())
            ->every(fn (CourseClass $class) => self::isAtCapacity($class));

        if ($allFull) {
            return 'ظرفیت کلاس‌های باز این دوره تکمیل شده است.';
        }

        return 'در حال حاضر امکان ثبت‌نام آنلاین برای شما روی این دوره وجود ندارد.';
    }

    private static function isAtCapacity(CourseClass $class): bool
    {
        if ($class->capacity === null || $class->capacity <= 0) {
            return false;
        }

        $occupied = $class->enrollments()
            ->whereIn('status', [
                EnrollmentStatus::Pending->value,
                EnrollmentStatus::Confirmed->value,
            ])
            ->count();

        return $occupied >= $class->capacity;
    }
}
