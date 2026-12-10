<?php

namespace App\Modules\AdobeConnect\Services;

use App\Models\User;
use App\Modules\AdobeConnect\Support\AdobeConnectConfig;
use App\Modules\AdobeConnect\Support\AdobeConnectUserCredentials;
use App\Modules\Courses\Enums\EnrollmentStatus;
use App\Modules\Courses\Models\CourseClass;
use App\Modules\Courses\Models\Enrollment;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncAdobeConnectClassInstructorsService
{
    public function __construct(
        private readonly AdobeConnectConfig $config,
        private readonly EnsureAdobeConnectPrincipalService $principals,
        private readonly GrantAdobeMeetingAccessService $meetingAccess,
        private readonly AdobeConnectApi $api,
    ) {}

    /**
     * @return array{linked: int, created: int, failed: int, skipped: int, errors: list<string>}
     */
    public function sync(CourseClass $courseClass): array
    {
        $stats = ['linked' => 0, 'created' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];

        if (! $courseClass->usesAdobeConnect() || ! $this->config->isApiConfigured()) {
            return $stats;
        }

        $courseClass->loadMissing('classInstructors.user');

        foreach ($courseClass->classInstructors as $row) {
            $user = $row->user;
            if ($user === null) {
                $stats['skipped']++;

                continue;
            }

            $outcome = $this->syncUser($courseClass, $user);
            $stats[$outcome['status']]++;
            if ($outcome['error'] !== null) {
                $stats['errors'][] = $outcome['error'];
            }
        }

        return $stats;
    }

    /**
     * @return array{status: 'linked'|'created'|'failed'|'skipped', error: ?string}
     */
    public function syncUser(CourseClass $courseClass, User $user): array
    {
        if (! $courseClass->usesAdobeConnect() || ! $this->config->isApiConfigured()) {
            return ['status' => 'skipped', 'error' => null];
        }

        $credentials = AdobeConnectUserCredentials::forUser($user);
        if ($credentials === null) {
            return [
                'status' => 'failed',
                'error' => "استاد #{$user->id}: موبایل معتبر برای login ادوب ندارد.",
            ];
        }

        try {
            [$principalId, $created] = $this->principals->ensure($user, $credentials);
            $this->meetingAccess->grantForClass($courseClass, $principalId, 'host');

            return [
                'status' => $created ? 'created' : 'linked',
                'error' => null,
            ];
        } catch (Throwable $exception) {
            Log::warning('Adobe Connect instructor sync failed', [
                'course_class_id' => $courseClass->id,
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return [
                'status' => 'failed',
                'error' => "استاد {$credentials->login}: ".$exception->getMessage(),
            ];
        }
    }

    /**
     * @param  list<int>  $userIds
     * @return array{revoked: int, downgraded: int, failed: int, skipped: int, errors: list<string>}
     */
    public function revokeUsers(CourseClass $courseClass, array $userIds): array
    {
        $stats = ['revoked' => 0, 'downgraded' => 0, 'failed' => 0, 'skipped' => 0, 'errors' => []];

        if ($userIds === [] || ! $courseClass->usesAdobeConnect() || ! $this->config->isApiConfigured()) {
            return $stats;
        }

        $users = User::query()->whereIn('id', $userIds)->get();

        foreach ($users as $user) {
            $outcome = $this->revokeUser($courseClass, $user);
            $stats[$outcome['status']]++;
            if ($outcome['error'] !== null) {
                $stats['errors'][] = $outcome['error'];
            }
        }

        return $stats;
    }

    /**
     * @return array{status: 'revoked'|'downgraded'|'failed'|'skipped', error: ?string}
     */
    public function revokeUser(CourseClass $courseClass, User $user): array
    {
        if (! $courseClass->usesAdobeConnect() || ! $this->config->isApiConfigured()) {
            return ['status' => 'skipped', 'error' => null];
        }

        $credentials = AdobeConnectUserCredentials::forUser($user);
        $login = $credentials?->login ?? (string) ($user->mobile ?: $user->id);
        $principalId = trim((string) ($user->adobe_connect_principal_id ?? ''));

        if ($principalId === '' && $credentials !== null) {
            try {
                $principalId = (string) ($this->api->findPrincipalIdByLogin($credentials->login) ?? '');
            } catch (Throwable) {
                return ['status' => 'skipped', 'error' => null];
            }
        }

        if ($principalId === '') {
            return ['status' => 'skipped', 'error' => null];
        }

        $isConfirmedStudent = Enrollment::query()
            ->where('course_class_id', $courseClass->id)
            ->where('user_id', $user->id)
            ->where('status', EnrollmentStatus::Confirmed)
            ->exists();

        try {
            if ($isConfirmedStudent) {
                $this->meetingAccess->grantForClass($courseClass, $principalId, 'view');

                return ['status' => 'downgraded', 'error' => null];
            }

            $this->meetingAccess->revokeForClass($courseClass, $principalId);

            return ['status' => 'revoked', 'error' => null];
        } catch (Throwable $exception) {
            Log::warning('Adobe Connect instructor revoke failed', [
                'course_class_id' => $courseClass->id,
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return [
                'status' => 'failed',
                'error' => "استاد {$login}: ".$exception->getMessage(),
            ];
        }
    }
}
