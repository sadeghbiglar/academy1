<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\ExpenseCategory;
use App\Enums\InvoiceStatus;
use App\Enums\WeekDay;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Expense;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Services\DashboardReport;
use App\Services\ProfitAndLoss;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| داشبورد مدیریتی (شماره 59)
|--------------------------------------------------------------------------
| اعداد کارت‌ها باید با دادهٔ تست یکی باشند و «امروز» باید شمسی حساب شود:
| مرز ماه شمسی با ماه میلادی جور نیست، پس یک پرداخت در آخرین روز ماهِ قبل
| نباید در «درآمد ماه» بیفتد — حتی اگر همین دیروز ثبت شده باشد.
*/

class DashboardReportTest extends TestCase
{
    use RefreshDatabase;

    private function report(): DashboardReport
    {
        return new DashboardReport;
    }

    /** اولین روز ماه شمسیِ جاری، میلادی. */
    private function firstDayOfCurrentJalaliMonth(): string
    {
        return miladi_date(sprintf(
            '%04d/%02d/01',
            (int) jalali_date(now(), 'Y'),
            (int) jalali_date(now(), 'm'),
        ));
    }

    /** آخرین روز ماه شمسیِ قبل — همیشه بیرون از ماه جاری، هر روزی که امروز باشد. */
    private function lastDayOfPreviousJalaliMonth(): string
    {
        return Carbon::parse($this->firstDayOfCurrentJalaliMonth())
            ->subDay()
            ->toDateString();
    }

    /** شنبهٔ هفتهٔ جاری (شمسی از شنبه شروع می‌شود). */
    private function saturdayOfCurrentWeek(): Carbon
    {
        return today()->subDays(WeekDay::fromDate(today())->value - 1);
    }

    // ── کارت‌ها ─────────────────────────────────────────────

    public function test_active_students_counts_only_active_profiles(): void
    {
        StudentProfile::factory()->active()->count(3)->create();
        StudentProfile::factory()->count(2)->create();

        $this->assertSame(3, $this->report()->activeStudents());
    }

    public function test_a_student_without_a_profile_is_not_active(): void
    {
        Student::factory()->count(2)->create();

        $this->assertSame(0, $this->report()->activeStudents());
    }

    public function test_today_sessions_count_dated_and_weekly_classes_only(): void
    {
        $course = Course::factory()->create(['starts_at' => '2020-01-01']);
        $other = Course::factory()->create(['starts_at' => '2020-01-01']);

        // جلسهٔ تاریخ‌دارِ امروز
        ClassSession::factory()->create([
            'course_id' => $course->id,
            'session_date' => today()->toDateString(),
        ]);

        // الگوی هفتگی در روزِ امروز — باید امروز وقوع داشته باشد
        ClassSession::factory()
            ->at(WeekDay::fromDate(today())->value, 9 * 60, 11 * 60)
            ->create(['course_id' => $course->id]);

        // جلسهٔ فردا نباید شمرده شود
        ClassSession::factory()->create([
            'course_id' => $other->id,
            'session_date' => today()->addDay()->toDateString(),
        ]);

        $this->assertSame(2, $this->report()->todaySessions()->count());
    }

    public function test_month_income_uses_the_shamsi_month_boundary(): void
    {
        $student = Student::factory()->create();

        $inside = Invoice::issue($student, null, 1_000_000);
        Payment::pay($inside, 1_000_000, paidAt: today()->toDateString());

        // دیروزِ میلادی ممکن است اول ماه شمسیِ جاری باشد، پس با تاریخِ دقیق
        // آخر ماه قبل می‌سنجیم نه با «یک روز پیش»
        $outside = Invoice::issue($student, null, 2_000_000);
        Payment::pay($outside, 2_000_000, paidAt: $this->lastDayOfPreviousJalaliMonth());

        $this->assertSame(1_000_000, $this->report()->monthIncome());
    }

    public function test_debtors_count_students_with_an_open_balance(): void
    {
        $debtor = Student::factory()->create();
        Invoice::issue($debtor, null, 1_000_000);

        $settled = Student::factory()->create();
        Payment::pay(Invoice::issue($settled, null, 500_000), 500_000);

        // پولِ بیشتر از فاکتور بستانکاری است، نه بدهی
        $credited = Student::factory()->create();
        Payment::pay(Invoice::issue($credited, null, 100_000), 300_000);

        Student::factory()->create();

        $this->assertSame(1, $this->report()->debtors());
    }

