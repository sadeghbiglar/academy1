<?php

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Subject;
use App\Models\User;
use App\Services\TuitionBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| صدور خودکار شهریه (شماره 83)
|--------------------------------------------------------------------------|
| تکرارپذیری بر اساس (student_id, course_id, billing_period) است و ماه‌ها
| شمسی‌اند؛ اجرای دوم command نباید فاکتور تکراری بسازد.
*/

class TuitionBillingTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedEnrollment(Course $course, ?string $enrolledAt = '2026-09-23'): CourseEnrollment
    {
        return CourseEnrollment::factory()->confirmed()->create([
            'course_id' => $course->id,
            'enrolled_at' => $enrolledAt,
        ]);
    }

    public function test_once_cycle_creates_one_invoice_and_a_rerun_is_idempotent(): void
    {
        $course = Course::factory()->billing(BillingCycle::Once)->create(['base_fee' => 3_000_000]);
        $enrollment = $this->confirmedEnrollment($course);

        $billing = app(TuitionBilling::class);

        $this->assertSame(['created' => 1, 'skipped' => 0], $billing->run('2026-09-23'));
        $this->assertSame(['created' => 0, 'skipped' => 1], $billing->run('2026-09-23'));

        $invoice = Invoice::query()->sole();

        $this->assertSame($enrollment->student_id, $invoice->student_id);
        $this->assertSame($course->id, $invoice->course_id);
        $this->assertSame(3_000_000, $invoice->amount);
        $this->assertSame('once:1405/07', $invoice->billing_period);
        $this->assertSame('2026-09-23', $invoice->due_at->toDateString());
        $this->assertDatabaseHas('activity_logs', ['subject_type' => Invoice::class, 'subject_id' => $invoice->id]);
    }

    public function test_once_cycle_with_installments_creates_an_installment_plan(): void
    {
        $course = Course::factory()->billing(BillingCycle::Once, 3)->create(['base_fee' => 3_000_001]);
        $this->confirmedEnrollment($course);

        app(TuitionBilling::class)->run('2026-09-23');

        $invoice = Invoice::query()->sole();
        $installments = Installment::query()->where('invoice_id', $invoice->id)->orderBy('sequence')->get();

        $this->assertCount(3, $installments);
        $this->assertSame([1_000_000, 1_000_000, 1_000_001], $installments->pluck('amount')->all());
        $this->assertSame(3_000_001, $installments->sum('amount'));
    }

    public function test_monthly_cycle_uses_shamsi_months_only_when_due_and_splits_amount(): void
    {
        $course = Course::factory()->billing(BillingCycle::Monthly, 3)->create(['base_fee' => 3_000_000]);
        $this->confirmedEnrollment($course, '2026-09-23'); // ۱۴۰۵/۰۷/۰۱

        $billing = app(TuitionBilling::class);

        // تا نیمهٔ مهر فقط شهریهٔ مهر سررسید شده است
        $this->assertSame(['created' => 1, 'skipped' => 0], $billing->run('2026-10-07')); // ۱۴۰۵/۰۷/۱۵
        $this->assertSame(1_000_000, Invoice::query()->sole()->amount);
        $this->assertSame('monthly:1405/07', Invoice::query()->sole()->billing_period);

        // تا نیمهٔ آذر، آبان و آذر هم سررسید می‌شوند؛ تکراری اضافه نمی‌شود
        $this->assertSame(['created' => 2, 'skipped' => 1], $billing->run('2026-12-06')); // ۱۴۰۵/۰۹/۱۵
        $this->assertSame(3, Invoice::query()->count());
        $this->assertSame(3_000_000, (int) Invoice::query()->sum('amount'));
        $this->assertSame(
            ['monthly:1405/07', 'monthly:1405/08', 'monthly:1405/09'],
            Invoice::query()->orderBy('id')->pluck('billing_period')->all(),
        );

        // سررسیدها روزِ اولِ ماه شمسی‌اند، نه اولِ ماه میلادی
        foreach (Invoice::query()->get() as $invoice) {
            $this->assertStringEndsWith('/01', jalali_date($invoice->due_at));
        }
    }

    public function test_per_session_cycle_issues_weekly_periods(): void
    {
        $course = Course::factory()->billing(BillingCycle::PerSession, 3)->create(['base_fee' => 900_000]);
        $this->confirmedEnrollment($course, '2026-09-23');

        $billing = app(TuitionBilling::class);

        $this->assertSame(['created' => 1, 'skipped' => 0], $billing->run('2026-09-23'));
        $this->assertSame(['created' => 2, 'skipped' => 1], $billing->run('2026-10-20'));

        $this->assertSame(
            ['session:1', 'session:2', 'session:3'],
            Invoice::query()->orderBy('id')->pluck('billing_period')->all(),
        );
        $this->assertSame(300_000, (int) Invoice::query()->first()->amount);
        $this->assertSame(900_000, (int) Invoice::query()->sum('amount'));
    }

    public function test_pending_waitlisted_cancelled_and_unbilled_courses_are_skipped(): void
    {
        $manual = Course::factory()->create(['base_fee' => 1_000_000]);
        CourseEnrollment::factory()->create(['course_id' => $manual->id, 'status' => EnrollmentStatus::Confirmed]);

        $billed = Course::factory()->billing(BillingCycle::Once)->create(['base_fee' => 1_000_000]);
        CourseEnrollment::factory()->create(['course_id' => $billed->id, 'status' => EnrollmentStatus::Pending]);
        CourseEnrollment::factory()->waitlisted()->create(['course_id' => $billed->id]);
        CourseEnrollment::factory()->cancelled()->create(['course_id' => $billed->id]);

        $result = app(TuitionBilling::class)->run('2026-10-01');

        $this->assertSame(['created' => 0, 'skipped' => 0], $result);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_future_enrollment_is_not_billed_before_its_date(): void
    {
        $course = Course::factory()->billing(BillingCycle::Once)->create(['base_fee' => 2_000_000]);
        $this->confirmedEnrollment($course, '2026-10-10');

        $billing = app(TuitionBilling::class);

        $this->assertSame(['created' => 0, 'skipped' => 0], $billing->run('2026-10-01'));
        $this->assertSame(['created' => 1, 'skipped' => 0], $billing->run('2026-10-10'));
    }

    public function test_command_accepts_a_persian_jalali_date_and_rejects_an_invalid_one(): void
    {
        $course = Course::factory()->billing(BillingCycle::Monthly, 2)->create(['base_fee' => 2_000_000]);
        $this->confirmedEnrollment($course, '2026-09-23');

        $this->artisan('academy:issue-tuition', ['--date' => '۱۴۰۵/۰۷/۱۵'])
            ->assertSuccessful()
            ->expectsOutputToContain('فاکتورهای تازه: ۱');

        $this->assertSame(1, Invoice::query()->count());
        $this->assertSame('monthly:1405/07', Invoice::query()->sole()->billing_period);

        $this->artisan('academy:issue-tuition', ['--date' => '2026-10-07'])
            ->assertFailed();
    }

    public function test_courses_form_saves_and_loads_billing_settings(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::courses.index')
            ->set('showCreateModal', true)
            ->set([
                'new_title' => 'دورهٔ خودکار',
                'new_subject_id' => Subject::factory()->create()->id,
                'new_capacity' => '20',
                'new_session_count' => '10',
                'new_session_duration' => '90',
                'new_base_fee' => '4000000',
                'new_billing_cycle' => BillingCycle::Monthly->value,
                'new_billing_installments' => '4',
            ])
            ->call('createCourse')
            ->assertHasNoErrors();

        $course = Course::query()->where('title', 'دورهٔ خودکار')->sole();

        $this->assertSame(BillingCycle::Monthly, $course->billing_cycle);
        $this->assertSame(4, $course->billingPeriods());

        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::courses.index')
            ->call('editCourse', $course->id)
            ->assertSet('new_billing_cycle', BillingCycle::Monthly->value)
            ->assertSet('new_billing_installments', '4');
    }
}
