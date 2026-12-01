<?php

namespace Tests\Feature\Courses;

use App\Models\User;
use App\Modules\Courses\Enums\CourseClassStatus;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Services\ExpireUnpaidEnrollmentReservationsService;
use App\Modules\Profile\Models\UserProfile;
use App\Modules\Roles\Support\DefaultRolePermissions;
use App\Modules\Settings\Models\SiteSetting;
use App\Modules\Settings\Services\SiteSettingsService;
use App\Support\Notifications\Messages\EnrollmentPendingAdminNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnrollmentCardToCardPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        DefaultRolePermissions::sync();

        foreach ([
            'payment_card_number' => '6037991111223344',
            'payment_card_holder' => 'آکادمی شریفی',
            'payment_bank_name' => 'ملی',
        ] as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'type' => 'text',
                    'group' => 'contact',
                    'autoload' => false,
                ],
            );
        }

        app(SiteSettingsService::class)->forgetCache();
    }

    public function test_paid_enrollment_redirects_to_payment_without_notifying_admin_yet(): void
    {
        Notification::fake();

        $student = User::where('mobile', '09120000003')->firstOrFail();
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $this->ensureCompleteProfile($student);

        [$course, $class] = $this->makePaidClass();

        $this->actingAs($student)
            ->post("/courses/{$course->id}/{$course->slug}/enrollments", [
                'course_class_id' => $class->id,
            ])
            ->assertRedirect();

        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('course_class_id', $class->id)
            ->firstOrFail();

        $this->assertSame(EnrollmentStatus::Pending, $enrollment->status);
        $this->assertNotNull($enrollment->reserved_until);
        $this->assertTrue($enrollment->reserved_until->greaterThan(now()->addMinutes(10)));
        $this->assertNull($enrollment->receipt_file_id);

        $this->assertStringContainsString(
            "/enrollments/{$enrollment->id}/payment",
            url()->to(route('enrollments.payment.show', $enrollment)),
        );

        Notification::assertNotSentTo($admin, EnrollmentPendingAdminNotification::class);

        $this->actingAs($student)
            ->get(route('enrollments.payment.show', $enrollment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Public/EnrollmentPayment')
                ->where('enrollment.id', $enrollment->id)
                ->where('payment.card_number', '6037991111223344'));
    }

    public function test_student_can_upload_receipt_within_window(): void
    {
        Notification::fake();
        Storage::fake('public');

        $student = User::where('mobile', '09120000003')->firstOrFail();
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $this->ensureCompleteProfile($student);

        [$course, $class] = $this->makePaidClass();

        $this->actingAs($student)->post("/courses/{$course->id}/{$course->slug}/enrollments", [
            'course_class_id' => $class->id,
        ]);

        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('course_class_id', $class->id)
            ->firstOrFail();

        $file = UploadedFile::fake()->image('receipt.jpg', 800, 600);

        $this->actingAs($student)
            ->post(route('enrollments.payment.store', $enrollment), [
                'receipt' => $file,
            ])
            ->assertRedirect();

        $enrollment->refresh();
        $this->assertNotNull($enrollment->receipt_file_id);
        $this->assertNotNull($enrollment->payment_submitted_at);
        $this->assertNull($enrollment->reserved_until);
        $this->assertSame(EnrollmentStatus::Pending, $enrollment->status);

        Notification::assertSentTo($admin, EnrollmentPendingAdminNotification::class);
    }

    public function test_student_cannot_upload_non_image_receipt(): void
    {
        Storage::fake('public');

        $student = User::where('mobile', '09120000003')->firstOrFail();
        $this->ensureCompleteProfile($student);

        [$course, $class] = $this->makePaidClass();

        $this->actingAs($student)->post("/courses/{$course->id}/{$course->slug}/enrollments", [
            'course_class_id' => $class->id,
        ]);

        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('course_class_id', $class->id)
            ->firstOrFail();

        $this->actingAs($student)
            ->post(route('enrollments.payment.store', $enrollment), [
                'receipt' => UploadedFile::fake()->create('receipt.pdf', 200, 'application/pdf'),
            ])
            ->assertSessionHasErrors('receipt');

        $enrollment->refresh();
        $this->assertNull($enrollment->receipt_file_id);
    }

    public function test_paid_pending_without_window_reopens_payment_page(): void
    {
        $student = User::where('mobile', '09120000003')->firstOrFail();
        $this->ensureCompleteProfile($student);

        [$course, $class] = $this->makePaidClass();

        $enrollment = Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 2_000_000,
            'reserved_until' => null,
        ]);

        $this->actingAs($student)
            ->post("/courses/{$course->id}/{$course->slug}/enrollments", [
                'course_class_id' => $class->id,
            ])
            ->assertRedirect(route('enrollments.payment.show', $enrollment));

        $enrollment->refresh();
        $this->assertNotNull($enrollment->reserved_until);
        $this->assertTrue($enrollment->reserved_until->isFuture());

        $this->actingAs($student)
            ->get(route('enrollments.payment.show', $enrollment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Public/EnrollmentPayment'));
    }

    public function test_expired_unpaid_enrollment_is_cancelled_by_command(): void
    {
        $student = User::where('mobile', '09120000003')->firstOrFail();
        $this->ensureCompleteProfile($student);

        [$course, $class] = $this->makePaidClass();

        $enrollment = Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 2_000_000,
            'reserved_until' => now()->subMinute(),
        ]);

        $result = app(ExpireUnpaidEnrollmentReservationsService::class)->expire();

        $this->assertSame(1, $result['expired']);
        $enrollment->refresh();
        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->status);
        $this->assertNotNull($enrollment->cancelled_at);
    }

    public function test_free_class_keeps_direct_pending_flow(): void
    {
        Notification::fake();

        $student = User::where('mobile', '09120000003')->firstOrFail();
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $this->ensureCompleteProfile($student);

        $course = Course::query()->create([
            'title' => 'Free Course',
            'slug' => 'free-course-pay',
            'status' => CourseStatus::Published,
        ]);

        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'رایگان',
            'code' => 'FREE-PAY-1',
            'status' => CourseClassStatus::Upcoming,
            'price' => 0,
            'is_public' => true,
        ]);

        $this->actingAs($student)
            ->post("/courses/{$course->id}/{$course->slug}/enrollments", [
                'course_class_id' => $class->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $enrollment = Enrollment::query()
            ->where('user_id', $student->id)
            ->where('course_class_id', $class->id)
            ->firstOrFail();

        $this->assertNull($enrollment->reserved_until);
        Notification::assertSentTo($admin, EnrollmentPendingAdminNotification::class);
    }

    /**
     * @return array{0: Course, 1: CourseClass}
     */
    private function makePaidClass(): array
    {
        $course = Course::query()->create([
            'title' => 'Paid Course',
            'slug' => 'paid-course-card',
            'status' => CourseStatus::Published,
        ]);

        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'گروه پولی',
            'code' => 'PAID-CARD-1',
            'status' => CourseClassStatus::Upcoming,
            'price' => 2_000_000,
            'is_public' => true,
        ]);

        return [$course, $class];
    }

    private function ensureCompleteProfile(User $user): void
    {
        $user->forceFill([
            'name' => $user->name ?: 'دانشجو',
            'family' => $user->family ?: 'تست',
        ])->save();

        UserProfile::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['province_city_id' => 1],
        );
    }
}
