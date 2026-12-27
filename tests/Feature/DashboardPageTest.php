<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| صفحهٔ داشبورد (شماره 59)
|--------------------------------------------------------------------------
| مجوز در خودِ صفحه اعمال می‌شود: هر کارت و هر نمودار فقط برای نقشی که
| اجازهٔ دیدن همان بخش را دارد رندر می‌شود. عددِ کارت باید همان چیزی باشد
| که سرویس حساب کرده، نه چیزی که صفحه از جای دیگری آورده باشد.
*/

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    private function user(Role $role): User
    {
        return User::factory()->role($role)->create();
    }

    /** مقدار یک کارت از دادهٔ view، یا شکست اگر کارت نبود. */
    private function cardValue(array $cards, string $label): int|float|null
    {
        foreach ($cards as $card) {
            if ($card['label'] === $label) {
                return $card['value'];
            }
        }

        $this->fail("کارت «{$label}» رندر نشد");
    }

    private function labels(array $cards): array
    {
        return array_column($cards, 'label');
    }

    public function test_an_admin_sees_every_management_card_with_the_right_number(): void
    {
        StudentProfile::factory()->active()->count(3)->create();

        Livewire::actingAs($this->user(Role::Admin))
            ->test('pages::dashboard.index')
            ->assertOk()
            ->assertViewHas('cards', function (array $cards) {
                $this->assertSame(3, $this->cardValue($cards, 'دانش‌آموز فعال'));
                $this->assertSame(0, $this->cardValue($cards, 'کلاس امروز'));
                $this->assertSame(0, $this->cardValue($cards, 'بدهکاران'));

                return true;
            })
            ->assertSee('کارهای امروز');
    }

    public function test_a_teacher_sees_schedule_and_attendance_but_no_money(): void
    {
        $labels = $this->labels(
            $this->viewCards(Role::Teacher)
        );

        $this->assertContains('کلاس امروز', $labels);
        $this->assertContains('نرخ حضور ماه', $labels);

        // نه درآمد، نه بدهکار — دبیر به پول دسترسی ندارد
        $this->assertNotContains('بدهکاران', $labels);
        $this->assertFalse(
            (bool) array_filter($labels, fn (string $label) => str_starts_with($label, 'درآمد ')),
            'دبیر نباید کارت درآمد ببیند',
        );
    }

    public function test_reception_sees_money_but_not_schedule_or_attendance(): void
    {
        $labels = $this->labels($this->viewCards(Role::Reception));

        $this->assertContains('بدهکاران', $labels);
        $this->assertNotContains('کلاس امروز', $labels);
        $this->assertNotContains('نرخ حضور ماه', $labels);
    }

    public function test_the_dashboard_renders_the_charts_and_the_todays_tasks_block(): void
    {
        $this->actingAs($this->user(Role::Admin))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('روند ثبت‌نام')
            ->assertSee('درآمد و هزینه ۱۲ ماه')
            ->assertSee('حضور هفته')
            ->assertSee('کارهای امروز')
            ->assertSee('قسط‌های سررسیدشده')
            ->assertSee('cdn.jsdelivr.net/npm/chart.js')
            ->assertSee('chart-enrollments')
            ->assertSee('chart-finance')
            ->assertSee('chart-attendance');
    }

    public function test_a_role_without_the_section_sees_no_chart_for_it(): void
    {
        // پذیرش ثبت‌نام و فاکتور می‌زند، نه حضور کلاس
        $html = $this->actingAs($this->user(Role::Reception))
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('روند ثبت‌نام', $html);
        $this->assertStringNotContainsString('حضور هفته', $html);
        // نمودار حضور هم برای پذیرش ساخته نمی‌شود
        $this->assertStringNotContainsString('chart-attendance', $html);
    }

    /** کارت‌هایی که صفحه برای این نقش می‌سازد. */
    private function viewCards(Role $role): array
    {
        $cards = [];

        Livewire::actingAs($this->user($role))
            ->test('pages::dashboard.index')
            ->assertViewHas('cards', function (array $captured) use (&$cards) {
                $cards = $captured;

                return true;
            });

        return $cards;
    }
}