    public function test_attendance_rate_is_computed_for_the_current_shamsi_month(): void
    {
        $todaySession = ClassSession::factory()->create([
            'session_date' => today()->toDateString(),
        ]);
        $previousSession = ClassSession::factory()->create([
            'session_date' => $this->lastDayOfPreviousJalaliMonth(),
        ]);

        // هر وضعیت روی یک دانش‌آموز: یکتایی (جلسه، دانش‌آموز) در پایگاه داده است
        $students = Student::factory()->count(4)->create();

        Attendance::factory()->create([
            'class_session_id' => $todaySession->id,
            'student_id' => $students[0]->id,
            'status' => AttendanceStatus::Present,
        ]);
        Attendance::factory()->create([
            'class_session_id' => $todaySession->id,
            'student_id' => $students[1]->id,
            'status' => AttendanceStatus::Late,
        ]);
        Attendance::factory()->create([
            'class_session_id' => $todaySession->id,
            'student_id' => $students[2]->id,
            'status' => AttendanceStatus::Absent,
        ]);
        // موجه از مخرج کم می‌شود و ماه قبل اصلاً داخل بازه نیست
        Attendance::factory()->create([
            'class_session_id' => $todaySession->id,
            'student_id' => $students[3]->id,
            'status' => AttendanceStatus::Excused,
        ]);
        Attendance::factory()->create([
            'class_session_id' => $previousSession->id,
            'student_id' => $students[0]->id,
            'status' => AttendanceStatus::Absent,
        ]);

        $rate = $this->report()->attendanceRate();

        $this->assertSame(3, $rate['total']);
        $this->assertSame(66.67, $rate['rate']);
        $this->assertSame(1, $rate['absent']);
    }

    public function test_attendance_rate_is_null_when_nothing_was_marked(): void
    {
        $this->assertNull($this->report()->attendanceRate()['rate']);
    }

    // ── نمودارها ────────────────────────────────────────────

    public function test_enrollment_trend_returns_six_shamsi_months_oldest_first(): void
    {
        $months = $this->report()->enrollmentTrend(6);

        $this->assertCount(6, $months);

        $current = sprintf(
            '%04d/%02d',
            (int) jalali_date(now(), 'Y'),
            (int) jalali_date(now(), 'm'),
        );

        $this->assertSame($current, $months->last()['key']);

        // ثبت‌نامِ امروز در ماه جاری، لغوشده نیست و باید شمرده شود
        CourseEnrollment::factory()->create([
            'enrolled_at' => today()->toDateString(),
            'status' => EnrollmentStatus::Confirmed,
        ]);
        CourseEnrollment::factory()->cancelled()->create([
            'enrolled_at' => today()->toDateString(),
        ]);
        CourseEnrollment::factory()->create([
            'enrolled_at' => $this->lastDayOfPreviousJalaliMonth(),
            'status' => EnrollmentStatus::Confirmed,
        ]);

        $fresh = $this->report()->enrollmentTrend(6);

        $this->assertSame(1, $fresh->last()['value']);

        // ماهِ قبلِ شمسی، نه دیروزِ میلادی
        $this->assertSame(1, $fresh->slice(-2, 1)->first()['value']);
        $this->assertSame(2, $fresh->sum('value'));
    }

    public function test_income_trend_matches_the_profit_and_loss_report_month_by_month(): void
    {
        $student = Student::factory()->create();
        Payment::pay(
            Invoice::issue($student, null, 700_000),
            700_000,
            paidAt: today()->toDateString(),
        );

        $months = $this->report()->incomeTrend(6);
        $pnl = new ProfitAndLoss;

        $this->assertCount(6, $months);

        foreach ($months as $month) {
            $this->assertSame(
                $pnl->income($month['from'], $month['to']),
                $month['value'],
                "درآمد ماه {$month['key']} با گزارش سود و زیان نمی‌خواند",
            );
        }

        $this->assertSame(700_000, $months->last()['value']);
    }

