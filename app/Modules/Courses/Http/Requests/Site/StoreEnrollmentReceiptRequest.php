<?php

namespace App\Modules\Courses\Http\Requests\Site;

use App\Modules\Courses\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;

class StoreEnrollmentReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');

        if (! $enrollment instanceof Enrollment) {
            return false;
        }

        return $this->user()?->can('submitReceipt', $enrollment) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'receipt' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'receipt.required' => 'آپلود تصویر فیش الزامی است.',
            'receipt.image' => 'فیش باید تصویر باشد.',
            'receipt.mimes' => 'فیش فقط با فرمت JPG، PNG یا WebP پذیرفته می‌شود.',
            'receipt.max' => 'حجم فیش نباید بیشتر از ۵ مگابایت باشد.',
        ];
    }
}
