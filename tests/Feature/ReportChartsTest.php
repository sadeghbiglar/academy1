<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Course;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\ReportCharts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| نمودارهای درآمد و هزینه در بازه‌های شمسی (شماره 97)
|--------------------------------------------------------------------------|
| درآمد از پرداخت‌ها (paid_at) و هزینه از هزینه‌ها (spent_at) محاسبه می‌شود.
*/

class ReportChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_day_range_returns_fourteen_points_and_sums(): void
    {
        $student = Student::factory()->create();
        $user = User::factory()->create();
        $invoice = Invoice::issue($student, Course::factory()->create(), 1000);

        // تاریخ‌ها نسبت به امروز محاسبه می‌شوند، نه ثابت: بازهٔ «روزانه»
        // ۱۴ روز منتهی به امروز است و شاخص ۱۲ یعنی دیروز. تاریخ مطلق
        // با گذشتن روز می‌شکست (نگاه کن به شکست این تست در ۲۰۲۶/۱۲/۳۰).
        Payment::pay($invoice, 300, PaymentMethod::Cash, now()->subDays(2)->toDateString());
        Payment::pay($invoice, 200, PaymentMethod::Cash, now()->subDay()->toDateString());
        Expense::create([
            'user_id' => $user->id,
            'category' => ExpenseCategory::Utilities->value,
            'title' => 'قیمت برق',
            'amount' => 150,
            'spent_at' => now()->subDay()->toDateString(),
        ]);

        $series = app(ReportCharts::class)->forRange('day');

        $this->assertCount(14, $series['labels']);
        $this->assertCount(14, $series['income']);
        $this->assertCount(14, $series['expense']);
        $this->assertSame(200, $series['income'][12]);
        $this->assertSame(150, $series['expense'][12]);
    }

    public function test_for_year_range_returns_one_bucket(): void
    {
        $series = app(ReportCharts::class)->forRange('year');

        $this->assertCount(1, $series['labels']);
        $this->assertSame(0, $series['income'][0]);
        $this->assertSame(0, $series['expense'][0]);
    }

    public function test_chart_page_is_available_for_admin_finance_staff_only(): void
    {
        foreach ([Role::Admin, Role::Finance, Role::Staff] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('reports.charts'))
                ->assertOk()
                ->assertSee('نمودارهای درآمد و هزینه');
        }

        foreach ([Role::Deputy, Role::Teacher] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('reports.charts'))
                ->assertForbidden();
        }

        auth()->logout();
        $this->get(route('reports.charts'))->assertRedirect(route('login'));
    }
}
