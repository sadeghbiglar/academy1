<?php

namespace Database\Seeders;

use App\Enums\AttendanceStatus;
use App\Enums\DiscountType;
use App\Enums\EnrollmentStatus;
use App\Enums\ExpenseCategory;
use App\Enums\GradeType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Discipline;
use App\Models\Discount;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Payroll;
use App\Models\PreviousEnrollment;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * دادهٔ عملیاتی نمونه: ثبت‌نام، حضور، نمره، فاکتور/پرداخت، هزینه، تخفیف،
 * حقوق، انضباط، مدارک و سابقهٔ تحصیل قبلی (issue #78).
 *
 * بدون این‌ها سامانه فقط هویت داشت و گزارش‌ها/داشبورد روی آموزشگاه تازه
 * خالی بود. هر بخش گاردِ «هیچ ردیفی نیست» دارد تا seed دوم چیزی نکند؛
 * اگر بخشی نیمه‌کاره باشد، همان بخش تکمیل می‌شود.
 */
class OperationsSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->whereIn('role', [Role::Admin->value, Role::SuperAdmin->value])->first()
            ?? User::query()->first();

        $this->seedEnrollmentsAndLearning();
        $this->seedFinance($admin);
        $this->seedPayrollsAndDiscipline($admin);

        $this->command?->info('Seeded operations: '
            .CourseEnrollment::count().' enrollments, '
            .Attendance::count().' attendances, '
            .Grade::count().' grades, '
            .Invoice::count().' invoices, '
            .Payment::count().' payments.');
    }

    /** ثبت‌نام + حضور + نمره (به همین ترتیب، چون هر کدام به قبلی وابسته است). */
    private function seedEnrollmentsAndLearning(): void
    {
        if (CourseEnrollment::query()->exists()) {
            return; // در همین seed دوباره نشود
        }

        $students = Student::query()->orderBy('id')->take(12)->get();
        $courses = Course::query()->orderBy('id')->take(6)->get();

        if ($students->isEmpty() || $courses->isEmpty()) {
            return; // بدون دانش‌آموز/دوره چیزی برای ثبت‌نام نیست
        }

        foreach ($courses as $index => $course) {
            // هر دوره ۲ تا ۳ دانش‌آموزِ متفاوت؛ دورتادور تا دانش‌آموزان
            // همگن پخش شوند نه اینکه همیشه یکی باشه
            $picked = $students->slice($index * 2, 3)->values();

            foreach ($picked as $student) {
                $enrollment = CourseEnrollment::create([
                    'student_id' => $student->id,
                    'course_id' => $course->id,
                    'enrolled_at' => now()->subWeeks(random_int(1, 8)),
                    'status' => EnrollmentStatus::Confirmed,
                    'discount' => 0,
                ]);

                $this->seedAttendance($student, $course);
                $this->seedGrades($student, $course);
            }
        }
    }

    private function seedAttendance(Student $student, Course $course): void
    {
        // فقط جلسه‌های تاریخ‌دارِ گذشته؛ جلسهٔ الگوی هفتگی session_date ندارد
        // و حضور برایش معنا ندارد (تاریخ هنوز مشخص نیست)
        $sessions = $course->sessions()
            ->whereNotNull('session_date')
            ->where('session_date', '<=', today()->toDateString())
            ->get();

        foreach ($sessions as $session) {

            // بیشتر حاضر، گاهی غایب/تأخیر — نه همه‌چیز یک‌شکل
            $status = match (random_int(1, 10)) {
                1 => AttendanceStatus::Absent,
                2 => AttendanceStatus::Late,
                default => AttendanceStatus::Present,
            };

            Attendance::firstOrCreate(
                [
                    'class_session_id' => $session->id,
                    'student_id' => $student->id,
                ],
                ['status' => $status],
            );
        }
    }

    private function seedGrades(Student $student, Course $course): void
    {
        $rows = [
            [GradeType::Continuous, 'مستمر', random_int(14, 20)],
            [GradeType::Final, 'پایان‌ترم', random_int(12, 20)],
        ];

        foreach ($rows as [$type, $title, $score]) {
            Grade::firstOrCreate(
                [
                    'student_id' => $student->id,
                    'course_id' => $course->id,
                    'type' => $type,
                ],
                [
                    'title' => $title,
                    'score' => $score,
                    'max_score' => 20,
                    'graded_at' => now()->toDateString(),
                ],
            );
        }
    }

    /** فاکتور برای هر ثبت‌نام، نیمی پرداخت‌شده و نیمی منتظر پرداخت. */
    private function seedFinance(?User $admin): void
    {
        if (Invoice::query()->exists()) {
            $this->seedExpensesAndDiscounts($admin);

            return;
        }

        $enrollments = CourseEnrollment::query()->with('course')->get();
        $number = 1001;

        foreach ($enrollments as $i => $enrollment) {
            $fee = (int) ($enrollment->course->base_fee ?? 0);

            if ($fee <= 0) {
                continue;
            }

            $invoice = Invoice::create([
                'number' => (string) $number++,
                'student_id' => $enrollment->student_id,
                'course_id' => $enrollment->course_id,
                'status' => InvoiceStatus::Issued,
                'amount' => $fee,
                'discount_amount' => 0,
                'payable' => $fee,
                'issued_at' => now()->subWeeks(3)->toDateString(),
                'due_at' => now()->addWeeks(1)->toDateString(),
            ]);

            // نیمی از فاکتورها جزئی پرداخت شده‌اند تا گزارش مانده چیزی برای
            // نشان دادن داشته باشد
            if ($i % 2 === 0) {
                Payment::pay(
                    $invoice,
                    intdiv($fee, 2),
                    PaymentMethod::Cash,
                    paidAt: now()->subWeek()->toDateString(),
                    by: $admin,
                );
            }
        }

        $this->seedExpensesAndDiscounts($admin);
    }

    private function seedExpensesAndDiscounts(?User $admin): void
    {
        if (Expense::query()->doesntExist()) {
            $expenses = [
                [ExpenseCategory::Rent, 'اجارهٔ محل', 30_000_000],
                [ExpenseCategory::Utilities, 'قبض برق و آب', 4_500_000],
                [ExpenseCategory::Supplies, 'لوازم‌التحریر', 2_200_000],
                [ExpenseCategory::Marketing, 'تبلیغات تلویزیونی', 8_000_000],
            ];

            foreach ($expenses as [$category, $title, $amount]) {
                Expense::create([
                    'user_id' => $admin?->id,
                    'category' => $category,
                    'title' => $title,
                    'amount' => $amount,
                    'spent_at' => now()->subWeeks(2)->toDateString(),
                ]);
            }
        }

        if (Discount::query()->doesntExist()) {
            Discount::create([
                'title' => 'تخفیف ثبت‌نام زودهنگام',
                'type' => DiscountType::Percent,
                'value' => 10,
                'starts_at' => now()->subMonth()->toDateString(),
                'expires_at' => now()->addMonth()->toDateString(),
                'reason' => 'ثبت‌نام پیش از مهر',
            ]);

            Discount::create([
                'title' => 'تخفیف خانوادهٔ کارکنان',
                'type' => DiscountType::Fixed,
                'value' => 1_500_000,
                'starts_at' => now()->subMonth()->toDateString(),
                'expires_at' => now()->addMonths(3)->toDateString(),
                'reason' => 'موافقت مدیر',
            ]);
        }
    }

    /** حقوق، انضباط، مدارک و سابقهٔ تحصیل قبلی. */
    private function seedPayrollsAndDiscipline(?User $admin): void
    {
        if (Payroll::query()->doesntExist() && Teacher::query()->exists()) {
            [$jy] = array_map('intval', explode('/', jalali_date(today())));
            $teachers = Teacher::query()->orderBy('id')->take(3)->get();

            foreach ($teachers as $t => $teacher) {
                foreach ([9, 10] as $month) {
                    $gross = 12_000_000 + $t * 1_000_000;
                    $insurance = (int) round($gross * 0.07);
                    $tax = (int) round($gross * 0.03);

                    $payroll = new Payroll([
                        'teacher_id' => $teacher->id,
                        'period_year' => $jy,
                        'period_month' => $month,
                        'days_worked' => 24,
                        'overtime_hours' => 0,
                        'gross' => $gross,
                        'insurance' => $insurance,
                        'tax' => $tax,
                        'status' => 'paid',
                        'paid_at' => sprintf('%04d-%02d-25', now()->year, $month),
                    ]);

                    // net در هوک saving حساب می‌شود؛ ولی DatabaseSeeder از
                    // WithoutModelEvents استفاده می‌کند و هوک خاموش است، پس
                    // همان مقدار درست را خودمان می‌گذاریم
                    $payroll->net = $gross - $insurance - $tax;
                    $payroll->save();
                }
            }
        }

        if (Discipline::query()->doesntExist() && Student::query()->exists() && $admin) {
            Discipline::factory()->count(6)->create([
                'student_id' => fn () => Student::query()->inRandomOrder()->value('id'),
                'user_id' => $admin->id,
            ]);
        }

        if (Document::query()->doesntExist() && Student::query()->exists() && $admin) {
            Document::factory()->count(5)->create([
                'student_id' => fn () => Student::query()->inRandomOrder()->value('id'),
                'user_id' => $admin->id,
            ]);
        }

        if (PreviousEnrollment::query()->doesntExist() && Student::query()->exists()) {
            PreviousEnrollment::factory()->count(8)->create([
                'student_id' => fn () => Student::query()->inRandomOrder()->value('id'),
            ]);
        }
    }
}
