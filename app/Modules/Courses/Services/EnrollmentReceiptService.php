<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Models\Enrollment;
use App\Modules\Files\Models\File;
use App\Support\Notifications\InstructorModerationNotifier;
use App\Support\Storage\OptimizedImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EnrollmentReceiptService
{
    public function __construct(
        private readonly OptimizedImageStore $images,
    ) {}

    public function storeReceipt(Enrollment $enrollment, UploadedFile $upload): File
    {
        return DB::transaction(function () use ($enrollment, $upload) {
            $stored = $this->images->store($upload, 'enrollments/'.$enrollment->id.'/receipts');

            /** @var File $file */
            $file = $enrollment->files()->create([
                'name' => $stored['name'],
                'path' => $stored['path'],
                'type' => 'enrollment_receipt',
                'extension' => $stored['extension'],
                'size' => $stored['size'],
                'status' => 1,
                'sort' => 1,
            ]);

            if (! $file->id) {
                throw new RuntimeException('ذخیره فیش پرداخت انجام نشد.');
            }

            $enrollment->forceFill([
                'receipt_file_id' => $file->id,
                'payment_submitted_at' => now(),
                'reserved_until' => null,
            ])->save();

            InstructorModerationNotifier::enrollmentPendingForAdmin($enrollment->fresh() ?? $enrollment);

            return $file;
        });
    }
}
