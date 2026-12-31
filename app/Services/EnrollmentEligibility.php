<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * فهرست دوره‌های مجاز برای یک دانش‌آموز.
 *
 * ثبت‌نام فقط نمایش فهرست نیست؛ یک تصمیم است. این سرویس یک بار همهٔ دلایل رد را
 * حساب می‌کند تا صفحهٔ «انتخاب واحد» کنار هر دوره بنویسد چرا غیرقابل انتخاب
 * است — به‌جای اینکه دوره ناگهان ناپدید شود و اپراتور فکر کند سامانه خراب است.
 */
class EnrollmentEligibility
{
    /**
     * همهٔ دوره‌ها به‌همراه وضعیت مجاز بودن و دلایل رد.
     *
     * @return Collection<int, array{course: Course, eligible: bool, reasons: array<int, array{code: string, message: string}>}>
     */
    public function forStudent(Student $student, ?int $gradeLevel = null): Collection
    {
        $courses = Course::query()
            ->with(['subject.gradeLevel', 'gradeLevel', 'sessions'])
            ->withCount([
                'enrollments as confirmed_count' => fn ($q) => $q->where('status', EnrollmentStatus::Confirmed->value),
            ])
            ->get();

        $active = $this->activeEnrollments($student);

        $busySessions = ClassSession::query()
            ->with('course')
            ->whereIn('course_id', $active->pluck('course_id')->all())
            ->get();

        // پایهٔ دانش‌آموز یک بار حساب می‌شود؛ داخل حلقهٔ دوره‌ها تکرار نمی‌شود
        $studentGrade = $this->studentGrade($student, $gradeLevel);

        // $student هم لازم است: بررسی ثبت‌نام تکراری بدون آن ناقص می‌ماند
        return $courses->map(function (Course $course) use ($student, $active, $busySessions, $studentGrade) {
            $reasons = [];

            if (! $course->status->acceptsEnrollment()) {
                $reasons[] = ['code' => 'closed', 'message' => 'ثبت‌نام این دوره باز نیست.'];
            }

            if ($course->capacity > 0 && $course->confirmed_count >= $course->capacity) {
                $reasons[] = ['code' => 'full', 'message' => 'ظرفیت دوره تکمیل است.'];
            }

            if ($this->alreadyEnrolled($student, $course)) {
                $reasons[] = ['code' => 'duplicate', 'message' => 'این دانش‌آموز قبلاً در این دوره ثبت‌نام شده است.'];
            }

            $duplicateOf = $this->sameSubjectConflict($course, $active);

            if ($duplicateOf !== null) {
                $reasons[] = [
                    'code' => 'same_subject',
                    'message' => 'درس «'.$course->subject?->name.'» در «'.$duplicateOf->title.'» ثبت‌نام شده است.',
                ];
            }

            $clash = $this->timeConflict($course, $busySessions);

            if ($clash !== null) {
                $reasons[] = [
                    'code' => 'time_conflict',
                    'message' => 'زمان این دوره با «'.$clash.'» تداخل دارد.',
                ];
            }

            $courseGrade = $this->courseGrade($course);

            if ($studentGrade !== null && $courseGrade !== null && $this->gradesDiffer($studentGrade, $courseGrade)) {
                $reasons[] = [
                    'code' => 'grade_mismatch',
                    'message' => 'این دوره برای پایهٔ '.$studentGrade['label'].' نیست.',
                ];
            }

            return [
                'course' => $course,
                'eligible' => $reasons === [],
                'reasons' => $reasons,
            ];
        });
    }

    /** @return Collection<int, Course> */
    public function eligibleFor(Student $student, ?int $gradeLevel = null): Collection
    {
        return $this->forStudent($student, $gradeLevel)
            ->filter(fn (array $row) => $row['eligible'])
            ->pluck('course');
    }

