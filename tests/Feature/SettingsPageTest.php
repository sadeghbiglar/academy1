<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| تنظیمات آموزشگاه و مالی (شماره 63)
|--------------------------------------------------------------------------|
| نشانی/لوگو، واحد پول، درصد مالیات، شمارهٔ فاکتور بعدی، سال و ترم جاری —
| همه از همین صفحه خوانده می‌شوند و به سربرگ چاپ می‌روند. تنظیمِ خراب یا
| ناموجود نباید چاپ را از کار بیندازد؛ صفحه باید بدون تنظیم هم باز شود.
*/

class SettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ── دسترسی ─────────────────────────────────────────────

    public function test_only_the_admin_can_open_the_settings_page(): void
    {
        // تنظیمات مالی و نشانی آموزشگاه دست مدیر است؛ پنهان کردن لینک مجوز نیست
        $this->actingAs($this->admin())->get('/settings')->assertOk();

        foreach ([Role::Deputy, Role::Finance, Role::Teacher, Role::Reception] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get('/settings')
                ->assertForbidden();
        }
    }

    public function test_the_menu_links_the_admin_to_the_settings_page(): void
    {
        $html = $this->actingAs($this->admin())
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('href="'.route('settings.index').'"', $html);
    }

    public function test_no_role_other_than_admin_sees_the_settings_link(): void
    {
        foreach ([Role::Deputy, Role::Finance, Role::Teacher, Role::Reception] as $role) {
            $html = $this->actingAs(User::factory()->role($role)->create())
                ->get('/dashboard')
                ->assertOk()
                ->getContent();

            $this->assertStringNotContainsString(
                'href="'.route('settings.index').'"',
                $html,
                "{$role->value} must not see the settings link",
            );
        }
    }

    // ── خواندن و نوشتن ────────────────────────────────────

    public function test_the_page_shows_the_saved_values(): void
    {
        Setting::put(Setting::ACADEMY_NAME, 'آموزشگاه دانش‌نویس');
        Setting::put(Setting::ACADEMY_ADDRESS, 'ابهر، خیابان امام');
        Setting::put(Setting::CURRENCY, 'ریال');
        Setting::put(Setting::ACADEMIC_YEAR, '۱۴۰۴–۱۴۰۵');
        Setting::put(Setting::TERM, 'دوم');

        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->assertSet('academyName', 'آموزشگاه دانش‌نویس')
            ->assertSet('academyAddress', 'ابهر، خیابان امام')
            ->assertSet('currency', 'ریال')
            ->assertSet('academicYear', '۱۴۰۴–۱۴۰۵')
            ->assertSet('term', 'دوم')
            ->assertSee('سال و ترم جاری');
    }

    public function test_saving_writes_academy_financial_and_academic_settings(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->set('academyName', 'آموزشگاه دانش‌نویس')
            ->set('academyAddress', 'تهران، میدان انقلاب')
            ->set('academyPhone', '02199887766')
            ->set('currency', 'ریال')
            // ارقام فارسی ورود کاربر است؛ ذخیره باید لاتین بماند (R3)
            ->set('taxPercent', '۹')
            ->set('invoiceNext', '۵۰۰')
            ->set('academicYear', '۱۴۰۴–۱۴۰۵')
            ->set('term', 'اول')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('آموزشگاه دانش‌نویس', Setting::academyName());
        $this->assertSame('تهران، میدان انقلاب', Setting::academyAddress());
        $this->assertSame('02199887766', Setting::academyPhone());
        $this->assertSame('ریال', Setting::currency());
        $this->assertSame(9.0, Setting::taxPercent());
        $this->assertSame(500, Setting::invoiceNextNumber());
        $this->assertSame('۱۴۰۴–۱۴۰۵', Setting::academicYear());
        $this->assertSame('اول', Setting::term());
    }

    public function test_the_page_renders_without_any_setting_saved(): void
    {
        // نصب تازه هیچ تنظیمی ندارد؛ صفحه باید باز شود و پیش‌فرض‌ها را نشان دهد
        $this->actingAs($this->admin())->get('/settings')->assertOk();

        $this->assertSame('تومان', Setting::currency());
        $this->assertSame(0.0, Setting::taxPercent());
        $this->assertNull(Setting::invoiceNextNumber());
    }

    public function test_tax_percent_cannot_exceed_one_hundred(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->set('taxPercent', '150')
            ->call('save')
            ->assertHasErrors(['taxPercent']);
    }

    public function test_invoice_next_number_must_be_a_positive_integer(): void
    {
        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->set('invoiceNext', '0')
            ->call('save')
            ->assertHasErrors(['invoiceNext']);

        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->set('invoiceNext', 'یک‌صد')
            ->call('save')
            ->assertHasErrors(['invoiceNext']);
    }

    // ── لوگو ───────────────────────────────────────────────

    public function test_a_uploaded_logo_is_stored_and_shown(): void
    {
        $logo = UploadedFile::fake()->image('logo.png', 40, 40);

        Livewire::actingAs($this->admin())
            ->test('pages::settings.index')
            ->set('academyName', 'آموزشگاه دانش‌نویس')
            ->set('academicYear', '۱۴۰۴–۱۴۰۵')
            ->set('term', 'اول')
            ->set('logo', $logo)
            ->call('save')
            ->assertHasNoErrors();

        $stored = Setting::academyLogo();

        $this->assertNotNull($stored, 'logo setting was not saved');
        $this->assertFileExists(public_path($stored));

        // سربرگ چاپ باید همان فایل را نشان دهد
        $this->get(route('settings.index'))->assertSee(basename($stored));

        @unlink(public_path($stored));
    }

    // ── سربرگ چاپ ─────────────────────────────────────────

    public function test_the_printable_invoice_header_carries_the_academy_settings(): void
    {
        Setting::put(Setting::ACADEMY_NAME, 'آموزشگاه دانش‌نویس');
        Setting::put(Setting::ACADEMY_ADDRESS, 'ابهر، خیابان امام');
        Setting::put(Setting::ACADEMY_LOGO, 'favicon.ico');
        Setting::put(Setting::CURRENCY, 'ریال');
        Setting::put(Setting::TAX_PERCENT, '9');
        Setting::put(Setting::ACADEMIC_YEAR, '۱۴۰۴–۱۴۰۵');
        Setting::put(Setting::TERM, 'اول');

        $invoice = Invoice::issue(Student::factory()->create(), null, 2_000_000);

        $this->actingAs($this->admin())
            ->get(route('finance.invoice.print', $invoice))
            ->assertOk()
            ->assertSee('آموزشگاه دانش‌نویس')
            ->assertSee('ابهر، خیابان امام')
            ->assertSee('favicon.ico')
            ->assertSee('سال تحصیلی')
            ->assertSee('۱۴۰۴–۱۴۰۵')
            ->assertSee('ترم اول')
            ->assertSee('ریال')
            ->assertSee('۹٪')
            ->assertDontSee('تومان');
    }

    public function test_the_printable_receipt_uses_the_configured_settings(): void
    {
        Setting::put(Setting::ACADEMY_NAME, 'آموزشگاه دانش‌نویس');
        Setting::put(Setting::ACADEMY_LOGO, 'favicon.ico');
        Setting::put(Setting::CURRENCY, 'ریال');
        Setting::put(Setting::ACADEMIC_YEAR, '۱۴۰۴–۱۴۰۵');
        Setting::put(Setting::TERM, 'دوم');

        $invoice = Invoice::issue(Student::factory()->create(), null, 2_000_000);
        $payment = Payment::pay($invoice, 500_000);

        $this->actingAs($this->admin())
            ->get(route('finance.receipt.print', $payment))
            ->assertOk()
            ->assertSee('آموزشگاه دانش‌نویس')
            ->assertSee('favicon.ico')
            ->assertSee('۱۴۰۴–۱۴۰۵')
            ->assertSee('ریال')
            ->assertDontSee('تومان');
    }
}
