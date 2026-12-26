<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| سال/ترم تحصیلی با بازهٔ واقعی (شماره 66)
|--------------------------------------------------------------------------|
| پیش از این فقط دو رشتهٔ متنی برای سربرگ چاپ بود و هیچ‌جا با تاریخ
| مقایسه نمی‌شد. حالا بازهٔ شمسی ثبت می‌شود، ذخیره میلادی می‌ماند، دو ترم
| هم‌پوشان پذیرفته نمی‌شود و فقط یکی «جاری» است.
*/

class AcademicTermTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /** ۱۳۸۰/۰۵/۱۲ شمسی = ۲۰۰۱/۰۸/۰۳ میلادی — نمونهٔ شناخته‌شده در پروژه. */
    private function jalaliBirthday(): string
    {
        return '2001-08-03';
    }

    // ── ثبت ────────────────────────────────────────────────

    public function test_a_term_is_saved_with_gregorian_storage_and_jalali_display(): void
    {
        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set([
                'termName' => 'ترم اول ۱۴۰۵–۱۴۰۶',
                'termStart' => $this->jalaliBirthday(),
                'termEnd' => '2001-12-31',
            ])
            ->call('saveTerm')
            ->assertHasNoErrors()
            ->assertSet('termName', '');

        $term = AcademicTerm::firstOrFail();

        $this->assertSame('2001-08-03', $term->starts_on->toDateString());
        $this->assertSame('2001-12-31', $term->ends_on->toDateString());

        // نمایش باید شمسی و با ارقام فارسی باشد (R1)
        $this->assertStringContainsString('۱۳۸۰/۰۵/۱۲', $term->jalaliRange());
        $this->assertStringContainsString('۱۳۸۰/۱۰/۱۰', $term->jalaliRange());
    }

    public function test_the_settings_page_lists_the_terms(): void
    {
        $term = AcademicTerm::factory()->create(['name' => 'ترم دوم ۱۴۰۵']);

        $this->actingAs($this->admin())
            ->get('/settings')
            ->assertOk()
            ->assertSee('بازهٔ سال/ترم تحصیلی')
            ->assertSee('ترم دوم ۱۴۰۵')
            ->assertSee($term->jalaliRange());
    }

    // ── قواعد بازه ─────────────────────────────────────────

    public function test_a_term_ending_before_it_starts_is_rejected(): void
    {
        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set([
                'termName' => 'ترم برعکس',
                'termStart' => '2026-12-01',
                'termEnd' => '2026-11-01',
            ])
            ->call('saveTerm')
            ->assertHasErrors(['termName']);

        $this->assertSame(0, AcademicTerm::count());
    }

    public function test_an_overlapping_term_is_rejected(): void
    {
        AcademicTerm::factory()->create([
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
        ]);

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set([
                'termName' => 'ترم هم‌پوشان',
                'termStart' => '2026-11-01',
                'termEnd' => '2027-01-31',
            ])
            ->call('saveTerm')
            ->assertHasErrors(['termName']);

        $this->assertSame(1, AcademicTerm::count());
    }

    public function test_a_non_overlapping_term_is_accepted(): void
    {
        AcademicTerm::factory()->create([
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
        ]);

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->set([
                'termName' => 'ترم بعدی',
                'termStart' => '2027-01-01',
                'termEnd' => '2027-03-31',
            ])
            ->call('saveTerm')
            ->assertHasNoErrors();

        $this->assertSame(2, AcademicTerm::count());
    }

    // ── ترم جاری ───────────────────────────────────────────

    public function test_only_one_term_is_current(): void
    {
        $first = AcademicTerm::factory()->create([
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
        ]);
        $second = AcademicTerm::factory()->create([
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-03-31',
        ]);

        $first->makeCurrent();
        $second->makeCurrent();

        $this->assertFalse((bool) AcademicTerm::query()->whereKey($first->id)->value('is_current'));
        $this->assertTrue(AcademicTerm::query()->whereKey($second->id)->value('is_current'));
        $this->assertSame($second->id, AcademicTerm::current()?->id);
    }

    public function test_a_term_can_be_made_current_from_the_settings_page(): void
    {
        $old = AcademicTerm::factory()->create([
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-12-31',
            'is_current' => true,
        ]);
        $new = AcademicTerm::factory()->create([
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-03-31',
        ]);

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->call('makeCurrentTerm', $new->id)
            ->assertHasNoErrors();

        $this->assertFalse($old->fresh()->is_current);
        $this->assertTrue($new->fresh()->is_current);
    }

    public function test_a_term_can_be_deleted(): void
    {
        $term = AcademicTerm::factory()->create();

        $this->actingAs($this->admin());

        Livewire::test('pages::settings.index')
            ->call('deleteTerm', $term->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($term);
    }

    // ── وضعیت ──────────────────────────────────────────────

    public function test_status_is_derived_from_the_date_not_from_a_flag(): void
    {
        // ترمی که ماه پیز تمام شده نباید «باز» بماند فقط چون کسی فلگش را
        // دستی روشن گذاشته باشد.
        $past = AcademicTerm::factory()->create([
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-02-01',
        ]);
        $future = AcademicTerm::factory()->create([
            'starts_on' => '2027-06-01',
            'ends_on' => '2027-08-01',
        ]);
        $running = AcademicTerm::factory()->running()->create();

        $this->assertSame('پایان‌یافته', $past->statusLabel());
        $this->assertSame('آینده', $future->statusLabel());
        $this->assertSame('جاری', $running->statusLabel());
    }

    // ── مجوز ───────────────────────────────────────────────

    public function test_a_role_without_settings_access_cannot_touch_terms(): void
    {
        $term = AcademicTerm::factory()->create();

        Livewire::actingAs(User::factory()->role(Role::Deputy)->create())
            ->test('pages::settings.index')
            ->call('saveTerm')
            ->assertForbidden();

        Livewire::actingAs(User::factory()->role(Role::Deputy)->create())
            ->test('pages::settings.index')
            ->call('deleteTerm', $term->id)
            ->assertForbidden();

        $this->assertModelExists($term);
    }
}
