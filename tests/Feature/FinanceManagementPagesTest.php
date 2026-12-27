<?php

namespace Tests\Feature;

use App\Enums\DiscountType;
use App\Enums\ExpenseCategory;
use App\Enums\Role;
use App\Models\Discount;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| صفحه‌های مدیریت هزینه‌ها و تخفیف‌ها (شماره 81)
|--------------------------------------------------------------------------|
| هزینه با تاریخ خرج شمسی ثبت می‌شود و در جدول هم شمسی دیده می‌شود (نه ISO)؛
| تخفیف‌ها از قواعد مدل Discount استفاده می‌کنند و خطای مدل به فرم برمی‌گردد.
*/

class FinanceManagementPagesTest extends TestCase
{
    use RefreshDatabase;

    private function finance(): User
    {
        return User::factory()->role(Role::Finance)->create();
    }

    public function test_only_admin_and_finance_can_open_expenses_and_discounts(): void
    {
        foreach ([Role::Admin, Role::Finance] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('expenses.index'))->assertOk();
            $this->actingAs($user)->get(route('discounts.index'))->assertOk();
        }

        foreach ([Role::Teacher, Role::Deputy, Role::Staff, Role::Reception] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('expenses.index'))->assertForbidden();
            $this->actingAs($user)->get(route('discounts.index'))->assertForbidden();
        }
    }

    public function test_an_expense_is_recorded_with_a_jalali_date_and_shown_jalali(): void
    {
        $this->actingAs($this->finance());

        Livewire::test('pages::expenses.index')
            ->call('openCreate')
            ->set('expense_title', 'قبض برق مهر')
            ->set('category', ExpenseCategory::Utilities->value)
            ->set('amount', '۱٬۲۵۰٬۰۰۰')
            ->set('spent_at', '۱۴۰۵/۰۷/۱۲')
            ->set('notes', 'پرداختی از حساب آموزشگاه')
            ->call('saveExpense')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $expense = Expense::query()->where('title', 'قبض برق مهر')->sole();

        $this->assertSame(1_250_000, $expense->amount);
        $this->assertSame(ExpenseCategory::Utilities, $expense->category);
        $this->assertSame('2026-10-04', $expense->spent_at->toDateString());
        $this->assertSame(auth()->id(), $expense->user_id);

        $html = $this->actingAs($this->finance())
            ->get(route('expenses.index'))
            ->assertOk()
            ->assertSee('قبض برق مهر')
            ->assertSee(to_persian_digits('۱۴۰۵/۰۷/۱۲'))
            ->getContent();

        // تاریخ میلادی نباید در صفحه نشت کند
        $this->assertStringNotContainsString('2026-10-04', $html);
    }

    public function test_invalid_jalali_date_and_non_positive_amount_are_rejected(): void
    {
        $this->actingAs($this->finance());

        Livewire::test('pages::expenses.index')
            ->call('openCreate')
            ->set('expense_title', 'هزینهٔ تست')
            ->set('category', ExpenseCategory::Other->value)
            ->set('amount', '500000')
            ->set('spent_at', '2026-10-04')
            ->call('saveExpense')
            ->assertHasErrors(['spent_at']);

        Livewire::test('pages::expenses.index')
            ->call('openCreate')
            ->set('expense_title', 'هزینهٔ تست')
            ->set('category', ExpenseCategory::Other->value)
            ->set('amount', '۰')
            ->set('spent_at', '۱۴۰۵/۰۷/۱۲')
            ->call('saveExpense')
            ->assertHasErrors(['amount']);

        Livewire::test('pages::expenses.index')
            ->call('openCreate')
            ->set('expense_title', '')
            ->set('category', '')
            ->set('amount', '')
            ->set('spent_at', '')
            ->call('saveExpense')
            ->assertHasErrors(['expense_title', 'category', 'amount', 'spent_at']);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_an_expense_can_be_edited_and_deleted_with_confirmation(): void
    {
        $income = Expense::record(ExpenseCategory::Rent, 'اجاره', 5_000_000, '2026-09-01');

        Livewire::test('pages::expenses.index')
            ->call('openEdit', $income->id)
            ->assertSet('spent_at', to_persian_digits(jalali_date('2026-09-01')))
            ->set('expense_title', 'اجارهٔ شهریور')
            ->set('amount', '۵٬۵۰۰٬۰۰۰')
            ->set('spent_at', '۱۴۰۵/۰۶/۱۰')
            ->call('saveExpense')
            ->assertHasNoErrors();

        $income->refresh();
        $this->assertSame('اجارهٔ شهریور', $income->title);
        $this->assertSame(5_500_000, $income->amount);
        $this->assertSame('2026-09-01', $income->spent_at->toDateString());

        Livewire::test('pages::expenses.index')
            ->call('confirmDelete', $income->id)
            ->assertSet('showDeleteModal', true)
            ->call('deleteExpense')
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_expenses_page_filters_by_category_and_jalali_range(): void
    {
        Expense::record(ExpenseCategory::Rent, 'اجاره شهریور', 10_000_000, '2026-09-01');
        Expense::record(ExpenseCategory::Utilities, 'آب مهر', 2_000_000, '2026-10-04');

        $this->actingAs($this->finance());

        Livewire::test('pages::expenses.index')
            ->set('categoryFilter', ExpenseCategory::Rent->value)
            ->assertSee('اجاره شهریور')
            ->assertDontSee('آب مهر')
            ->set('categoryFilter', '')
            ->set('from', '۱۴۰۵/۰۷/۰۱')
            ->assertSee('آب مهر')
            ->assertDontSee('اجاره شهریور');
    }

    public function test_a_percent_discount_is_created_and_displayed_with_jalali_validity(): void
    {
        $this->actingAs($this->finance());

        Livewire::test('pages::discounts.index')
            ->call('openCreate')
            ->set('discount_title', 'تخفیف خواهر و برادر')
            ->set('type', DiscountType::Percent->value)
            ->set('value', '10')
            ->set('starts_at', '۱۴۰۵/۰۷/۰۱')
            ->set('expires_at', '۱۴۰۵/۰۹/۳۰')
            ->set('reason', 'دو دانش‌آموز از یک خانواده')
            ->call('saveDiscount')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $discount = Discount::query()->where('title', 'تخفیف خواهر و برادر')->sole();

        $this->assertSame(DiscountType::Percent, $discount->type);
        $this->assertSame(10, $discount->value);
        $this->assertSame(100_000, $discount->amountOn(1_000_000));
        $this->assertSame('2026-09-23', $discount->starts_at->toDateString());
        $this->assertSame('2026-12-21', $discount->expires_at->toDateString());

        $html = $this->actingAs($this->finance())
            ->get(route('discounts.index'))
            ->assertOk()
            ->assertSee('تخفیف خواهر و برادر')
            ->assertSee(to_persian_digits('۱۴۰۵/۰۹/۳۰'))
            ->getContent();

        $this->assertStringNotContainsString('2026-12-22', $html);
    }

    public function test_model_rules_block_percent_over_100_and_reversed_dates(): void
    {
        $this->actingAs($this->finance());

        Livewire::test('pages::discounts.index')
            ->call('openCreate')
            ->set('discount_title', 'تخفیف نامعتبر')
            ->set('type', DiscountType::Percent->value)
            ->set('value', '120')
            ->call('saveDiscount')
            ->assertHasErrors(['value']);

        Livewire::test('pages::discounts.index')
            ->call('openCreate')
            ->set('discount_title', 'بازهٔ برعکس')
            ->set('type', DiscountType::Fixed->value)
            ->set('value', '50000')
            ->set('starts_at', '۱۴۰۵/۰۸/۱۰')
            ->set('expires_at', '۱۴۰۵/۰۸/۰۱')
            ->call('saveDiscount')
            ->assertHasErrors(['expires_at']);

        $this->assertDatabaseCount('discounts', 0);
    }

    public function test_a_fixed_discount_is_edited_and_deleted(): void
    {
        $discount = Discount::create([
            'title' => 'تخفیف ثبت‌نام زودهنگام',
            'type' => DiscountType::Fixed,
            'value' => 300_000,
        ]);

        Livewire::test('pages::discounts.index')
            ->call('openEdit', $discount->id)
            ->set('discount_title', 'تخفیف ثبت‌نام زودهنگام (تمدید)')
            ->set('value', '۴۰۰۰۰۰')
            ->set('expires_at', '۱۴۰۵/۱۰/۰۱')
            ->call('saveDiscount')
            ->assertHasNoErrors();

        $discount->refresh();
        $this->assertSame(400_000, $discount->value);
        $this->assertSame('تخفیف ثبت‌نام زودهنگام (تمدید)', $discount->title);

        Livewire::test('pages::discounts.index')
            ->call('confirmDelete', $discount->id)
            ->call('deleteDiscount')
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseCount('discounts', 0);
    }

    public function test_discounts_page_filters_by_status(): void
    {
        Discount::create(['title' => 'فعال', 'type' => DiscountType::Fixed, 'value' => 1000]);
        Discount::create([
            'title' => 'آینده', 'type' => DiscountType::Fixed, 'value' => 1000,
            'starts_at' => now()->addDays(5)->toDateString(),
        ]);
        Discount::create([
            'title' => 'گذشته', 'type' => DiscountType::Fixed, 'value' => 1000,
            'expires_at' => now()->subDays(5)->toDateString(),
        ]);

        $this->actingAs($this->finance());

        Livewire::test('pages::discounts.index')
            ->set('statusFilter', 'active')
            ->assertSee('فعال')
            ->assertDontSee('آینده')
            ->assertDontSee('گذشته')
            ->set('statusFilter', 'scheduled')
            ->assertSee('آینده')
            ->assertDontSee('فعال')
            ->set('statusFilter', 'expired')
            ->assertSee('گذشته')
            ->assertDontSee('فعال');
    }
}
