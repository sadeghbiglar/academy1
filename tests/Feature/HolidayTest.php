<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Holiday;
use App\Models\User;
use App\Services\CalendarBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| تعطیلات رسمی (شماره 65)
|--------------------------------------------------------------------------|
| تا امروز هیچ مفهومی به نام تعطیلی در پروژه نبود؛ نه جدولی، نه ستونی، نه
| بررسی‌ای. حالا هر تعطیل یک ردیف با تاریخ میلادی است (نمایش شمسی) و تقویم
| ماه هم آن را نشان می‌دهد.
*/

class HolidayTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ── ثبت در تنظیمات ─────────────────────────────────────

    public function test_a_holiday_is_saved_and_listed_in_jalali_digits(): void
    {
        $this->actingAs($this->admin());

        // ۲۰۰۱/۰۸/۰۳ = ۱۳۸۰/۰۵/۱۲ — نمونهٔ شناخته‌شدهٔ پروژه
        Livewire::test('pages::settings.index')
            ->set('holidayName', 'عید نمونه')
            ->set('holidayDate', '2001-08-03')
            ->call('saveHoliday')
            ->assertHasNoErrors()
            ->assertSet('holidayName', '')
            ->assertSet('holidayDate', '');

        $holiday = Holiday::sole();

        $this->assertSame('2001-08-03', $holiday->observed_on->toDateString());
        // R9: ارقام نمایش فارسی
        $this->assertSame('۱۳۸۰/۰۵/۱۲', $holiday->jalaliLabel());
    }

    public function test_the_settings_page_shows_the_holiday_card(): void
    {
        Holiday::factory()->create(['name' => 'روز کارگر']);

        $this->actingAs($this->admin())
            ->get('/settings')
            ->assertOk()
            ->assertSee('تعطیلات رسمی')
            ->assertSee('روز کارگر');
    }

    public function test_a_holiday_needs_a_name(): void
    {
        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set('holidayName', '')
            ->set('holidayDate', '2001-08-03')
            ->call('saveHoliday')
            ->assertHasErrors(['holidayName']);

        $this->assertSame(0, Holiday::count());
    }

    public function test_two_holidays_cannot_share_a_date(): void
    {
        Holiday::factory()->create(['observed_on' => '2001-08-03']);

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set('holidayName', 'نام دیگر')
            ->set('holidayDate', '2001-08-03')
            ->call('saveHoliday')
            // به‌جای استثنای خام، پیام در همان فرم
            ->assertHasErrors(['holidayDate']);

        $this->assertSame(1, Holiday::count());
    }

    public function test_a_holiday_can_be_deleted(): void
    {
        $holiday = Holiday::factory()->create();

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->call('deleteHoliday', $holiday->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($holiday);
    }

    // ── تقویم ──────────────────────────────────────────────

    public function test_the_calendar_grid_marks_the_holiday_and_nothing_else(): void
    {
        $date = '2026-09-21';
        [$jy, $jm] = array_map('intval', explode('/', jalali_date($date)));

        Holiday::factory()->create(['name' => 'تعطیل آزمایشی', 'observed_on' => $date]);

        $grid = app(CalendarBuilder::class)->grid($jy, $jm);

        $cells = collect($grid)->flatten(1)->filter()->keyBy('date');

        $this->assertSame('تعطیل آزمایشی', $cells[$date]['holiday']);
        // بقیهٔ روزها باید null باشند نه رشتهٔ خالی
        $others = $cells->except($date)->pluck('holiday')->filter();
        $this->assertCount(0, $others);
    }

    public function test_a_holiday_on_the_last_day_of_the_month_is_not_lost(): void
    {
        // رگرسیون: مقایسهٔ رشته‌ایِ whereBetween در sqlite تعطیلِ آخرین روز
        // ماه را حذف می‌کرد چون «YYYY-MM-DD 00:00:00» > «YYYY-MM-DD» است
        $date = '2026-09-21';
        [$jy, $jm] = array_map('intval', explode('/', jalali_date($date)));

        $lastDate = miladi_date(sprintf('%04d/%02d/%02d', $jy, $jm, jalali_month_days($jy, $jm)));

        Holiday::factory()->create(['name' => 'آخر ماه', 'observed_on' => $lastDate]);

        $cells = collect(app(CalendarBuilder::class)->grid($jy, $jm))->flatten(1)->filter()->keyBy('date');

        $this->assertSame('آخر ماه', $cells[$lastDate]['holiday'] ?? null);
    }

    public function test_a_holiday_outside_the_month_does_not_leak_in(): void
    {
        $inMonth = '2026-09-21';
        [$jy, $jm] = array_map('intval', explode('/', jalali_date($inMonth)));

        Holiday::factory()->create(['observed_on' => '2026-12-31']);

        $grid = app(CalendarBuilder::class)->grid($jy, $jm);
        $cells = collect($grid)->flatten(1)->filter();

        $this->assertCount(0, $cells->pluck('holiday')->filter());
    }

    public function test_the_schedule_page_shows_the_holiday_badge(): void
    {
        Holiday::factory()->create([
            'name' => 'تعطیل امروز',
            'observed_on' => today()->toDateString(),
        ]);

        $this->actingAs($this->admin());

        Livewire::test('pages::schedule.index')
            ->assertSee('تعطیل')
            ->assertSee('تعطیل امروز');
    }

    // ── مجوز ───────────────────────────────────────────────

    public function test_a_role_without_settings_access_cannot_touch_holidays(): void
    {
        $holiday = Holiday::factory()->create();

        Livewire::actingAs(User::factory()->role(Role::Deputy)->create())
            ->test('pages::settings.index')
            ->call('saveHoliday')
            ->assertForbidden();

        Livewire::actingAs(User::factory()->role(Role::Deputy)->create())
            ->test('pages::settings.index')
            ->call('deleteHoliday', $holiday->id)
            ->assertForbidden();

        $this->assertModelExists($holiday);
    }
}
