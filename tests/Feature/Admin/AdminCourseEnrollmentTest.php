<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Courses\Enums\CourseClassStatus;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Locations\Models\ProvinceCity;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminCourseEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enroll_eligible_user_via_course_enrollments_page(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $student = User::where('mobile', '09120000003')->firstOrFail();
        $cityId = ProvinceCity::query()->whereNotNull('parent_id')->value('id');
        $student->profile()->updateOrCreate(
            ['user_id' => $student->id],
            ['province_city_id' => $cityId],
        );

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس A',
            'code' => 'A1',
            'status' => CourseClassStatus::Upcoming->value,
            'price' => 1_000_000,
        ]);

        $this->actingAs($admin)
            ->post('/admin/course-enrollments', [
                'course_id' => $course->id,
                'course_class_id' => $class->id,
                'user_id' => $student->id,
                'status' => 'confirmed',
                'price_amount' => 1_000_000,
            ])
            ->assertRedirect(route('admin.course-enrollments.index'));

        $this->assertDatabaseHas('enrollments', [
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_admin_can_enroll_user_without_complete_profile(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();

        $incomplete = User::factory()->create([
            'name' => 'ناقص',
            'family' => null,
            'mobile' => '09127776655',
        ]);

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس B',
            'code' => 'B1',
            'status' => CourseClassStatus::Upcoming->value,
        ]);

        $this->actingAs($admin)
            ->post('/admin/course-enrollments', [
                'course_id' => $course->id,
                'course_class_id' => $class->id,
                'user_id' => $incomplete->id,
                'status' => 'confirmed',
            ])
            ->assertRedirect(route('admin.course-enrollments.index'));

        $this->assertDatabaseHas('enrollments', [
            'course_class_id' => $class->id,
            'user_id' => $incomplete->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_confirming_enrollment_assigns_student_role_to_user_without_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();

        $newcomer = User::factory()->create([
            'mobile' => '09128887766',
            'name' => 'تازه',
            'family' => 'وارد',
        ]);
        $newcomer->syncRoles([]);
        $this->assertFalse($newcomer->hasRole('student'));

        $cityId = ProvinceCity::query()->whereNotNull('parent_id')->value('id');
        $newcomer->profile()->updateOrCreate(
            ['user_id' => $newcomer->id],
            ['province_city_id' => $cityId],
        );

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس OTP',
            'code' => 'OTP1',
            'status' => CourseClassStatus::Upcoming->value,
        ]);

        $this->actingAs($admin)
            ->post('/admin/course-enrollments', [
                'course_id' => $course->id,
                'course_class_id' => $class->id,
                'user_id' => $newcomer->id,
                'status' => 'confirmed',
            ])
            ->assertRedirect();

        $newcomer->refresh();
        $this->assertTrue($newcomer->hasRole('student'));
    }

    public function test_confirming_enrollment_assigns_student_role_to_instructor_without_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $instructor = User::where('mobile', '09120000002')->firstOrFail();
        $instructor->syncRoles(['instructor']);

        $cityId = ProvinceCity::query()->whereNotNull('parent_id')->value('id');
        $instructor->profile()->updateOrCreate(
            ['user_id' => $instructor->id],
            ['province_city_id' => $cityId],
        );

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس C',
            'code' => 'C1',
            'status' => CourseClassStatus::Upcoming->value,
        ]);

        $this->actingAs($admin)
            ->post('/admin/course-enrollments', [
                'course_id' => $course->id,
                'course_class_id' => $class->id,
                'user_id' => $instructor->id,
                'status' => 'confirmed',
            ])
            ->assertRedirect();

        $instructor->refresh();
        $this->assertTrue($instructor->hasRole('instructor'));
        $this->assertTrue($instructor->hasRole('student'));
    }

    public function test_course_enrollments_index_defaults_to_pending_filter(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $student = User::where('mobile', '09120000003')->firstOrFail();

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس D',
            'code' => 'D1',
            'status' => CourseClassStatus::Upcoming->value,
        ]);

        Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 0,
        ]);

        Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $admin->id,
            'status' => EnrollmentStatus::Confirmed,
            'price_amount' => 0,
            'confirmed_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/course-enrollments')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.status', 'pending')
                ->has('enrollments.data', 1)
                ->where('enrollments.data.0.status', 'pending')
                ->where('abilities.update', true)
            );
    }

    public function test_admin_can_confirm_pending_enrollment(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $student = User::where('mobile', '09120000003')->firstOrFail();

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس تأیید',
            'code' => 'CONF1',
            'status' => CourseClassStatus::Upcoming->value,
            'price' => 500_000,
        ]);

        $enrollment = Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 500_000,
            'payment_submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->from('/admin/course-enrollments')
            ->put("/admin/courses/{$course->id}/classes/{$class->id}/enrollments/{$enrollment->id}", [
                'status' => 'confirmed',
                'price_amount' => 500_000,
            ])
            ->assertRedirect('/admin/course-enrollments');

        $enrollment->refresh();
        $this->assertTrue($enrollment->isConfirmed());
        $this->assertNotNull($enrollment->confirmed_at);
    }

    public function test_admin_can_reject_pending_enrollment(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $student = User::where('mobile', '09120000003')->firstOrFail();

        $course = $this->createCourse();
        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس رد',
            'code' => 'REJ1',
            'status' => CourseClassStatus::Upcoming->value,
            'price' => 500_000,
        ]);

        $enrollment = Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 500_000,
            'payment_submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->from('/admin/course-enrollments')
            ->put("/admin/courses/{$course->id}/classes/{$class->id}/enrollments/{$enrollment->id}", [
                'status' => 'cancelled',
                'price_amount' => 500_000,
            ])
            ->assertRedirect('/admin/course-enrollments');

        $enrollment->refresh();
        $this->assertTrue($enrollment->isCancelled());
        $this->assertNotNull($enrollment->cancelled_at);
    }

    private function createCourse(): Course
    {
        $category = Category::query()->create([
            'title' => 'دسته',
            'slug' => 'cat-enroll',
            'type' => Category::TYPE_COURSE,
            'status' => 1,
        ]);

        $course = Course::query()->create([
            'title' => 'دوره ثبت‌نام',
            'slug' => 'enroll-course-'.Str::lower(Str::random(4)),
            'status' => CourseStatus::Published,
            'published_at' => now(),
        ]);
        $course->categories()->attach($category->id);

        return $course;
    }
}
