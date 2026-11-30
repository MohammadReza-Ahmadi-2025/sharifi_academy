<?php

namespace App\Modules\Courses\Http\Requests\Site;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Services\SiteEnrollmentRequestService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class StoreSiteEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $courseClass = $this->resolveCourseClass();

        if ($user === null || $courseClass === null) {
            return false;
        }

        return $this->user()->can('requestEnrollment', $courseClass);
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

    public function courseClass(): CourseClass
    {
        $courseClass = $this->resolveCourseClass();

        if ($courseClass === null) {
            throw ValidationException::withMessages([
                'course_class_id' => 'این کلاس در حال حاضر برای ثبت‌نام باز نیست.',
            ]);
        }

        return $courseClass;
    }

    private function resolveCourseClass(): ?CourseClass
    {
        $course = $this->route('course');

        if (! $course instanceof Course) {
            return null;
        }

        $classId = $this->input('course_class_id');
        if (! is_numeric($classId)) {
            return null;
        }

        return app(SiteEnrollmentRequestService::class)->findRequestableClass(
            $course,
            (int) $classId,
        );
    }
}
