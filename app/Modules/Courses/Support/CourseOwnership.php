<?php

namespace App\Modules\Courses\Support;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseClass;
use Illuminate\Database\Eloquent\Builder;

final class CourseOwnership
{
    public static function managesAllCourses(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin']);
    }

    public static function owns(User $user, Course $course): bool
    {
        return $course->created_by !== null && (int) $course->created_by === (int) $user->id;
    }

    public static function teaches(User $user, Course $course): bool
    {
        return $course->courseClasses()
            ->whereHas('instructors', fn (Builder $query) => $query->where('users.id', $user->id))
            ->exists();
    }

    public static function canManage(User $user, Course $course): bool
    {
        return self::managesAllCourses($user)
            || self::owns($user, $course)
            || self::teaches($user, $course);
    }

    public static function canManageClass(User $user, CourseClass $courseClass): bool
    {
        $courseClass->loadMissing('course');

        if ($courseClass->course === null) {
            return false;
        }

        if (self::managesAllCourses($user) || self::owns($user, $courseClass->course)) {
            return true;
        }

        return $courseClass->isTaughtBy($user);
    }

    /**
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public static function scopeForManager(Builder $query, User $user): Builder
    {
        if (self::managesAllCourses($user)) {
            return $query;
        }

        return $query->where(function (Builder $scoped) use ($user): void {
            $scoped
                ->where('created_by', $user->id)
                ->orWhereHas(
                    'courseClasses.instructors',
                    fn (Builder $instructorQuery) => $instructorQuery->where('users.id', $user->id),
                );
        });
    }

    /**
     * @param  Builder<CourseClass>  $query
     * @return Builder<CourseClass>
     */
    public static function scopeClassesForManager(Builder $query, User $user, Course $course): Builder
    {
        if (self::managesAllCourses($user) || self::owns($user, $course)) {
            return $query;
        }

        return $query->whereHas(
            'instructors',
            fn (Builder $instructorQuery) => $instructorQuery->where('users.id', $user->id),
        );
    }
}
