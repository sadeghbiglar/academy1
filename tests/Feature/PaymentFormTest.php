<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Livewire\PaymentForm;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| فرم ثبت پرداخت (تکمیل شماره 64)
|--------------------------------------------------------------------------|
| این فرم تنها جایی بود که هنوز `<input type="date">` میلادی داشت و برچسبش
| صریحاً «میلادی» بود. حالا تاریخ از JalaliDatePicker می‌آید: ذخیره همچنان
| ISO می‌ماند و کاربر فقط شمسی می‌بیند. مسیر قدیمی route هم سرِ جایش است
| (tests/Feature/FinancePageTest.php) و هر دو به Payment::pay می‌رسند.
*/

class PaymentFormTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(int $amount = 2_000_000): Invoice
    {
        return Invoice::issue(Student::factory()->create(), null, $amount);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ── ظاهر ──────────────────────────────────────────────

    public function test_the_form_has_no_native_gregorian_date_input(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('finance.show', $this->invoice()))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('type="date"', $html);
        $this->assertStringNotContainsString('میلادی', $html);
        $this->assertStringContainsString('jalali-date-picker', $html);
    }

    // ── ثبت ───────────────────────────────────────────────

    public function test_a_payment_recorded_from_the_form_closes_the_invoice(): void
    {
        $this->actingAs($this->admin());
        $invoice = $this->invoice();

        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '2000000')
            ->set('method', 'cash')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2_000_000, $invoice->fresh()->paidAmount());
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'amount' => 2_000_000,
        ]);
    }

    public function test_persian_digits_are_normalized_before_validation(): void
    {
        // کاربر «۲٬۰۰۰٬۰۰۰» تایپ می‌کند؛ اگر این تبدیل نشود قاعدهٔ integer
        // رد می‌کند و پرداخت هرگز ثبت نمی‌شود (R3).
        $this->actingAs($this->admin());
        $invoice = $this->invoice();

        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '۲٬۰۰۰٬۰۰۰')
            ->set('method', 'cash')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(2_000_000, $invoice->fresh()->paidAmount());
    }

    public function test_an_empty_date_is_reported_in_persian_instead_of_saving_anything(): void
    {
        $this->actingAs($this->admin());
        $invoice = $this->invoice();

        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '1000')
            ->set('paidAt', '')
            ->call('save')
            ->assertHasErrors(['paidAt']);

        $this->assertSame(0, Payment::count());
    }

    // ── مجوز و وضعیت فاکتور ───────────────────────────────

    public function test_a_role_without_finance_access_cannot_record_a_payment(): void
    {
        // مجوزِ route کافی نیست: متد از جاوااسکریپت صدا زده می‌شود و باید
        // مستقل از رندرِ view بسته شود.
        $invoice = $this->invoice();

        Livewire::actingAs(User::factory()->role(Role::Teacher)->create())
            ->test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '1000')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, Payment::count());
    }

    public function test_a_paid_invoice_rejects_further_payments(): void
    {
        $this->actingAs($this->admin());
        $invoice = $this->invoice();

        // پرداخت کامل از مسیر دامنه؛ فاکتور همان لحظه Paid می‌شود.
        Payment::pay($invoice, 2_000_000);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);

        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '1000')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertHasErrors(['amount']);

        // فقط پرداخت نخست ثبت شده؛ فرم نباید دومی را هم رد کند.
        $this->assertSame(1, Payment::count());
    }

    public function test_a_card_payment_without_a_tracking_number_is_rejected(): void
    {
        // کارت به کارتِ بدون پیگیری یعنی سندِ قابل استناد نداشتن (R5).
        $this->actingAs($this->admin());
        $invoice = $this->invoice();

        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '500000')
            ->set('method', 'card')
            ->set('reference', '')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertHasErrors(['reference']);

        $this->assertSame(0, Payment::count());
    }
}