    /**
     * پایهٔ دانش‌آموز برای مقایسه.
     *
     * پارامتر قدیمی `$gradeLevel` (عدد پایهٔ subjects.grade_level) اگر داده شود حرف
     * اول را می‌زند؛ وگرنه پایهٔ ثبت‌شده روی خود دانش‌آموز خوانده می‌شود. دانش‌آموزِ
     * بدون پایه هرگز رد نمی‌شود: نبودِ پایه یعنی اطلاع نداریم، نه اینکه پایه‌اش
     * اشتباه است — و ثبت‌نام نباید به‌خاطر دادهٔ ناقص بسته شود.
     *
     * @return array{id: int|null, code: string|null, label: string}|null
     */
    private function studentGrade(Student $student, ?int $gradeLevel): ?array
    {
        if ($gradeLevel !== null) {
            return ['id' => null, 'code' => (string) $gradeLevel, 'label' => to_persian_digits($gradeLevel)];
        }

        $level = $student->gradeLevel;

        if ($level === null) {
            return null;
        }

        return ['id' => $level->id, 'code' => $level->code, 'label' => $level->name];
    }

    /**
     * پایهٔ مؤثر یک دوره: پایهٔ خود دوره، وگرنه پایهٔ درسش.
     *
     * همان ترتیبی که فهرست دوره‌ها نشان می‌دهد و فیلتر می‌زند، تا «مجاز» با آنچه
     * اپراتور می‌بیند یکی باشد.
     *
     * @return array{id: int|null, code: string|null, label: string}|null
     */
    private function courseGrade(Course $course): ?array
    {
        $level = $course->gradeLevel ?? $course->subject?->gradeLevel;

        if ($level !== null) {
            return ['id' => $level->id, 'code' => $level->code, 'label' => $level->name];
        }

        // legacy: subjects.grade_level یک عدد خام است (۱۰، ۱۱، ۱۲) و FK ندارد
        $legacy = $course->subject?->grade_level;

        if ($legacy === null) {
            return null;
        }

        return ['id' => null, 'code' => (string) $legacy, 'label' => to_persian_digits($legacy)];
    }

    /**
     * دو پایه وقتی فرق دارند که هر دو شناسه داشته باشند و شناسه‌هایشان فرق کند، یا
     * یک طرف legacy باشد و کدهایشان یکی نباشد. `grade_levels.code` همان چیزی است که
     * جدول برای اتصال‌های بعدی نگه داشته؛ پل بین FK و عدد قدیمیِ درس همین کد است.
     * طرفِ بدون کد یعنی «معلوم نیست» و معلوم‌نبودن رد نمی‌کند.
     *
     * @param  array{id: int|null, code: string|null, label: string}  $studentGrade
     * @param  array{id: int|null, code: string|null, label: string}  $courseGrade
     */
    private function gradesDiffer(array $studentGrade, array $courseGrade): bool
    {
        if ($studentGrade['id'] !== null && $courseGrade['id'] !== null) {
            return $studentGrade['id'] !== $courseGrade['id'];
        }

        if ($studentGrade['code'] === null || $courseGrade['code'] === null) {
            return false;
        }

        return $studentGrade['code'] !== $courseGrade['code'];
    }

    /** @return Collection<int, CourseEnrollment> */
    private function activeEnrollments(Student $student): Collection
    {
        return $student->enrollments()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->with('course')
            ->get();
    }

    private function alreadyEnrolled(Student $student, Course $course): bool
    {
        return $student->enrollments()
            ->where('course_id', $course->id)
            ->where('status', '!=', EnrollmentStatus::Cancelled->value)
            ->exists();
    }

    /** درسِ تکراری: همان درس در یک دورهٔ دیگر که قطعاً ثبت‌نام شده است. */
    private function sameSubjectConflict(Course $course, Collection $active): ?Course
    {
        return $active->first(
            fn (CourseEnrollment $enrollment) => $enrollment->course->subject_id === $course->subject_id
                && $enrollment->course_id !== $course->id
        )?->course;
    }

    /** عنوان دوره‌ای که با این یکی تداخل زمانی دارد. */
    private function timeConflict(Course $course, Collection $busySessions): ?string
    {
        foreach ($course->sessions as $session) {
            foreach ($busySessions as $busy) {
                if ($busy->course_id === $course->id) {
                    continue;
                }

                if ($session->overlapsWith($busy)) {
                    return $busy->course?->title ?? 'دورهٔ دیگر';
                }
            }
        }

        return null;
    }
}
