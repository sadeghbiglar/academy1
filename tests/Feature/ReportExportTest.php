<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/*
|---------------------------------------------------------------------------
| خروجی گزارش‌ها (شماره 60)
|---------------------------------------------------------------------------
| مجوزِ خروجی باید همان مجوزِ خودِ گزارش باشد: دبیر نباید بتواند از پشتِ
| آدرسِ مستقیم، گزارش مالی را دانلود کند. این تست‌ها همان قاعدهٔ
| RoleAccessTest را روی مسیرهای خروجی تکرار می‌کنند.
*/

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function user(Role $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_guest_is_redirected_to_login_instead_of_getting_a_file(): void
    {
        $this->get(route('reports.balances.export', ['format' => 'excel']))
            ->assertRedirect('/login');
    }

    public function test_export_gates_match_the_report_pages(): void
    {
        // دبیر نباید گزارش مالی بگیرد — همان‌طور که صفحهٔ آن را نمی‌بیند
        $this->actingAs($this->user(Role::Teacher))
            ->get(route('reports.balances.export'))
            ->assertForbidden();

        // امور مالی نمره و حضور نمی‌بیند، پس گزارش آموزشی هم خروجی نمی‌گیرد
        $this->actingAs($this->user(Role::Finance))
            ->get(route('reports.academic.export'))
            ->assertForbidden();

        // حقوق و کارکرد استاد فقط مدیر و معاون
        $this->actingAs($this->user(Role::Finance))
            ->get(route('reports.teacher-hours.export'))
            ->assertForbidden();

        // گزارش انضباط: معاون و مدیر، نه پذیرش
        $this->actingAs($this->user(Role::Reception))
            ->get(route('reports.discipline.export'))
            ->assertForbidden();

        // صاحبان مجاز باید واقعاً فایل بگیرند، نه فقط 403 نخورند
        $this->actingAs($this->user(Role::Admin))
            ->get(route('reports.balances.export'))
            ->assertOk();

        $this->actingAs($this->user(Role::Finance))
            ->get(route('reports.balances.export'))
            ->assertOk();
    }

    public function test_balances_excel_download_carries_persian_headers_and_rows(): void
    {
        $student = Student::factory()->create(['first_name' => 'علی', 'last_name' => 'رضایی']);

        $response = $this->actingAs($this->user(Role::Admin))
            ->get(route('reports.balances.export', ['format' => 'excel']));

        $response->assertOk();
        $response->assertDownload('balances-'.jalali_date(now(), 'Ymd').'.xlsx');

        $sheet = $this->sheetXml($response->baseResponse->getFile()->getPathname());

        $this->assertStringContainsString('دانش‌آموز', $sheet);
        $this->assertStringContainsString('کد ملی', $sheet);
        $this->assertStringContainsString('مانده', $sheet);
        $this->assertStringContainsString($student->first_name, $sheet);
    }

    public function test_balances_csv_download_has_bom_persian_headers_and_no_gregorian_dates(): void
    {
        Student::factory()->create(['first_name' => 'علی', 'last_name' => 'رضایی']);

        $response = $this->actingAs($this->user(Role::Admin))
            ->get(route('reports.balances.export', ['format' => 'csv']));

        $response->assertOk();
        $response->assertDownload('balances-'.jalali_date(now(), 'Ymd').'.csv');

        $content = file_get_contents($response->baseResponse->getFile()->getPathname());

        // BOM تا Excel فارسی را درست باز کند
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $this->assertStringContainsString('دانش‌آموز', $content);
        $this->assertStringContainsString('مانده', $content);
        $this->assertStringContainsString('علی', $content);

        // R1: هیچ تاریخ میلادی در خروجی نیست
        $this->assertDoesNotMatchRegularExpression('/\b20\d{2}-\d{2}-\d{2}\b/', $content);
    }

    public function test_the_csv_service_writes_jalali_dates_and_survives_commas(): void
    {
        $path = app(ExportService::class)->csv('probe', ['نام', 'تاریخ'], [
            ['رضایی، علی', now()],
        ]);

        $content = file_get_contents($path);

        $this->assertStringContainsString('رضایی، علی', $content);
        $this->assertStringContainsString(jalali_date(now()), $content);

        @unlink($path);
    }

    public function test_teacher_hours_excel_download_is_available_to_the_deputy(): void
    {
        $response = $this->actingAs($this->user(Role::Deputy))
            ->get(route('reports.teacher-hours.export', ['format' => 'excel']));

        $response->assertOk();
        $response->assertDownload('teacher-hours-'.jalali_date(now(), 'Ymd').'.xlsx');

        $sheet = $this->sheetXml($response->baseResponse->getFile()->getPathname());

        $this->assertStringContainsString('استاد', $sheet);
        $this->assertStringContainsString('جلسات برگزارشده', $sheet);
    }

    public function test_pdf_download_produces_a_real_pdf(): void
    {
        $response = $this->actingAs($this->user(Role::Admin))
            ->get(route('reports.balances.export', ['format' => 'pdf']));

        $response->assertOk();
        $response->assertDownload('balances-'.jalali_date(now(), 'Ymd').'.pdf');

        $contents = file_get_contents($response->baseResponse->getFile()->getPathname());

        $this->assertStringStartsWith('%PDF-', substr($contents, 0, 5));
    }

    public function test_unknown_format_falls_back_to_excel(): void
    {
        $response = $this->actingAs($this->user(Role::Admin))
            ->get(route('reports.balances.export', ['format' => 'word']));

        $response->assertOk();
        $response->assertDownload('balances-'.jalali_date(now(), 'Ymd').'.xlsx');
    }

    public function test_report_pages_offer_both_exports(): void
    {
        $admin = $this->user(Role::Admin);

        $balances = $this->actingAs($admin)->get(route('reports.balances'))->assertOk();
        $balances->assertSee(route('reports.balances.export', ['format' => 'excel']), false);
        $balances->assertSee(route('reports.balances.export', ['format' => 'pdf']), false);

        $academic = $this->actingAs($admin)->get(route('reports.academic'))->assertOk();
        $academic->assertSee(route('reports.academic.export', ['format' => 'excel']), false);
    }

    private function sheetXml(string $path): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertIsString($sheet);

        return $sheet;
    }
}
