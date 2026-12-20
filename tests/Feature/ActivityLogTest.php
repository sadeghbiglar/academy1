<?php

namespace Tests\Feature;

use App\Enums\GradeType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| ثبت رویدادها / Audit Log (شماره 62)
|
| جدول activity_log جواب این پرسش است: «این عدد از کجا آمده؟» وقتی خانواده
| دربارهٔ نمره یا مبلغ فاکتور شکایت می‌کند، باید فهمید چه کسی، چه چیزی را،
| از چه مقداری به چه مقداری عوض کرده — و با چه IP.
|
| فقط رکوردهای حساس لاگ می‌شوند (مالی و نمره): لاگِ هر ذخیره، هم جدول را
| پر می‌کند و هم سؤال «چه کسی نمره را عوض کرده؟» را در ده‌ها سطر بی‌ربط
| گم می‌کند.
*/

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->role(Role::Admin)->create();
    }

    private function invoice(int $amount = 2_000_000): Invoice
    {
        return Invoice::issue(Student::factory()->create(), null, $amount);
    }

    /** لاگِ یک رکورد، صرف‌نظر از رویداد. */
    private function logsFor(string $type, ?int $id = null)
    {
        return ActivityLog::query()
            ->where('subject_type', $type)
            ->when($id !== null, fn ($query) => $query->where('subject_id', $id))
            ->orderBy('id');
    }

    // ── ثبت ────────────────────────────────────────────────

    public function test_creating_a_record_writes_a_log_entry(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        // یک درخواست HTTP تا request (و در نتیجه IP) در کانتینر باشد؛ لاگ بدون
        // IP به‌درد تحقیق نمی‌خورد و IP فقط از همین‌جا به دست می‌آید
        $this->get(route('finance.index'))->assertOk();

        $invoice = $this->invoice();

        $log = $this->logsFor(Invoice::class, $invoice->id)->first();

        $this->assertNotNull($log);
        $this->assertSame('created', $log->event);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertNull($log->before);
        $this->assertSame($invoice->number, $log->after['number']);
        $this->assertNotNull($log->created_at);
    }

    public function test_updating_a_record_keeps_the_values_before_and_after(): void
    {
        $student = Student::factory()->create();
        $course = Course::factory()->create();
        $grade = Grade::record($student, $course, GradeType::Homework, 'تکلیف اول', 18);

        $grade->update(['score' => 15]);

        $log = $this->logsFor(Grade::class, $grade->id)
            ->where('event', ActivityLog::UPDATED)
            ->first();

        $this->assertNotNull($log);
        // قبل و بعد باید هر دو باشند؛ فقط «۱۵» ذخیره کردن یعنی نمی‌شود فهمید
        // نمره قبلاً چه بوده و شکایت بدون پاسخ می‌ماند
        $this->assertEqualsWithDelta(18.0, (float) $log->before['score'], 0.01);
        $this->assertEqualsWithDelta(15.0, (float) $log->after['score'], 0.01);
        // فقط ستون‌های عوض‌شده ثبت می‌شوند، نه کل ردیف
        $this->assertArrayNotHasKey('student_id', $log->before);
    }

    public function test_deleting_a_record_keeps_what_it_held(): void
    {
        $invoice = $this->invoice();
        $number = $invoice->number;

        $invoice->delete();

        $log = $this->logsFor(Invoice::class, $invoice->id)
            ->where('event', ActivityLog::DELETED)
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($number, $log->before['number']);
        $this->assertNull($log->after);
    }

    public function test_a_log_entry_is_written_even_without_a_signed_in_user(): void
    {
        // اجرا از کنسول یا seed کاربری ندارد؛ نبودِ کاربر نباید یعنی نبودِ سابقه
        $invoice = $this->invoice();

        $log = $this->logsFor(Invoice::class, $invoice->id)->first();

        $this->assertNotNull($log);
        $this->assertNull($log->user_id);
    }

    public function test_saving_without_any_change_writes_nothing(): void
    {
        $invoice = $this->invoice();

        // ذخیرهٔ بی‌تغییر نباید «ویرایش» ثبت کند؛ وگرنه هر بار باز کردنِ صفحه
        // که ذخیره‌ای داشته باشد یک رویداد بی‌معنا می‌سازد
        $invoice->save();

        $this->assertSame(0, $this->logsFor(Invoice::class, $invoice->id)
            ->where('event', ActivityLog::UPDATED)
            ->count());
    }

    public function test_the_log_itself_is_not_logged(): void
    {
        // رکوردِ خودِ activity_log نباید رکوردِ activity_log بسازد؛ وگرنه هر
        // ذخیره یک‌جا دو ردیف می‌نویسد و جدول بی‌انتها رشد می‌کند
        $this->invoice();
        $log = ActivityLog::query()->first();
        $before = ActivityLog::query()->count();

        $log->update(['ip_address' => '10.0.0.9']);

        $this->assertSame($before, ActivityLog::query()->count());
        $this->assertSame(0, $this->logsFor(ActivityLog::class)->count());
    }

    // ── نمایش ──────────────────────────────────────────────

    public function test_the_invoice_page_shows_the_change_history(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('finance.index'))->assertOk();

        $invoice = $this->invoice(1_000_000);
        $invoice->update(['amount' => 1_500_000]);

        $this->get(route('finance.show', $invoice))
            ->assertOk()
            ->assertSee('تاریخچهٔ تغییرات')
            ->assertSee('ویرایش')
            ->assertSee(to_persian_digits(number_format(1_000_000)));
    }

    public function test_the_student_page_shows_the_grade_history(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('students.index'))->assertOk();

        $student = Student::factory()->create();
        $grade = Grade::record($student, Course::factory()->create(), GradeType::Quiz, 'کوییز اول', 18);
        $grade->update(['score' => 12]);

        $this->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('تاریخچهٔ تغییرات')
            ->assertSee('ویرایش');
    }

    public function test_a_finance_user_does_not_see_the_grade_history(): void
    {
        // امور مالی نمره نمی‌بیند؛ سابقهٔ تغییر نمره هم نباید ببیند، وگرنه
        // پنهان‌کردن خودِ نمره بی‌معنا می‌شود
        $this->actingAs(User::factory()->role(Role::Finance)->create());

        $student = Student::factory()->create();
        Grade::record($student, Course::factory()->create(), GradeType::Quiz, 'کوییز اول', 18);

        $this->get(route('students.show', $student))
            ->assertOk()
            ->assertDontSee('تاریخچهٔ تغییرات');
    }

    public function test_a_payment_recorded_over_http_stores_the_ip(): void
    {
        $this->actingAs(User::factory()->role(Role::Finance)->create());
        $this->get(route('finance.index'))->assertOk();

        $invoice = $this->invoice();
        $this->post(route('finance.payments.store', $invoice), [
            'amount' => 500_000,
            'method' => PaymentMethod::Cash->value,
            'paid_at' => now()->toDateString(),
        ])->assertRedirect();

        $log = $this->logsFor(Payment::class)->first();

        $this->assertNotNull($log);
        $this->assertSame('created', $log->event);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame(auth()->id(), $log->user_id);
        $this->assertSame(500_000, (int) $log->after['amount']);
    }
}