    public function test_weekly_attendance_is_split_across_the_seven_days_of_the_week(): void
    {
        $saturday = $this->saturdayOfCurrentWeek();
        $friday = $saturday->copy()->addDays(6);
        $nextSaturday = $saturday->copy()->addDays(7);

        $course = Course::factory()->create(['starts_at' => '2020-01-01']);
        $student = Student::factory()->create();

        foreach ([$saturday, $friday, today(), $nextSaturday] as $date) {
            $session = ClassSession::factory()->create([
                'course_id' => $course->id,
                'session_date' => $date->toDateString(),
            ]);

            Attendance::factory()->create([
                'class_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => AttendanceStatus::Present,
            ]);
        }

        $days = $this->report()->weeklyAttendance();

        $this->assertCount(7, $days);
        $this->assertSame('شنبه', $days->first()['label']);
        $this->assertSame('جمعه', $days->last()['label']);

        // جمعهٔ هفتهٔ جاری باید داخل بازه باشد (مرز بالا) و شنبهٔ هفتهٔ بعد
        // بیرون از آن — هر دو با مقایسهٔ تاریخی سنجیده می‌شوند نه رشته‌ای
        $this->assertSame(3, $days->sum('present'));
    }

    // ── کارهای امروز ────────────────────────────────────────

    public function test_due_installments_include_today_but_not_covered_or_future_ones(): void
    {
        $student = Student::factory()->create();

        // سررسیدِ امروز، پرداخت‌نشده — باید بیاید
        $open = Invoice::issue($student, null, 3_000_000);
        Installment::plan($open, [today()->toDateString(), today()->addDays(30)->toDateString()]);

        // سررسیدِ امروز که پوشش داده شده — نباید بیاید
        $covered = Invoice::issue($student, null, 3_000_000);
        Installment::plan($covered, [today()->toDateString(), today()->addDays(30)->toDateString()]);
        Payment::pay($covered, 1_500_000);

        // سررسیدِ آینده — نباید بیاید
        $future = Invoice::issue($student, null, 3_000_000);
        Installment::plan($future, [
            today()->addDays(10)->toDateString(),
            today()->addDays(40)->toDateString(),
        ]);

        $due = $this->report()->dueInstallments();

        $this->assertCount(1, $due);
        $this->assertSame($open->id, $due->first()->invoice_id);
        $this->assertSame(1, $due->first()->sequence);
    }

    public function test_a_cancelled_invoice_has_no_due_installment(): void
    {
        $student = Student::factory()->create();

        $invoice = Invoice::issue($student, null, 3_000_000);
        Installment::plan($invoice, [today()->toDateString(), today()->addDays(30)->toDateString()]);
        $invoice->update(['status' => InvoiceStatus::Cancelled]);

        $this->assertCount(0, $this->report()->dueInstallments());
    }

    public function test_new_absences_come_from_todays_dated_sessions_only(): void
    {
        $today = ClassSession::factory()->create(['session_date' => today()->toDateString()]);
        $tomorrow = ClassSession::factory()->create(['session_date' => today()->addDay()->toDateString()]);

        $students = Student::factory()->count(2)->create();

        Attendance::factory()->absent()->create([
            'class_session_id' => $today->id,
            'student_id' => $students[0]->id,
        ]);
        // حاضر، غیبت نیست
        Attendance::factory()->create([
            'class_session_id' => $today->id,
            'student_id' => $students[1]->id,
        ]);
        // غیبتِ فردا هنوز رخ نداده
        Attendance::factory()->absent()->create([
            'class_session_id' => $tomorrow->id,
            'student_id' => $students[1]->id,
        ]);

        $absences = $this->report()->newAbsences();

        $this->assertCount(1, $absences);
        $this->assertSame($students[0]->id, $absences->first()->student_id);
    }
    // ── روند هزینه ─────────────────────────────────────────

    public function test_the_expense_trend_uses_the_profit_and_loss_numbers(): void
    {
        Expense::record(ExpenseCategory::Rent, 'اجاره', 2_000_000, now()->toDateString());

        $trend = $this->report()->expenseTrend(12);

        $this->assertCount(12, $trend);
        $this->assertSame(2_000_000, $trend->last()['value']);
        // ماه‌های بدون هزینه صفر می‌مانند، حذف نمی‌شوند
        $this->assertSame(0, $trend->first()['value']);
    }

    public function test_expense_trend_is_empty_friendly_and_oldest_first(): void
    {
        $trend = $this->report()->expenseTrend(6);

        $this->assertCount(6, $trend);
        $this->assertSame(
            $trend->pluck('key')->sort()->values()->all(),
            $trend->pluck('key')->all(),
        );
        $this->assertSame(0, $trend->sum('value'));
    }
}
