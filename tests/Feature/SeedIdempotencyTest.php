<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Discipline;
use App\Models\Discount;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Grade;
use App\Models\Holiday;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Payroll;
use App\Models\PreviousEnrollment;
use App\Models\Setting;
use App\Models\Subject;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| دادهٔ نمونه باید تکرارپذیر باشد (شماره 9)
|
| db:seed روی پایگاه‌ای که قبلاً seed شده اجرا می‌شود — نصب نیمه‌کاره را کامل
| می‌کند و روی نصب سالم هیچ‌چیز نمی‌سازد. اگر seed دوم دورهٔ تازه بسازد، هر
| بار اجرا دادهٔ نمونه را دو برابر می‌کند و گزارش‌ها را از آب درمی‌آورد.
*/

class SeedIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_twice_does_not_duplicate_courses(): void
    {
        $this->seed(DatabaseSeeder::class);

        $courses = Course::count();
        $sessions = ClassSession::count();

        $this->assertNotSame(0, $courses, 'nothing was seeded at all');

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($courses, Course::count(), 'a second seed duplicated the courses');
        $this->assertSame($sessions, ClassSession::count(), 'a second seed duplicated the class sessions');
    }

    public function test_seeding_twice_does_not_duplicate_subjects(): void
    {
        $this->seed(DatabaseSeeder::class);

        $subjects = Subject::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($subjects, Subject::count(), 'a second seed duplicated the subjects');
    }

    /**
     * دادهٔ عملیاتی و مالی هم باید seed شود و seed دوم تکرارش نکند (#78).
     */
    public function test_operations_and_finance_are_seeded_and_stay_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);

        $models = [
            'course_enrollments' => CourseEnrollment::class,
            'grades' => Grade::class,
            'invoices' => Invoice::class,
            'payments' => Payment::class,
            'expenses' => Expense::class,
            'discounts' => Discount::class,
            'payrolls' => Payroll::class,
            'holidays' => Holiday::class,
            'academic_terms' => AcademicTerm::class,
            'disciplines' => Discipline::class,
            'documents' => Document::class,
            'previous_enrollments' => PreviousEnrollment::class,
        ];

        $before = [];

        foreach ($models as $name => $class) {
            $before[$name] = $class::count();
            $this->assertGreaterThan(0, $before[$name], "the seeder left {$name} empty");
        }

        $this->assertNotNull(Setting::get(Setting::ACADEMY_NAME), 'settings were not seeded');

        $this->seed(DatabaseSeeder::class);

        foreach ($models as $name => $class) {
            $this->assertSame($before[$name], $class::count(), "a second seed duplicated {$name}");
        }
    }

    /**
     * نصب نیمه‌کاره باید قابل ترمیم باشد، نه اینکه با شمارش کم بسته شود.
     */
    public function test_a_partially_seeded_set_is_topped_up_not_skipped(): void
    {
        $target = (new \ReflectionClass(SubjectSeeder::class))->getConstant('COURSE_COUNT');

        Course::factory()->count(5)->create();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($target, Course::count(), 'the seeder did not top up to its target');

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($target, Course::count(), 'the top-up overshot the target');
    }
}
