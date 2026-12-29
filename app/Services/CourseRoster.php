<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * لیست کلاسی دوره/روستر (شماره 93).
 *
 * یک منبع حقیقت برای صفحهٔ روستر، خروجی CSV و نمای چاپی تا فیلترها و ترتیب
 * در هر سه یکی باشند: فقط ثبت‌نام‌های همان دوره، ترتیب پایدار بر اساس نام
 * خانوادگی و نام، و درصد حضور از Attendance::attendanceRateFor.
 */
class CourseRoster
{
    public const HEADERS = [
        'نام دانش‌آموز',
        'کد ملی',
        'موبایل',
        'سرپرست',
        'موبایل سرپرست',
        'وضعیت',
        'تاریخ ثبت‌نام',
        'درصد حضور',
    ];

    /** @return Collection<int, array<string, mixed>> */
    public function rows(Course $course, ?string $status = 'confirmed', ?string $search = null): Collection
    {
        $status = $status === null || $status === '' ? 'confirmed' : $status;

        $enrollments = CourseEnrollment::query()
            ->where('course_id', $course->id)
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when(filled($search), function ($query) use ($search) {
                $term = trim(to_english_digits((string) $search));

                $query->whereHas('student', function ($student) use ($term) {
                    $student->where(function ($inner) use ($term) {
                        $inner->where('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%")
                            ->orWhere('national_code', 'like', "%{$term}%")
                            ->orWhere('mobile', 'like', "%{$term}%")
                            ->orWhere('guardian_name', 'like', "%{$term}%")
                            ->orWhere('guardian_mobile', 'like', "%{$term}%");
                    });
                });
            })
            ->with(['student.guardians', 'student.profile'])
            ->join('students', 'students.id', '=', 'course_enrollments.student_id')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->orderBy('students.id')
            ->select('course_enrollments.*')
            ->get();

        return $enrollments->map(function (CourseEnrollment $enrollment) use ($course) {
            /** @var Student $student */
            $student = $enrollment->student;

            $rate = Attendance::attendanceRateFor($student, $course);
            $guardianName = $student->guardian_name
                ?: $student->guardians->firstWhere('is_primary', true)?->full_name
                ?: $student->guardians->first()?->full_name;
            $guardianMobile = $student->guardian_mobile
                ?: $student->guardians->firstWhere('is_primary', true)?->mobile
                ?: $student->guardians->first()?->mobile;

            return [
                'student_id' => $student->id,
                'name' => $student->full_name,
                'national_code' => $student->national_code,
                'mobile' => $student->mobile,
                'guardian' => $guardianName,
                'guardian_mobile' => $guardianMobile,
                'status' => $enrollment->status,
                'status_label' => $enrollment->statusLabel(),
                'enrolled_at' => $enrollment->enrolled_at,
                'enrolled_at_jalali' => $enrollment->enrolledAtJalali(),
                'attendance_rate' => $rate,
                'attendance_label' => $rate === null ? '—' : to_persian_digits(number_format($rate, 0)).'٪',
            ];
        });
    }

    /** @return array<int, array<int, mixed>> ردیف‌های خام برای ExportService */
    public function exportRows(Course $course, ?string $status = 'confirmed', ?string $search = null): array
    {
        return $this->rows($course, $status, $search)->map(fn (array $row) => [
            $row['name'],
            $row['national_code'],
            $row['mobile'],
            $row['guardian'],
            $row['guardian_mobile'],
            $row['status_label'],
            $row['enrolled_at'],
            $row['attendance_label'],
        ])->all();
    }

    /** دبیر فقط دورهٔ خودش را می‌بیند؛ مدیر و معاون همه را. */
    public function authorize(User $user, Course $course): void
    {
        if ($user->role === Role::Teacher && $course->teacher_id !== $user->teacher?->id) {
            abort(403, 'فقط دبیر همین دوره اجازهٔ دیدن روستر را دارد.');
        }
    }

    /** گزینه‌های فیلتر وضعیت. */
    public function statusOptions(): array
    {
        return array_merge(
            [['id' => 'confirmed', 'name' => 'قطعی (پیش‌فرض)']],
            EnrollmentStatus::options(),
            [['id' => 'all', 'name' => 'همه']],
        );
    }
}
