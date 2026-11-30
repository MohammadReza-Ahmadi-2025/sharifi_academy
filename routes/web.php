<?php

use App\Http\Controllers\Account\NotificationController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\RobotsController;
use App\Http\Controllers\Public\SitemapController;
use App\Http\Controllers\Public\SiteSearchController;
use App\Modules\Assessments\Http\Controllers\Public\CertificateVerifyController;
use App\Modules\Auth\Http\Controllers\OtpRequestController;
use App\Modules\Auth\Http\Controllers\OtpVerifyController;
use App\Modules\Blog\Http\Controllers\Account\PostController as AccountPostController;
use App\Modules\Blog\Http\Controllers\Site\BlogCategoryController;
use App\Modules\Blog\Http\Controllers\Site\CommunityFeedController;
use App\Modules\Blog\Http\Controllers\Site\PostController as BlogPostController;
use App\Modules\Blog\Http\Controllers\Site\PostReactionController;
use App\Modules\Catalog\Http\Controllers\Site\BrandController;
use App\Modules\Catalog\Http\Controllers\Site\CategoryController;
use App\Modules\Catalog\Http\Controllers\Site\ProductController;
use App\Modules\Catalog\Models\Category;
use App\Modules\Comments\Http\Controllers\Site\CourseCommentController;
use App\Modules\Comments\Http\Controllers\Site\PostCommentController;
use App\Modules\Courses\Http\Controllers\Site\CourseController;
use App\Modules\Courses\Http\Controllers\Site\CourseEnrollmentController;
use App\Modules\Courses\Http\Controllers\Site\EnrollmentPaymentController;
use App\Modules\Pages\Http\Controllers\Site\PageController as SitePageController;
use App\Modules\Profile\Http\Controllers\AccountProfileController;
use App\Modules\Profile\Http\Controllers\Site\InstructorResumeController;
use App\Modules\Profile\Http\Controllers\Site\PublicUserProfileController;
use App\Modules\Profile\Support\InstructorPublicUuid;
use App\Modules\Profile\Support\UserPublicSlug;
use App\Modules\Stories\Http\Controllers\Site\StoryController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/certificates/verify/{code}', CertificateVerifyController::class)->name('certificates.verify');

Route::get('/search', [SiteSearchController::class, 'index'])->name('search.index');
Route::get('/search/autocomplete', [SiteSearchController::class, 'autocomplete'])
    ->name('search.autocomplete');

Route::redirect('/categories', '/');
Route::redirect('/courses/categories', '/');
Route::get('/categories/{category:slug}', [CategoryController::class, 'show'])->name('categories.show');
Route::get('/courses/categories/{category:slug}', fn (Category $category) => redirect()->route('categories.show', $category, 301));
Route::get('/courses/{course}/{slug}', [CourseController::class, 'show'])
    ->whereNumber('course')
    ->name('courses.show');
Route::get('/courses/{slug}', [CourseController::class, 'redirectLegacySlug'])
    ->where('slug', '^(?!categories$).+')
    ->name('courses.show.legacy');
Route::get('/books/{product:slug}', [ProductController::class, 'show'])->name('books.show');
Route::get('/brands/{brand}', [BrandController::class, 'show'])->name('brands.show');

Route::get('/posts', [CommunityFeedController::class, 'index'])->name('posts.feed');
Route::get('/posts/{post}/{slug}', [CommunityFeedController::class, 'show'])
    ->whereNumber('post')
    ->name('posts.show');

Route::get('/blog', [BlogPostController::class, 'index'])->name('blog.index');
Route::get('/blog/categories/{category:slug}', [BlogCategoryController::class, 'show'])
    ->name('blog.categories.show');
Route::get('/blog/{post}/{slug}', [BlogPostController::class, 'show'])
    ->whereNumber('post')
    ->name('blog.show');
Route::get('/blog/{slug}', [BlogPostController::class, 'redirectLegacySlug'])
    ->where('slug', '^(?!categories$).+')
    ->name('blog.show.legacy');

Route::get('/pages/{page:slug}', [SitePageController::class, 'show'])->name('pages.show');

Route::get('/stories/feed', [StoryController::class, 'feed'])->name('stories.feed');

Route::get('/u/{uuid}/{slug?}', [PublicUserProfileController::class, 'show'])
    ->whereUuid('uuid')
    ->name('users.show');

Route::get('/instructors/{instructor}', function (string $instructor) {
    $user = InstructorPublicUuid::findUserByPublicUuid($instructor);
    abort_unless(
        $user !== null && PublicUserProfileController::isPubliclyViewable($user),
        404,
    );

    return redirect()->to(UserPublicSlug::profileUrl($user, $instructor), 301);
})->whereUuid('instructor')->name('instructors.show');

Route::get('/instructors/{instructor}/resume', [InstructorResumeController::class, 'show'])
    ->whereUuid('instructor')
    ->name('instructors.resume');

Route::middleware('auth')->group(function () {
    Route::post('/courses/{course}/{slug}/enrollments', [CourseEnrollmentController::class, 'store'])
        ->whereNumber('course')
        ->name('courses.enrollments.store');
    Route::get('/enrollments/{enrollment}/payment', [EnrollmentPaymentController::class, 'show'])
        ->name('enrollments.payment.show');
    Route::post('/enrollments/{enrollment}/payment', [EnrollmentPaymentController::class, 'store'])
        ->name('enrollments.payment.store');

    Route::post('/courses/{course}/{slug}/comments', [CourseCommentController::class, 'store'])
        ->whereNumber('course')
        ->name('courses.comments.store');
    Route::post('/blog/{post}/{slug}/comments', [PostCommentController::class, 'store'])
        ->whereNumber('post')
        ->name('blog.comments.store');
    Route::post('/posts/{post}/{slug}/comments', [PostCommentController::class, 'store'])
        ->whereNumber('post')
        ->name('posts.comments.store');
    Route::post('/posts/{post}/{slug}/reactions', [PostReactionController::class, 'store'])
        ->whereNumber('post')
        ->name('posts.reactions.store');
    Route::post('/stories/{story}/views', [StoryController::class, 'recordView'])->name('stories.views');
    Route::get('/profile', [AccountProfileController::class, 'edit'])->name('site.profile.edit');
    Route::put('/profile', [AccountProfileController::class, 'update'])->name('site.profile.update');

    Route::middleware('profile.complete')->prefix('account/posts')->name('account.posts.')->group(function () {
        Route::get('/', [AccountPostController::class, 'index'])->name('index');
        Route::get('/create', [AccountPostController::class, 'create'])->name('create');
        Route::post('/', [AccountPostController::class, 'store'])->name('store');
        Route::get('/{post:id}/edit', [AccountPostController::class, 'edit'])->name('edit');
        Route::put('/{post:id}', [AccountPostController::class, 'update'])->name('update');
        Route::delete('/{post:id}', [AccountPostController::class, 'destroy'])->name('destroy');
    });

    Route::post('/account/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->name('account.notifications.read-all');
    Route::post('/account/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->name('account.notifications.read');
});

Route::middleware('guest')->group(function () {
    Route::redirect('/register', '/login', 301);
    Route::post('/register', fn () => redirect()->route('login'));
    Route::post('/auth/otp/request', OtpRequestController::class)->name('auth.otp.request');
    Route::post('/auth/otp/verify', OtpVerifyController::class)->name('auth.otp.verify');
});
