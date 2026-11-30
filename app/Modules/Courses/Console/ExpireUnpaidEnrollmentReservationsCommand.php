<?php

namespace App\Modules\Courses\Console;

use App\Modules\Courses\Services\ExpireUnpaidEnrollmentReservationsService;
use Illuminate\Console\Command;

class ExpireUnpaidEnrollmentReservationsCommand extends Command
{
    protected $signature = 'courses:expire-unpaid-enrollments';

    protected $description = 'Cancel pending enrollments whose card-to-card payment window expired without a receipt';

    public function handle(ExpireUnpaidEnrollmentReservationsService $service): int
    {
        $result = $service->expire();

        $this->info('Expired unpaid enrollments: '.$result['expired']);

        return self::SUCCESS;
    }
}
