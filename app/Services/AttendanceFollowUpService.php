<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FollowUpAction;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceFollowUp;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * فهرست دانش‌آموزان نیازمند پیگیری و ثبت اقدام (شماره 95).
 *
 * آستانه از AttendanceThreshold می‌آید (همان تنظیم آموزشگاه) تا برچسب صفحهٔ
 * گزارش‌ها و این صفحه یکی باشند. دبیر فقط دوره‌های خودش را می‌بیند و اقدام هم
 * فقط برای همان دوره‌ها ثبت می‌کند — هم در کوئری و هم در ثبت، نه فقط با پنهان
 * کردن دکمه (R7).
 */
class AttendanceFollowUpService
{
    public function __construct(private readonly AttendanceThreshold $threshold = new AttendanceThreshold) {}

    /**
     * ردیف‌های نیازمند پیگیری برای کاربر جاری.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function attentionList(User $user, ?int $courseId = null, string $search = ''): Collection
    {
        $search = trim(to_english_digits($search));

        $query = CourseEnrollment::query()
            ->where('course_enrollments.status', EnrollmentStatus::Confirmed->value)
            ->join('courses', 'courses.id', '=', 'course_enrollments.course_id')
            ->join('students', 'students.id', '=', 'course_enrollments.student_id')
            ->with(['student', 'course'])
            ->when($user->role === Role::Teacher, fn ($q) => $q->where('courses.teacher_id', $user->teacher?->id ?? 0))
            ->when($courseId, fn ($q) => $q->where('course_enrollments.course_id', $courseId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('students.first_name', 'like', "%{$search}%")
                        ->orWhere('students.last_name', 'like', "%{$search}%")
                        ->orWhere('students.national_code', 'like', "%{$search}%");
                });
            })
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->orderBy('students.id')
            ->select('course_enrollments.*');

        return $query->get()
            ->map(function (CourseEnrollment $enrollment) {
                $student = $enrollment->student;
                $course = $enrollment->course;
                $rate = Attendance::attendanceRateFor($student, $course);

                if ($rate === null || ! $this->threshold->needsAttention($rate)) {
                    return null;
                }

                $absences = Attendance::query()
                    ->where('student_id', $student->id)
                    ->where('status', AttendanceStatus::Absent->value)
                    ->whereHas('classSession', fn ($q) => $q->where('course_id', $course->id))
                    ->count();

                $lastAction = $this->history($student, $course)->first();

                return [
                    'student' => $student,
                    'course' => $course,
                    'rate' => $rate,
                    'level' => $this->threshold->level($rate),
                    'level_label' => $this->threshold->levelLabel($rate),
                    'level_color' => $this->threshold->color($rate),
                    'absences' => $absences,
                    'last_action' => $lastAction,
                    'actions_count' => $this->history($student, $course)->count(),
                ];
            })
            ->filter()
            ->sortBy('rate')
            ->values();
    }

    /**
     * تاریخچهٔ اقدام‌های یک دانش‌آموز؛ با دورهٔ مشخص، اقدام‌های همان دوره + عمومی.
     *
     * @return Collection<int, AttendanceFollowUp>
     */
    public function history(Student $student, ?Course $course = null): Collection
    {
        return AttendanceFollowUp::query()
            ->where('student_id', $student->id)
            ->when($course, fn ($q) => $q->where(function ($inner) use ($course) {
                $inner->where('course_id', $course->id)->orWhereNull('course_id');
            }))
            ->with(['course', 'createdBy'])
            ->orderByDesc('followed_up_at')
            ->orderByDesc('id')
            ->get();
    }

    /** ثبت اقدام؛ مجوز دبیر در همین لایه هم اعمال می‌شود. */
    public function record(
        Student $student,
        ?Course $course,
        FollowUpAction $action,
        string $note,
        string $followedUpAtMiladi,
        User $by,
    ): AttendanceFollowUp {
        if ($by->role === Role::Teacher) {
            if ($course === null || $course->teacher_id !== $by->teacher?->id) {
                abort(403, 'دبیر فقط برای دورهٔ خودش می‌تواند اقدام ثبت کند.');
            }
        }

        if ($course !== null) {
            $enrolled = CourseEnrollment::query()
                ->where('student_id', $student->id)
                ->where('course_id', $course->id)
                ->where('status', EnrollmentStatus::Confirmed->value)
                ->exists();

            if (! $enrolled) {
                throw ValidationException::withMessages([
                    'studentId' => 'این دانش‌آموز در این دوره ثبت‌نام قطعی ندارد.',
                ]);
            }
        }

        $followUp = AttendanceFollowUp::create([
            'student_id' => $student->id,
            'course_id' => $course?->id,
            'created_by' => $by->id,
            'action_type' => $action,
            'note' => trim($note),
            'followed_up_at' => $followedUpAtMiladi,
        ]);

        ActivityLog::record($followUp, 'created', null, [
            'student' => $student->full_name,
            'course' => $course?->title,
            'action' => $action->label(),
            'note' => $followUp->note,
            'followed_up_at' => jalali_date($followUp->followed_up_at),
        ]);

        return $followUp;
    }

    /** دوره‌های قابل انتخاب برای فیلتر و فرم. */
    public function courses(User $user): Collection
    {
        return Course::query()
            ->when($user->role === Role::Teacher, fn ($q) => $q->where('teacher_id', $user->teacher?->id ?? 0))
            ->orderBy('title')
            ->get(['id', 'title']);
    }
}
