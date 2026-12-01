<?php

namespace App\Modules\Courses\Http\Requests\Site;

use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Services\SiteEnrollmentRequestService;
use App\Modules\Courses\Support\EnrollmentCardToCardPayment;
use App\Modules\Profile\Support\UserProfileCompleteness;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreSiteEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'course_class_id' => [
                'required',
                'integer',
                'min:1',
                'exists:course_classes,id',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'course_class_id.required' => 'انتخاب کلاس الزامی است.',
            'course_class_id.exists' => 'کلاس انتخاب‌شده معتبر نیست.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user();
            $course = $this->route('course');

            if ($user === null || ! $course instanceof Course) {
                $validator->errors()->add('course_class_id', 'برای ثبت‌نام باید وارد حساب کاربری شوید.');

                return;
            }

            if (! UserProfileCompleteness::isComplete($user)) {
                $validator->errors()->add(
                    'course_class_id',
                    'برای ثبت‌نام، نام، نام خانوادگی و شهر را در پروفایل تکمیل کنید.',
                );

                return;
            }

            $classId = (int) $this->input('course_class_id');
            $courseClass = CourseClass::query()
                ->where('course_id', $course->id)
                ->whereKey($classId)
                ->first();

            if ($courseClass === null) {
                $validator->errors()->add('course_class_id', 'کلاس انتخاب‌شده به این دوره تعلق ندارد.');

                return;
            }

            if (! $courseClass->is_public) {
                $validator->errors()->add('course_class_id', 'این کلاس برای ثبت‌نام عمومی در دسترس نیست.');

                return;
            }

            if (! $courseClass->isOpenForRegistration()) {
                $validator->errors()->add('course_class_id', 'مهلت یا وضعیت ثبت‌نام این کلاس بسته است.');

                return;
            }

            $existing = Enrollment::query()
                ->where('course_class_id', $courseClass->id)
                ->where('user_id', $user->id)
                ->whereIn('status', [
                    EnrollmentStatus::Pending->value,
                    EnrollmentStatus::Confirmed->value,
                ])
                ->first();

            if ($existing !== null) {
                // Allow retry that reopens the payment/receipt page.
                if ($existing->status === EnrollmentStatus::Pending
                    && EnrollmentCardToCardPayment::needsReceiptUpload($existing)) {
                    return;
                }

                $validator->errors()->add(
                    'course_class_id',
                    $existing->status === EnrollmentStatus::Confirmed
                        ? 'شما قبلاً برای این کلاس ثبت‌نام قطعی دارید.'
                        : 'شما قبلاً برای این کلاس درخواست داده‌اید.',
                );

                return;
            }

            if ($courseClass->capacity !== null && $courseClass->capacity > 0) {
                $occupied = $courseClass->enrollments()
                    ->whereIn('status', [
                        EnrollmentStatus::Pending->value,
                        EnrollmentStatus::Confirmed->value,
                    ])
                    ->count();

                if ($occupied >= $courseClass->capacity) {
                    $validator->errors()->add('course_class_id', 'ظرفیت این کلاس تکمیل شده است.');

                    return;
                }
            }

            $requestable = app(SiteEnrollmentRequestService::class)
                ->findRequestableClass($course, $classId);

            if ($requestable === null) {
                $validator->errors()->add('course_class_id', 'این کلاس در حال حاضر برای ثبت‌نام باز نیست.');
            }
        });
    }

    public function courseClass(): CourseClass
    {
        $course = $this->route('course');
        $classId = (int) $this->input('course_class_id');

        if (! $course instanceof Course) {
            throw ValidationException::withMessages([
                'course_class_id' => 'دوره معتبر نیست.',
            ]);
        }

        $courseClass = app(SiteEnrollmentRequestService::class)
            ->findRequestableClass($course, $classId);

        if ($courseClass === null) {
            throw ValidationException::withMessages([
                'course_class_id' => 'این کلاس در حال حاضر برای ثبت‌نام باز نیست.',
            ]);
        }

        return $courseClass;
    }
}
