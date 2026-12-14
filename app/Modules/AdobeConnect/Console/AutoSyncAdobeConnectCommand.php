<?php

namespace App\Modules\AdobeConnect\Console;

use App\Modules\AdobeConnect\Services\AutoSyncAdobeConnectSessionsService;
use App\Modules\AdobeConnect\Support\AdobeConnectConfig;
use Illuminate\Console\Command;

class AutoSyncAdobeConnectCommand extends Command
{
    protected $signature = 'adobe-connect:auto-sync
                            {--minutes= : Override lookback window in minutes}
                            {--hours= : Override lookback window in hours}
                            {--no-recordings : Skip recording import}
                            {--no-attendance : Skip attendance sync}';

    protected $description = 'Auto-sync Adobe recordings and attendance for recently ended sessions';

    public function handle(
        AdobeConnectConfig $config,
        AutoSyncAdobeConnectSessionsService $autoSync,
    ): int {
        if (! $config->isApiConfigured()) {
            $this->warn('Adobe Connect API is not configured; skipping auto-sync.');

            return self::SUCCESS;
        }

        $hasExplicitWindow = filled($this->option('minutes')) || filled($this->option('hours'));
        if (! $config->autoSyncEnabled() && ! $hasExplicitWindow) {
            $this->warn('Adobe Connect auto-sync is disabled (ADOBE_CONNECT_AUTO_SYNC_ENABLED=false).');

            return self::SUCCESS;
        }

        if (filled($this->option('minutes'))) {
            $minutes = max(1, (int) $this->option('minutes'));
        } elseif (filled($this->option('hours'))) {
            $minutes = max(1, (int) $this->option('hours')) * 60;
        } else {
            $minutes = $config->autoSyncWithinMinutes();
        }

        $stats = $autoSync->syncRecentMinutes(
            $minutes,
            ! (bool) $this->option('no-recordings'),
            ! (bool) $this->option('no-attendance'),
        );

        $this->info(sprintf(
            'Auto-sync done (last %dm): sessions=%d recordings=%d (failed=%d) attendance=%d (failed=%d)',
            $minutes,
            $stats['sessions'],
            $stats['recordings_synced'],
            $stats['recordings_failed'],
            $stats['attendance_synced'],
            $stats['attendance_failed'],
        ));

        return self::SUCCESS;
    }
}
