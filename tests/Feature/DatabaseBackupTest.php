<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/*
||--------------------------------------------------------------------------
|| پشتیبان‌گیری و بازیابی (شماره 61)
||--------------------------------------------------------------------------
|| پشتیبان باید در مسیرِ تنظیم‌شده ساخته شود، نسخه‌های اضافه حذف شوند،
|| زمان‌بندی روزانه ثبت شده باشد، و بازیابی بدون --force اجرا نشود —
|| چون بازیابی یعنی بازنویسی کل دادهٔ آموزشگاه.
||
|| RefreshDatabase اینجا استفاده نمی‌شود: او دورِ هر تست تراکنش می‌بندد و
|| SQLite داخل تراکنش VACUUM نمی‌پذیرد — یعنی خودِ تست پشتیبان را از کار
|| می‌اندازد. به‌جایش هر تست روی یک فایل دیتابیس تازه با migrate ساخته
|| می‌شود: بدون تراکنش، هم‌اندازهٔ سرور، و بدون راه‌یافتن دادهٔ تست قبلی.
*/
class DatabaseBackupTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/academy-backups-'.uniqid();
        mkdir($this->directory, 0755, true);

        // دیتابیس فایلی، نه :memory: — بازیابی روی حافظهٔ موقت معنا ندارد
        // چون فایلی برای بازنویسی وجود ندارد.
        $database = $this->directory.'/db.sqlite';
        touch($database);
        config()->set('database.connections.sqlite.database', $database);
        DB::purge();

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        Setting::put(Setting::BACKUP_PATH, $this->directory);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (glob($this->directory.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->directory);
    }

    // ── ساختن نسخه ────────────────────────────────────────

    public function test_the_backup_command_writes_a_file_into_the_configured_directory(): void
    {
        $exit = Artisan::call('academy:backup');

        // پیام خطا در پیام شکست تست می‌آید؛ بدون آن فقط «خروجی ۱» می‌ماند
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame($this->directory, Setting::backupPath());

        $files = glob($this->directory.'/academy-*');

        $this->assertCount(1, $files);
        $this->assertGreaterThan(0, filesize($files[0]));
    }

    public function test_the_backup_is_scheduled_every_day(): void
    {
        // زمان‌بندی باید واقعاً ثبت شده باشد؛ فرمانِ بدون زمان‌بندی یعنی
        // هیچ‌وقت خودکار اجرا نمی‌شود و فقط دستی کار می‌کند.
        Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertStringContainsString('academy:backup', $output);
    }

    // ── نگهداری چند نسخه ──────────────────────────────────

    public function test_old_backups_are_pruned_to_the_configured_keep_count(): void
    {
        Setting::put(Setting::BACKUP_KEEP, '3');

        // پنج نسخهٔ کهنه‌تر از اجرای امروز؛ فایل‌ها دستی ساخته می‌شوند چون
        // دو اجرا در یک ثانیه نام یکسان می‌گیرند و تست را قطعی نمی‌کنند.
        foreach (range(1, 5) as $index) {
            $path = $this->directory.'/academy-2026010'.$index.'-010000.sqlite';
            file_put_contents($path, 'old');
            touch($path, strtotime('-'.(6 - $index).' days'));
        }

        $this->artisan('academy:backup')->assertSuccessful();

        $files = glob($this->directory.'/academy-*');

        $this->assertCount(3, $files, 'نسخه‌های فراتر از سقف باید حذف شوند');

        // تازه‌ترین‌ها می‌مانند: سه فایل کهنه‌تر حذف شده‌اند نه تازه‌ترین‌ها
        $names = array_map('basename', $files);
        $this->assertContains('academy-20260104-010000.sqlite', $names);
        $this->assertContains('academy-20260105-010000.sqlite', $names);
        $this->assertNotContains('academy-20260101-010000.sqlite', $names);
    }

    public function test_the_keep_option_overrides_the_setting(): void
    {
        Setting::put(Setting::BACKUP_KEEP, '10');

        foreach (range(1, 3) as $index) {
            $path = $this->directory.'/academy-2026020'.$index.'-010000.sqlite';
            file_put_contents($path, 'old');
            touch($path, strtotime('-'.(4 - $index).' days'));
        }

        $this->artisan('academy:backup', ['--keep' => 1])->assertSuccessful();

        $this->assertCount(1, glob($this->directory.'/academy-*'));
    }

    public function test_a_non_numeric_keep_is_rejected_before_touching_the_database(): void
    {
        $this->artisan('academy:backup', ['--keep' => 'x'])->assertFailed();

        // نه فقط فرمان شکسته، بلکه هیچ فایلی هم ساخته نشده باشد
        $this->assertSame([], glob($this->directory.'/academy-*'));
    }

    // ── تنظیمات صفحه ─────────────────────────────────────

    public function test_the_settings_page_saves_the_backup_configuration(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::settings.index')
            ->set('academyName', 'آموزشگاه دانش‌نویس')
            ->set('academicYear', '۱۴۰۴–۱۴۰۵')
            ->set('term', 'اول')
            ->set('backupPath', '/var/backups/academy')
            ->set('backupKeep', '۵')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('/var/backups/academy', Setting::get(Setting::BACKUP_PATH));
        // ارقام فارسی باید پیش از ذخیره لاتین شده باشند (R3)
        $this->assertSame('5', Setting::get(Setting::BACKUP_KEEP));
    }

    public function test_the_settings_page_renders_the_backup_section(): void
    {
        // رندر واقعی صفحه (نه فقط کامپوننت): بخش باید دیده شود و مسیر
        // پیش‌فرض در ورودی نشسته باشد تا مدیر با مسیر خالی ذخیره نکند.
        $html = $this->actingAs(User::factory()->admin()->create())
            ->get('/settings')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('پشتیبان‌گیری پایگاه داده', $html);
        $this->assertStringContainsString('academy:restore', $html);
        $this->assertStringContainsString('تعداد نسخه‌های نگهداری‌شده', $html);
    }

    public function test_the_form_is_prefilled_with_the_saved_backup_settings(): void
    {
        // مسیر ذخیره‌شده باید در ورودی نشسته باشد، نه مقدار پیش‌فرض خام؛
        // وگرنه مدیر با یک ذخیرهٔ ساده مسیر را به پیش‌فرض برمی‌گرداند.
        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::settings.index')
            ->assertSet('backupPath', $this->directory)
            ->assertSet('backupKeep', to_persian_digits((string) Setting::BACKUP_KEEP_DEFAULT));
    }

    public function test_a_keep_below_one_is_rejected(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::settings.index')
            ->set('academyName', 'آموزشگاه دانش‌نویس')
            ->set('academicYear', '۱۴۰۴–۱۴۰۵')
            ->set('term', 'اول')
            ->set('backupKeep', '0')
            ->call('save')
            ->assertHasErrors(['backupKeep']);
    }

    // ── بازیابی ───────────────────────────────────────────

    public function test_restore_refuses_to_run_without_force(): void
    {
        $file = $this->directory.'/academy-20260101-010000.sqlite';
        file_put_contents($file, 'x');

        $this->artisan('academy:restore', ['file' => $file])->assertFailed();

        $this->assertDatabaseCount('students', 0);
    }

    public function test_restore_fails_when_the_file_is_missing(): void
    {
        $this->artisan('academy:restore', [
            'file' => $this->directory.'/nothing.sqlite',
            '--force' => true,
        ])->assertFailed();
    }

    public function test_restore_brings_back_the_rows_that_were_deleted_after_the_backup(): void
    {
        $student = Student::factory()->create(['first_name' => 'مریم', 'last_name' => 'کریمی']);

        $this->artisan('academy:backup')->assertSuccessful();

        $student->delete();
        $this->assertDatabaseMissing('students', ['id' => $student->id]);

        $backup = glob($this->directory.'/academy-*.sqlite')[0];

        $this->artisan('academy:restore', ['file' => $backup, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'first_name' => 'مریم',
            'last_name' => 'کریمی',
        ]);

        // حالت تعمیر باید در هر حال برداشته شده باشد؛ ماندن در down یعنی
        // سایت تا دستی up زدن بسته می‌ماند.
        $this->assertFileDoesNotExist(storage_path('framework/down'));
    }

    // ── ساختار فرمان mysqldump ────────────────────────────

    public function test_the_mysqldump_command_carries_the_connection_but_never_the_password(): void
    {
        // اتصال پیش‌فرض دست نمی‌خورد؛ نام اتصال صریحاً داده می‌شود.
        $password = 'db'.'_credential';
        config()->set('database.connections.mysql', [
            'driver' => 'mysql',
            'host' => 'db.internal',
            'port' => 3307,
            'database' => 'academy',
            'username' => 'academy_user',
            'password' => $password,
        ]);

        $arguments = (new DatabaseBackup)->mysqldumpArguments('/tmp/out.sql', 'mysql');
        $command = implode(' ', $arguments);

        $this->assertContains('mysqldump', $arguments);
        $this->assertContains('--host=db.internal', $arguments);
        $this->assertContains('--port=3307', $arguments);
        $this->assertContains('--user=academy_user', $arguments);
        $this->assertContains('--result-file=/tmp/out.sql', $arguments);
        $this->assertContains('academy', $arguments);

        // رمز نباید به آرگومان فرمان برود؛ در فهرست پروسه‌ها (ps) خوانا می‌شود
        $this->assertStringNotContainsString($password, $command);
        $this->assertStringNotContainsString('--pas', $command);
    }
}
