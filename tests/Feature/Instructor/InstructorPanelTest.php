<?php

namespace Tests\Feature\Instructor;

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Courses\Enums\ClassInstructorRole;
use App\Modules\Courses\Enums\CourseClassDeliveryType;
use App\Modules\Courses\Enums\CourseClassOnlinePlatform;
use App\Modules\Courses\Enums\CourseClassStatus;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Models\ClassInstructor;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Roles\Support\DefaultRolePermissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class InstructorPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        DefaultRolePermissions::sync();
    }

    public function test_instructor_can_open_panel_and_create_own_course(): void
    {
        $instructor = User::where('mobile', '09120000002')->firstOrFail();

        $category = Category::query()->create([
            'title' => 'زبان',
            'slug' => 'lang-instructor',
            'type' => Category::TYPE_COURSE,
            'status' => 1,
        ]);

        $this->actingAs($instructor)
            ->get('/instructor')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Dashboard')
                ->has('stats.courses_total')
                ->has('stats.classes_total'));

        $this->actingAs($instructor)
            ->post('/instructor/courses', [
                'title' => 'دوره استاد نمونه',
                'status' => CourseStatus::Draft->value,
                'category_ids' => [$category->id],
                'gallery' => [
                    0 => ['file' => UploadedFile::fake()->image('course.jpg')],
                ],
            ])
            ->assertRedirect();

        $course = Course::query()->where('title', 'دوره استاد نمونه')->firstOrFail();
        $this->assertSame($instructor->id, $course->created_by);

        $this->actingAs($instructor)
            ->get('/instructor/courses/'.$course->id.'/edit')
            ->assertOk();
    }

    public function test_instructor_cannot_edit_another_users_course(): void
    {
        $instructor = User::where('mobile', '09120000002')->firstOrFail();
        $admin = User::where('mobile', '09120000001')->firstOrFail();

        $course = Course::query()->create([
            'title' => 'دوره ادمین',
            'slug' => 'admin-course',
            'status' => CourseStatus::Draft,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($instructor)
            ->get('/instructor/courses/'.$course->id.'/edit')
            ->assertNotFound();
    }

    public function test_instructor_can_manage_own_resume(): void
    {
        $instructor = User::where('mobile', '09120000002')->firstOrFail();

        $this->actingAs($instructor)
            ->get('/instructor/resume')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Resume/Index')
                ->has('accountProfile')
                ->has('locations'));

        $this->actingAs($instructor)
            ->post('/instructor/resume', [
                'type' => 'education',
                'title' => 'کارشناسی زبان',
                'organization' => 'دانشگاه تهران',
                'is_current' => false,
            ])
            ->assertRedirect(route('instructor.resume.index'));

        $this->assertDatabaseHas('resumes', [
            'user_id' => $instructor->id,
            'title' => 'کارشناسی زبان',
        ]);
    }

    public function test_student_cannot_access_instructor_panel(): void
    {
        $student = User::where('mobile', '09120000003')->firstOrFail();

        $this->actingAs($student)->get('/instructor')->assertNotFound();
    }

    public function test_assigned_instructor_sees_admin_created_course_and_updates_when_reassigned(): void
    {
        Config::set('adobe_connect.login', '');
        Config::set('adobe_connect.api_token', '');

        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $instructorA = User::where('mobile', '09120000002')->firstOrFail();
        $instructorB = User::factory()->create([
            'name' => 'استاد',
            'family' => 'دوم',
            'mobile' => '09120000099',
        ]);
        $instructorB->assignRole('instructor');

        $course = Course::query()->create([
            'title' => 'دوره ساخته شده توسط ادمین',
            'slug' => 'admin-owned-course',
            'status' => CourseStatus::Published,
            'created_by' => $admin->id,
        ]);

        $class1 = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس ۱',
            'code' => 'CLS-1',
            'status' => CourseClassStatus::Upcoming,
            'delivery_type' => CourseClassDeliveryType::Online,
            'online_platform' => CourseClassOnlinePlatform::AdobeConnect,
            'price' => 0,
            'created_by' => $admin->id,
        ]);

        $class2 = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس ۲',
            'code' => 'CLS-2',
            'status' => CourseClassStatus::Upcoming,
            'delivery_type' => CourseClassDeliveryType::Online,
            'online_platform' => CourseClassOnlinePlatform::AdobeConnect,
            'price' => 0,
            'created_by' => $admin->id,
        ]);

        ClassInstructor::query()->create([
            'course_class_id' => $class1->id,
            'user_id' => $instructorA->id,
            'role' => ClassInstructorRole::Lead,
            'is_primary' => true,
        ]);

        // Instructor A sees the course and only Class 1
        $this->actingAs($instructorA)
            ->get('/instructor/courses')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses/Index')
                ->has('courses', 1)
                ->where('courses.0.id', $course->id));

        $this->actingAs($instructorA)
            ->get("/instructor/courses/{$course->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses/Show')
                ->has('classes', 1)
                ->where('classes.0.id', $class1->id));

        // Instructor A cannot edit Class 2 (not assigned to it)
        $this->actingAs($instructorA)
            ->get("/instructor/courses/{$course->id}/classes/{$class2->id}/edit")
            ->assertNotFound();

        // Admin edits Class 1 and replaces Instructor A with Instructor B
        $this->actingAs($admin)
            ->put("/admin/courses/{$course->id}/classes/{$class1->id}", [
                'name' => $class1->name,
                'code' => $class1->code,
                'status' => CourseClassStatus::Upcoming->value,
                'delivery_type' => CourseClassDeliveryType::Online->value,
                'online_platform' => CourseClassOnlinePlatform::AdobeConnect->value,
                'price' => 0,
                'is_public' => false,
                'instructors' => [
                    [
                        'user_id' => $instructorB->id,
                        'role' => ClassInstructorRole::Lead->value,
                        'is_primary' => true,
                    ],
                ],
            ])
            ->assertRedirect();

        // Instructor B now sees the course in dashboard and courses index
        $this->actingAs($instructorB)
            ->get('/instructor')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Dashboard')
                ->where('stats.courses_total', 1)
                ->where('stats.classes_total', 1));

        $this->actingAs($instructorB)
            ->get('/instructor/courses')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses/Index')
                ->has('courses', 1)
                ->where('courses.0.id', $course->id));

        // Instructor A no longer sees the course
        $this->actingAs($instructorA)
            ->get('/instructor/courses')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Instructor/Courses/Index')
                ->has('courses', 0));

        $this->actingAs($instructorA)
            ->get("/instructor/courses/{$course->id}")
            ->assertNotFound();
    }
}
