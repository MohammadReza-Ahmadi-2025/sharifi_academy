<?php

namespace App\Modules\Courses\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Http\Requests\Site\StoreEnrollmentReceiptRequest;
use App\Modules\Courses\Models\Enrollment;
use App\Modules\Courses\Services\EnrollmentReceiptService;
use App\Modules\Courses\Services\ExpireUnpaidEnrollmentReservationsService;
use App\Modules\Courses\Support\EnrollmentCardToCardPayment;
use App\Support\Search\SiteSearchUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EnrollmentPaymentController extends Controller
{
    public function show(
        Request $request,
        Enrollment $enrollment,
        ExpireUnpaidEnrollmentReservationsService $expireService,
    ): Response|RedirectResponse {
        $this->authorize('pay', $enrollment);

        $enrollment->loadMissing(['courseClass.course', 'receiptFile', 'user']);

        if ($enrollment->isAwaitingReview()) {
            $course = $enrollment->courseClass?->course;

            return redirect()
                ->to($course !== null ? SiteSearchUrls::course($course) : route('student.dashboard'))
                ->with('success', 'فیش شما دریافت شد و در انتظار تأیید آموزش است.');
        }

        // Renew timer if needed so user can reach the upload page again.
        if (EnrollmentCardToCardPayment::needsReceiptUpload($enrollment)) {
            $enrollment = EnrollmentCardToCardPayment::ensurePaymentWindow($enrollment);
            $expireService->expire();
            $enrollment->refresh();
        }

        $course = $enrollment->courseClass?->course;
        $class = $enrollment->courseClass;
        $instructions = EnrollmentCardToCardPayment::instructions();

        return Inertia::render('Public/EnrollmentPayment', [
            'enrollment' => [
                'id' => $enrollment->id,
                'price_amount' => (int) $enrollment->price_amount,
                'reserved_until' => $enrollment->reserved_until?->toIso8601String(),
                'seconds_remaining' => max(
                    0,
                    $enrollment->reserved_until
                        ? $enrollment->reserved_until->getTimestamp() - now()->getTimestamp()
                        : 0,
                ),
                'course' => [
                    'id' => $course?->id,
                    'title' => $course?->title,
                    'slug' => $course?->publicSlug(),
                    'url' => $course !== null ? SiteSearchUrls::course($course) : null,
                ],
                'class' => [
                    'id' => $class?->id,
                    'name' => $class?->name,
                    'code' => $class?->code,
                ],
            ],
            'payment' => $instructions,
            'window_minutes' => EnrollmentCardToCardPayment::windowMinutes(),
            'submit_url' => route('enrollments.payment.store', $enrollment, absolute: false),
        ]);
    }

    public function store(
        StoreEnrollmentReceiptRequest $request,
        Enrollment $enrollment,
        EnrollmentReceiptService $receipts,
        ExpireUnpaidEnrollmentReservationsService $expireService,
    ): RedirectResponse {
        $this->authorize('submitReceipt', $enrollment);

        $enrollment = EnrollmentCardToCardPayment::ensurePaymentWindow($enrollment);

        if (EnrollmentCardToCardPayment::isUnpaidExpired($enrollment)) {
            $expireService->expire();

            return redirect()
                ->route('enrollments.payment.show', $enrollment)
                ->with('error', 'مهلت پرداخت تمام شده است.');
        }

        $upload = $request->file('receipt');
        abort_unless($upload !== null, 422);

        $receipts->storeReceipt($enrollment, $upload);

        $course = $enrollment->fresh()?->courseClass?->course
            ?? $enrollment->courseClass?->course;

        return redirect()
            ->to($course !== null ? SiteSearchUrls::course($course) : route('student.dashboard'))
            ->with('success', 'فیش پرداخت ثبت شد. پس از تأیید آموزش، دسترسی فعال می‌شود.');
    }
}
