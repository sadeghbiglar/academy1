<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/*
|---------------------------------------------------------------------------
| سرویس مشترک خروجی (شماره 60)
|---------------------------------------------------------------------------
| همه گزارش‌ها از یک سرویس خروجی می‌گیرند: فایل Excel با نام ستون‌های فارسی
| و سند چاپی PDF با سربرگ آموزشگاه. این تست‌ها دروازهٔ کیفیت‌اند: اگر نام
| ستون فارسی از فایل درنیاید یا تاریخ میلادی به خروجی نشت کند، باید بیفتند.
|
| پسوندها و صفحه‌بندی داخلی فایل عمداً خوانده می‌شوند؛ فقط «فایل ساخته شد»
| کافی نیست، چون فایلِ بی‌محتوا هم ساخته می‌شود.
*/

class ExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExportService $exports;

    protected function setUp(): void
    {
        parent::setUp();

        // خروجی‌ها روی دیسک local می‌نشینند؛ fake می‌شود تا تست‌ها اثری
        // روی storage واقعی نگذارند
        Storage::fake('local');

        $this->exports = app(ExportService::class);
    }

    public function test_excel_file_is_created_with_persian_column_headers(): void
    {
        $path = $this->exports->excel('balances', ['دانش‌آموز', 'کد ملی', 'مانده'], [
            ['علی رضایی', '۱۲۳۴۵۶۷۸۹۰', 1500000],
        ]);

        $this->assertFileExists($path);

        $sheet = $this->sheetXml($path);

        // نام ستون‌ها باید عیناً فارسی در فایل بمانند، نه اینکه فقط در HTML فارسی باشند
        $this->assertStringContainsString('دانش‌آموز', $sheet);
        $this->assertStringContainsString('کد ملی', $sheet);
        $this->assertStringContainsString('مانده', $sheet);
        $this->assertStringContainsString('علی رضایی', $sheet);

        // متن باید inlineStr باشد تا Excel آن را رشته بخواند و تبدیلش نکند
        $this->assertStringContainsString('t="inlineStr"', $sheet);

        // شیت راست‌به‌چپ: ستون اول باید سمت راست بایستد (R1)
        $this->assertStringContainsString('rightToLeft="1"', $sheet);
    }

    public function test_excel_file_carries_the_parts_excel_needs_to_open_it(): void
    {
        $path = $this->exports->excel('pnl', ['ماه'], [['۱۴۰۴/۰۷']]);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        foreach ([
            '[Content_Types].xml',
            '_rels/.rels',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
        ] as $part) {
            $this->assertNotFalse($zip->getFromName($part), "بخش $part در فایل نیست");
        }

        $zip->close();
    }

    public function test_excel_converts_gregorian_dates_to_shamsi_and_keeps_money_numeric(): void
    {
        $path = $this->exports->excel('rows', ['تاریخ آخرین پرداخت', 'مبلغ'], [
            // تاریخ میلادی نباید هرگز به فایل خروجی برسد (R1)
            ['2024-08-02', 12500],
        ]);

        $sheet = $this->sheetXml($path);

        $this->assertStringContainsString(jalali_date('2024-08-02'), $sheet);
        $this->assertStringNotContainsString('2024-08-02', $sheet);

        // مبلغ عددی می‌ماند تا در Excel جمع شود؛ متن‌شدنش گزارش را بی‌فایده می‌کند
        $this->assertStringContainsString('<v>12500</v>', $sheet);
    }

    public function test_excel_extension_is_forced_and_path_separators_are_stripped(): void
    {
        $path = $this->exports->excel('report/2026', ['ستون'], [['۱']]);

        $this->assertStringEndsWith('.xlsx', $path);
        $this->assertStringNotContainsString('/', basename($path, '.xlsx'));
        $this->assertFileExists($path);
    }

    public function test_print_html_carries_academy_header_logo_and_document_number(): void
    {
        Setting::put(Setting::ACADEMY_NAME, 'آموزشگاه آزمون');
        Setting::put(Setting::ACADEMY_ADDRESS, 'ابهر، خیابان امام');
        // فایل واقعی موجود در public/ — سربرگ باید وقتی لوگو هست آن را بگذارد
        Setting::put(Setting::ACADEMY_LOGO, 'favicon.ico');

        $html = $this->exports->printHtml('گزارش وصولی و بدهکاران', ['دانش‌آموز', 'مانده'], [
            ['علی رضایی', 1500000],
        ]);

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('آموزشگاه آزمون', $html);
        $this->assertStringContainsString('ابهر، خیابان امام', $html);
        $this->assertStringContainsString('favicon.ico', $html);
        $this->assertStringContainsString('دانش‌آموز', $html);
        $this->assertMatchesRegularExpression('/RPT-\d{8}-\d{4}/', $html);

        // مبلغ در سند چاپی با ارقام فارسی و جداکنندهٔ هزارگان دیده می‌شود
        $this->assertStringContainsString(to_persian_digits('1,500,000'), $html);
    }

    public function test_print_html_hides_the_logo_when_it_is_not_configured(): void
    {
        Setting::put(Setting::ACADEMY_NAME, 'آموزشگاه آزمون');

        $html = $this->exports->printHtml('گزارش', ['ستون'], [['۱']]);

        // نبود لوگو نباید سند را با تصویرِ شکسته تحویل دهد
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_document_numbers_advance_within_the_day(): void
    {
        $first = $this->exports->documentNumber();
        $second = $this->exports->documentNumber();

        $this->assertMatchesRegularExpression('/^RPT-\d{8}-\d{4}$/', $first);
        $this->assertMatchesRegularExpression('/^RPT-\d{8}-\d{4}$/', $second);

        $this->assertSame(
            (int) substr($first, -4) + 1,
            (int) substr($second, -4),
        );
    }

    public function test_pdf_file_is_created_and_starts_with_the_pdf_magic(): void
    {
        $path = $this->exports->tablePdf('academic', 'گزارش‌های آموزشی', ['دانش‌آموز'], [
            ['علی رضایی'],
        ]);

        $this->assertFileExists($path);
        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringStartsWith('%PDF-', file_get_contents($path, false, null, 0, 5));
        $this->assertGreaterThan(1000, filesize($path));
    }

    /** شیت اول را از فایل xlsx بیرون می‌کشد. */
    private function sheetXml(string $path): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertIsString($sheet);

        return $sheet;
    }
}
