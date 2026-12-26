<?php

namespace Tests\Feature;

use App\Models\Payroll;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| ارقام فارسی در خروجی‌های نمایشی (شماره 80)
|--------------------------------------------------------------------------|
| jalali_date() ارقام لاتین می‌دهد و چند صفحه/سند چاپی همان را خام نشان
| می‌دادند، در حالی که مبالغ و اعداد کنارشان فارسی بودند. حالا نمایش از
| jalali_date_fa() می‌گذرد و این تست جلوی برگشتِ نشت را می‌گیرد.
*/

class PersianDigitsInPrintTest extends TestCase
{
    use RefreshDatabase;

    /** الگوی تاریخ شمسی با ارقام لاتین مثل 1403/05/12 */
    private const LATIN_JALALI = '/\b1[34]\d{2}\/\d{2}\/\d{2}\b/';

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_the_persian_helper_dates_and_the_raw_one_stays_latin(): void
    {
        // ۱۳۸۰/۰۵/۱۲ = ۲۰۰۱/۰۸/۰۳ — نمونهٔ شناخته‌شدهٔ پروژه
        $this->assertSame('۱۳۸۰/۰۵/۱۲', jalali_date_fa('2001-08-03'));
        $this->assertSame('1380/05/12', jalali_date('2001-08-03'));

        // null باید خط تیره بدهد نه خطا، چون در جدول‌ها مقدار خالی عادی است
        $this->assertSame('—', jalali_date_fa(null));
    }

    public function test_the_student_transcript_print_shows_persian_digits_only(): void
    {
        $student = Student::factory()->create(['birth_date' => '2001-08-03']);

        $response = $this->actingAs($this->admin())
            ->get(route('students.transcript.print', $student));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/[۰-۹]/u', $html, 'سند هیچ رقم فارسی ندارد');
        $this->assertDoesNotMatchRegularExpression(self::LATIN_JALALI, $html, 'تاریخ شمسی با ارقام لاتین در سند چاپی هست');
    }

    public function test_the_payslip_print_shows_persian_digits_only(): void
    {
        $payroll = Payroll::factory()->create([
            'teacher_id' => Teacher::factory()->create()->id,
            'paid_at' => '2026-05-20',
        ]);

        $response = $this->actingAs($this->admin())
            ->get(route('payroll.print', $payroll));

        $response->assertOk();

        $html = $response->getContent();

        $this->assertDoesNotMatchRegularExpression(self::LATIN_JALALI, $html, 'تاریخ شمسی با ارقام لاتین روی فیش هست');
        $this->assertMatchesRegularExpression('/[۰-۹]/u', $html);
    }

    public function test_the_balances_report_page_shows_persian_digits_only(): void
    {
        Student::factory()->create();

        $response = $this->actingAs($this->admin())->get(route('reports.balances'));

        $response->assertOk();
        $this->assertDoesNotMatchRegularExpression(self::LATIN_JALALI, $response->getContent());
    }
}
