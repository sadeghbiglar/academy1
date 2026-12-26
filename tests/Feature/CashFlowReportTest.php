<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\CashFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| ترازنامهٔ جریان نقدی (#79)
|--------------------------------------------------------------------------|
| صورت سود و زیان جمع خالص را نشان می‌دهد؛ اینجا ورودی، برگشتی و خروجی
| جدا می‌شوند و ماندهٔ انباشتهٔ بازه به تفکیک ماه شمسی دیده می‌شود.
*/

class CashFlowReportTest extends TestCase
{
    use RefreshDatabase;

    private function cashFlow(): CashFlow
    {
        return app(CashFlow::class);
    }

    private function inflow(int $amount, string $paidAt = '2026-10-10'): Payment
    {
        $invoice = Invoice::issue(Student::factory()->create(), null, $amount);

        return Payment::pay($invoice, $amount, PaymentMethod::Cash, $paidAt);
    }

    // ── محاسبه ─────────────────────────────────────────────

    public function test_inflow_refunds_and_outflow_are_kept_apart_and_accumulated(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        Expense::record(ExpenseCategory::Rent, 'اجاره', 300_000, '2026-10-11');

        // امروز (۱۴۰۵/۱۰) هم پرداخت و هم برگشت و هم هزینه
        $payment = $this->inflow(500_000, now()->toDateString());
        $payment->reverse();
        Expense::record(ExpenseCategory::Other, 'متفرقه', 200_000, now()->toDateString());

        $rows = $this->cashFlow()->monthly();

        $mehr = $rows->firstWhere('month', '1405/07');
        $dey = $rows->firstWhere('month', '1405/10');

        $this->assertNotNull($mehr);
        $this->assertSame(1_000_000, $mehr['inflow']);
        $this->assertSame(0, $mehr['refunds']);
        $this->assertSame(300_000, $mehr['outflow']);
        $this->assertSame(700_000, $mehr['net']);
        $this->assertSame(700_000, $mehr['balance']);

        $this->assertNotNull($dey);
        $this->assertSame(500_000, $dey['inflow']);
        $this->assertSame(500_000, $dey['refunds']);
        $this->assertSame(200_000, $dey['outflow']);
        // خالص منفی دی نباید با «درآمد خالص» اشتباه شود
        $this->assertSame(-200_000, $dey['net']);
        $this->assertSame(500_000, $dey['balance']);
    }

    public function test_totals_match_the_rows(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        Expense::record(ExpenseCategory::Rent, 'اجاره', 250_000, '2026-10-11');

        $rows = $this->cashFlow()->monthly();
        $totals = $this->cashFlow()->totals($rows);

        $this->assertSame(1_000_000, $totals['inflow']);
        $this->assertSame(0, $totals['refunds']);
        $this->assertSame(250_000, $totals['outflow']);
        $this->assertSame(750_000, $totals['net']);
        $this->assertSame(750_000, $totals['balance']);
    }

    public function test_an_empty_range_has_no_rows_and_zero_totals(): void
    {
        // ۱ تا ۳۱ اکتبر بخشی از آبان (از ۲۳ اکتبر) را هم در بر می‌گیرد
        $rows = $this->cashFlow()->monthly('2026-10-01', '2026-10-31');
        $totals = $this->cashFlow()->totals($rows);

        $this->assertSame(['1405/07', '1405/08'], $rows->pluck('month')->all());
        $this->assertSame([0, 0], $rows->pluck('net')->all());
        $this->assertSame(0, $totals['balance']);
    }

    public function test_a_range_starting_mid_jalali_month_does_not_leak_the_previous_month(): void
    {
        // ۱ آبان ۱۴۰۵ = ۲۳ اکتبر؛ startOfMonth میلادی به ۱ اکتبر (مهر) می‌افتد
        $this->inflow(1_000_000, '2026-10-10');
        $this->inflow(400_000, '2026-10-25');

        $rows = $this->cashFlow()->monthly('2026-10-23', '2026-11-21');

        $this->assertSame(['1405/08'], $rows->pluck('month')->all());
        // پرداخت ۱۰ اکتبر (مهر) نباید در ورودی آبان بیاید، ولی ۲۵ اکتبر بله
        $this->assertSame(400_000, $rows[0]['inflow']);
    }

    public function test_a_date_range_limits_the_statement_and_restarts_the_running_balance(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        $this->inflow(400_000, '2026-11-10');

        // نوامبر از آبان شروع و تا ۹ آذر ادامه دارد
        $rows = $this->cashFlow()->monthly('2026-11-01', '2026-11-30');

        $this->assertSame(['1405/08', '1405/09'], $rows->pluck('month')->all());
        $this->assertSame(400_000, $rows[0]['balance']);
        // ماه بعدی بدون تراکنش است، ولی ماندهٔ انباشته ادامهٔ همان عدد است
        $this->assertSame(0, $rows[1]['inflow']);
        $this->assertSame(400_000, $rows[1]['balance']);
    }

    // ── صفحه و دسترسی ──────────────────────────────────────

    public function test_the_page_is_open_to_admin_and_finance(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        Expense::record(ExpenseCategory::Rent, 'اجاره', 300_000, '2026-10-11');

        foreach ([Role::Admin, Role::Finance] as $role) {
            $this->actingAs(User::factory()->role($role)->create());

            $this->get(route('reports.cash-flow'))
                ->assertOk()
                ->assertSee('ترازنامهٔ جریان نقدی')
                ->assertSee('۱۴۰۵/۰۷');
        }
    }

    public function test_reception_deputy_teacher_and_accountant_cannot_see_the_statement(): void
    {
        foreach ([Role::Reception, Role::Deputy, Role::Teacher] as $role) {
            $this->actingAs(User::factory()->role($role)->create());
            $this->get(route('reports.cash-flow'))->assertForbidden();
            $this->get(route('reports.cash-flow.export', ['format' => 'csv']))->assertForbidden();
        }
    }

    public function test_a_guest_is_sent_to_login(): void
    {
        $this->get(route('reports.cash-flow'))->assertRedirect(route('login'));
    }

    public function test_the_page_filters_by_jalali_range(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        $this->inflow(400_000, '2026-11-10');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('reports.cash-flow', ['from' => '۱۴۰۵/۰۸/۰۱', 'to' => '۱۴۰۵/۰۸/۳۰']))
            ->assertOk()
            ->assertSee('۱۴۰۵/۰۸')
            ->assertDontSee('۱۴۰۵/۰۷');
    }

    // ── خروجی ──────────────────────────────────────────────

    public function test_the_statement_can_be_exported_as_csv_excel_and_pdf(): void
    {
        $this->inflow(1_000_000, '2026-10-10');
        Expense::record(ExpenseCategory::Rent, 'اجاره', 300_000, '2026-10-11');

        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('reports.cash-flow.export', ['format' => 'csv']))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->get(route('reports.cash-flow.export', ['format' => 'excel']))
            ->assertOk();

        $this->get(route('reports.cash-flow.export', ['format' => 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
