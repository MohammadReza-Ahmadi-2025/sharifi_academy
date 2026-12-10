<?php

namespace App\Modules\Courses\Http\Requests\Admin;

use App\Modules\Courses\Enums\ClassSessionStatus;
use App\Modules\Courses\Enums\CourseClassOnlinePlatform;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Support\SessionVideoPlayer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('class-sessions-create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var CourseClass|null $courseClass */
        $courseClass = $this->route('courseClass');
        $usesVideoLink = $courseClass instanceof CourseClass
            && ($courseClass->online_platform ?? CourseClassOnlinePlatform::AdobeConnect) === CourseClassOnlinePlatform::VideoLink;

        return [
            'session_number' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('class_sessions', 'session_number')
                    ->where('course_class_id', $courseClass?->id),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'video_url' => [
                Rule::requiredIf($usesVideoLink && ! filled($this->input('video_embed'))),
                'nullable',
                'string',
                'max:500',
                'url',
            ],
            'video_embed' => [
                'nullable',
                'string',
                'max:5000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    if (! SessionVideoPlayer::isValidEmbedCode($value)) {
                        $fail('کد embed باید شامل تگ معتبر <iframe> یا <video> با آدرس http/https باشد.');
                    }
                },
            ],
            'status' => ['required', Rule::enum(ClassSessionStatus::class)],
            'scheduled_start_at' => ['required', 'date'],
            'scheduled_end_at' => ['required', 'date', 'after:scheduled_start_at'],
            'actual_start_at' => ['nullable', 'date'],
            'actual_end_at' => ['nullable', 'date', 'after:actual_start_at'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'cancelled_at' => ['nullable', 'date'],
            'cancellation_reason' => ['nullable', 'string'],
        ];
    }
}
