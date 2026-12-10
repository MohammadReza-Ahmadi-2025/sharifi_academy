<?php

namespace Tests\Feature\Courses;

use App\Models\User;
use App\Modules\Courses\Enums\ClassSessionStatus;
use App\Modules\Courses\Enums\CourseClassOnlinePlatform;
use App\Modules\Courses\Enums\CourseClassStatus;
use App\Modules\Courses\Enums\CourseStatus;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\ClassSession;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Support\SessionVideoPlayer;
use App\Modules\Roles\Support\DefaultRolePermissions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseClassOnlinePlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_video_link_class_and_session_requires_video_url(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('mobile', '09120000001')->firstOrFail();

        $course = Course::query()->create([
            'title' => 'دوره ویدیو',
            'slug' => 'video-course',
            'status' => CourseStatus::Published,
        ]);

        $this->actingAs($admin)
            ->post('/admin/courses/'.$course->id.'/classes', [
                'name' => 'کلاس ویدیو',
                'code' => 'VID-1',
                'status' => CourseClassStatus::Upcoming->value,
                'delivery_type' => 'online',
                'online_platform' => CourseClassOnlinePlatform::VideoLink->value,
                'is_public' => true,
            ])
            ->assertRedirect();

        $class = CourseClass::query()->where('code', 'VID-1')->firstOrFail();
        $this->assertTrue($class->usesVideoLink());

        $this->actingAs($admin)
            ->post("/admin/courses/{$course->id}/classes/{$class->id}/sessions", [
                'session_number' => 1,
                'title' => 'جلسه ۱',
                'status' => ClassSessionStatus::Scheduled->value,
                'scheduled_start_at' => now()->addDay()->toDateTimeString(),
                'scheduled_end_at' => now()->addDay()->addHours(2)->toDateTimeString(),
            ])
            ->assertSessionHasErrors('video_url');

        $this->actingAs($admin)
            ->post("/admin/courses/{$course->id}/classes/{$class->id}/sessions", [
                'session_number' => 1,
                'title' => 'جلسه ۱',
                'status' => ClassSessionStatus::Scheduled->value,
                'scheduled_start_at' => now()->addDay()->toDateTimeString(),
                'scheduled_end_at' => now()->addDay()->addHours(2)->toDateTimeString(),
                'video_url' => 'https://cdn.example.com/lesson-1.mp4',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('class_sessions', [
            'course_class_id' => $class->id,
            'video_url' => 'https://cdn.example.com/lesson-1.mp4',
        ]);
    }

    public function test_public_course_page_shows_online_platform_label(): void
    {
        $course = Course::query()->create([
            'title' => 'دوره عمومی',
            'slug' => 'public-video-course',
            'status' => CourseStatus::Published,
            'published_at' => now(),
        ]);

        CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'گروه A',
            'code' => 'A1',
            'status' => CourseClassStatus::Upcoming,
            'delivery_type' => 'online',
            'online_platform' => CourseClassOnlinePlatform::VideoLink,
            'is_public' => true,
            'price' => 0,
            'starts_at' => now()->addWeek(),
            'ends_at' => now()->addMonths(2),
        ]);

        $this->get('/courses/'.$course->id.'/'.$course->publicSlug())
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('course.classes.0.online_platform_label', 'لینک ویدیو (آنلاین)'));
    }

    public function test_session_accepts_iframe_and_video_embed_and_exposes_player_only_to_confirmed_students(): void
    {
        $this->seed(DatabaseSeeder::class);
        DefaultRolePermissions::sync();

        $admin = User::where('mobile', '09120000001')->firstOrFail();
        $student = User::where('mobile', '09120000003')->firstOrFail();

        $course = Course::query()->create([
            'title' => 'دوره امبد',
            'slug' => 'embed-video-course',
            'status' => CourseStatus::Published,
        ]);

        $class = CourseClass::query()->create([
            'course_id' => $course->id,
            'name' => 'کلاس امبد',
            'code' => 'EMB-1',
            'status' => CourseClassStatus::Upcoming,
            'delivery_type' => 'online',
            'online_platform' => CourseClassOnlinePlatform::VideoLink,
            'is_public' => true,
            'price' => 0,
        ]);

        // Rejects unsafe embed code
        $this->actingAs($admin)
            ->post("/admin/courses/{$course->id}/classes/{$class->id}/sessions", [
                'session_number' => 1,
                'title' => 'جلسه نامعتبر',
                'status' => ClassSessionStatus::Scheduled->value,
                'scheduled_start_at' => now()->addDay()->toDateTimeString(),
                'scheduled_end_at' => now()->addDay()->addHours(2)->toDateTimeString(),
                'video_embed' => '<iframe src="javascript:alert(1)"></iframe>',
            ])
            ->assertSessionHasErrors('video_embed');

        // Accepts valid iframe embed without video_url
        $iframeCode = '<div class="h_iframe"><iframe src="https://www.aparat.com/video/video/embed/videohash/abc123/vt/frame" allowfullscreen></iframe></div>';
        $this->actingAs($admin)
            ->post("/admin/courses/{$course->id}/classes/{$class->id}/sessions", [
                'session_number' => 1,
                'title' => 'جلسه آپارات',
                'status' => ClassSessionStatus::Scheduled->value,
                'scheduled_start_at' => now()->addDay()->toDateTimeString(),
                'scheduled_end_at' => now()->addDay()->addHours(2)->toDateTimeString(),
                'video_embed' => $iframeCode,
            ])
            ->assertRedirect();

        // Accepts valid <video> embed without video_url
        $this->actingAs($admin)
            ->post("/admin/courses/{$course->id}/classes/{$class->id}/sessions", [
                'session_number' => 2,
                'title' => 'جلسه ویدیو مستقیم',
                'status' => ClassSessionStatus::Scheduled->value,
                'scheduled_start_at' => now()->addDays(2)->toDateTimeString(),
                'scheduled_end_at' => now()->addDays(2)->addHours(2)->toDateTimeString(),
                'video_embed' => '<video controls><source src="https://cdn.example.com/v2.mp4" type="video/mp4"></video>',
            ])
            ->assertRedirect();

        // Auto-detection unit assertions for URLs
        $this->assertSame(
            ['type' => 'iframe', 'src' => 'https://www.aparat.com/video/video/embed/videohash/xyz99/vt/frame'],
            SessionVideoPlayer::resolveFromUrl('https://www.aparat.com/v/xyz99'),
        );
        $this->assertSame(
            ['type' => 'video', 'src' => 'https://cdn.example.com/lesson.mp4'],
            SessionVideoPlayer::resolveFromUrl('https://cdn.example.com/lesson.mp4'),
        );

        // Pending student does NOT see video_player
        $enrollment = Enrollment::query()->create([
            'course_class_id' => $class->id,
            'user_id' => $student->id,
            'status' => EnrollmentStatus::Pending,
            'price_amount' => 0,
        ]);

        $this->actingAs($student)
            ->get("/student/courses/{$enrollment->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('enrollment.sessions.0.video_player', null));

        // Confirmed student sees both iframe and video players
        $enrollment->update([
            'status' => EnrollmentStatus::Confirmed,
            'confirmed_at' => now(),
        ]);

        $this->actingAs($student)
            ->get("/student/courses/{$enrollment->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('enrollment.sessions.0.video_player.type', 'iframe')
                ->where('enrollment.sessions.0.video_player.src', 'https://www.aparat.com/video/video/embed/videohash/abc123/vt/frame')
                ->where('enrollment.sessions.1.video_player.type', 'video')
                ->where('enrollment.sessions.1.video_player.src', 'https://cdn.example.com/v2.mp4'));
    }
}
