<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\Gender;
use App\Enums\GradeType;
use App\Enums\InvoiceStatus;
use App\Enums\WeekDay;
use App\Livewire\PaymentForm;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payroll;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| سناریوی کامل آموزشگاه (تکمیل شماره 64)
|--------------------------------------------------------------------------|
| یک دانش‌آموز از ثبت‌نام تا کارنامه، مرحله‌به‌مرحله با همان مسیری سنجیده
| می‌شود که کاربر واقعی استفاده می‌کند (صفحه و فرم)، نه فقط فراخوانی مدل.
|
| تست دوم همهٔ صفحه‌های پرکاربرد را می‌خزاند و می‌گردد دنبال تاریخ میلادی
| در متنِ دیده‌شده. این «سقف قوانین» است: هر تاریخی که بعداً به هر دلیلی
| به شمسی برنگردد، همین‌جا می‌افتد.
*/

class AcademyFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * تاریخ میلادی در متن دیده‌شده (۲۰۲۴/۰۵/۱۲ یا ۲۰۲۴-۰۵-۱۲).
     *
     * ارقام فارسی هرگز match نمی‌شوند، پس یک تاریخ شمسیِ درست false
     * positive نمی‌دهد.
     */
    private const GREGORIAN = '/(?<![\d])(?:19|20)\d{2}[\/\-.](?:0?[1-9]|1[0-2])[\/\-.](?:0?[1-9]|[12]\d|3[01])(?![\d])/';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    // ── سناریوی کامل ───────────────────────────────────────

    public function test_a_student_goes_from_registration_to_a_transcript(): void
    {
        $this->actingAs($this->admin);

        // ۱) ثبت‌نام — تاریخ تولد شمسی وارد می‌شود و میلادی ذخیره می‌شود
        Livewire::test('pages::students.index')
            ->set([
                'first_name' => 'علی',
                'last_name' => 'رضایی',
                'national_code' => '1234567891',
                'father_name' => 'محمد',
                'birth_date' => '1380/05/12',
                'gender' => Gender::Male,
                'mobile' => '09123456789',
                'guardian_name' => 'محمد رضایی',
                'guardian_mobile' => '09120000000',
                'province' => 'زنجان',
                'city' => 'ابهر',
                'address' => 'خیابان اصلی، پلاک ۱۲',
                'postal_code' => '4513712345',
                'mobile' => '09123456789',
            ])
            ->call('saveStudent')
            ->assertHasNoErrors();

        $student = Student::where('national_code', '1234567891')->firstOrFail();
        $this->assertSame('2001-08-03', $student->birth_date->toDateString());

        // ۲) دوره، ثبت‌نام و تأیید
        $course = Course::factory()->create(['capacity' => 3, 'base_fee' => 20_000_000]);
        $enrollment = CourseEnrollment::enroll($student, $course)->confirm();
        $this->assertSame(EnrollmentStatus::Confirmed, $enrollment->status);

        // ۳) صدور فاکتور و دیده‌شدن آن در صفحهٔ مالی
        $invoice = Invoice::issue($student, $course, 20_000_000);

        $this->get(route('finance.show', $invoice))
            ->assertOk()
            ->assertSee($invoice->number)
            ->assertSee($student->first_name);

        // ۴) پرداخت از فرم شمسی (مبلغ با ارقام فارسی)
        Livewire::test(PaymentForm::class, ['invoice' => $invoice])
            ->set('amount', '۲۰٬۰۰۰٬۰۰۰')
            ->set('paidAt', today()->toDateString())
            ->call('save')
            ->assertHasNoErrors();

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(20_000_000, $invoice->paidAmount());

        // ۵) حضور و غیابِ یک جلسه
        $session = ClassSession::factory()->at(WeekDay::Saturday->value, 9 * 60, 11 * 60)
            ->create(['course_id' => $course->id]);

        Attendance::create([
            'class_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => AttendanceStatus::Present,
        ]);

        // ۶) نمرهٔ پایانی
        Grade::record($student, $course, GradeType::Final, 'پایان‌ترم', 17);

        // ۷) کارنامه
        $this->get(route('students.transcript.print', $student))
            ->assertOk()
            ->assertSee('کارنامهٔ رسمی')
            ->assertSee($student->first_name)
            ->assertSee('پایان‌ترم')
            ->assertSee('قبولی');

        // ۸) هیچ‌کدام از این صفحه‌ها نباید تاریخ میلادی نشان دهد
        foreach ($this->pages($student, $course, $invoice) as $url) {
            $this->assertNoGregorianDate($url);
        }
    }

    // ── سقف قوانین ─────────────────────────────────────────

    public function test_no_page_shows_a_gregorian_date(): void
    {
        $this->actingAs($this->admin);

        $student = Student::factory()->create(['first_name' => 'مریم', 'last_name' => 'کریمی']);
        $course = Course::factory()->create(['capacity' => 3, 'base_fee' => 20_000_000]);
        CourseEnrollment::enroll($student, $course)->confirm();
        $invoice = Invoice::issue($student, $course, 5_000_000);
        Grade::record($student, $course, GradeType::Midterm, 'میان‌ترم', 16);
        Payroll::factory()->create();

        foreach ($this->pages($student, $course, $invoice) as $url) {
            $this->assertNoGregorianDate($url);
        }
    }

    public function test_the_detector_itself_catches_a_gregorian_date(): void
    {
        // تستِ خودِ آشکارساز: اگر روزی regex بشکند، باید همین‌جا بیفتد نه
        // بی‌صدا سبز شدنِ همهٔ صفحه‌ها.
        $leaky = '<p>تاریخ سررسید 2026-12-26 است</p>';
        $jalaliOnly = '<p>تاریخ سررسید ۱۴۰۵/۱۰/۰۶ است</p>';
        $hidden = '<div wire:snapshot="{&quot;data&quot;:{&quot;paidAt&quot;:&quot;2026-12-26&quot;}}">x</div>';

        $this->assertMatchesRegularExpression(self::GREGORIAN, '2026-12-26');
        $this->assertMatchesRegularExpression(self::GREGORIAN, '2026/12/26');

        $this->assertDoesNotMatchRegularExpression(self::GREGORIAN, '۱۴۰۵/۱۰/۰۶');
        $this->assertDoesNotMatchRegularExpression(self::GREGORIAN, '4513712345');
        $this->assertDoesNotMatchRegularExpression(self::GREGORIAN, '09123456789');

        // متنِ دیده‌شده: اسکریپت و snapshot حذف می‌شوند، متن دیده‌شده نه
        $this->assertDoesNotMatchRegularExpression(self::GREGORIAN, $this->visibleText($hidden));
        $this->assertDoesNotMatchRegularExpression(self::GREGORIAN, $this->visibleText($jalaliOnly));
        $this->assertMatchesRegularExpression(self::GREGORIAN, $this->visibleText($leaky));
    }

    // ── کمکی‌ها ────────────────────────────────────────────

    /** همهٔ صفحه‌هایی که یک مدیر در روز کاری باز می‌کند. */
    private function pages(Student $student, Course $course, Invoice $invoice): array
    {
        return [
            'dashboard' => route('dashboard'),
            'students' => route('students.index'),
            'student profile' => route('students.show', $student),
            'student transcript' => route('students.transcript.print', $student),
            'courses' => route('courses.index'),
            'course transcript' => route('courses.transcript.print', $course),
            'attendance' => route('attendance.index'),
            'schedule' => route('schedule.index'),
            'teachers' => route('teachers.index'),
            'payrolls' => route('payrolls.index'),
            'finance' => route('finance.index'),
            'invoice' => route('finance.show', $invoice),
            'invoice print' => route('finance.invoice.print', $invoice),
            'academic report' => route('reports.academic'),
            'balances report' => route('reports.balances'),
            'profit and loss' => route('reports.profit-and-loss'),
            'discipline report' => route('reports.discipline'),
            'settings' => route('settings.index'),
            'users' => route('users.index'),
        ];
    }

    /**
     * متنِ دیده‌شده را می‌گیرد: بدون اسکریپت/استایل و بدون `wire:snapshot` —
     * دادهٔ میلادیِ مخفیِ Livewire که برای همگام‌سازی لازم است و کاربر
     * هرگز آن را نمی‌بیند (میلادیِ ذخیره‌شده در پایگاه داده هم همین‌طور).
     */
    private function visibleText(string $html): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
        $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $html);
        $html = preg_replace('/\s+wire:snapshot="[^"]*"/', ' ', $html);
        $html = preg_replace('/<[^>]+>/', ' ', $html);

        return html_entity_decode($html);
    }

    private function assertNoGregorianDate(string $url): void
    {
        $response = $this->get($url);
        $response->assertOk();

        $text = $this->visibleText($response->getContent());
        preg_match_all(self::GREGORIAN, $text, $matches);

        $this->assertSame(
            [],
            array_unique($matches[0]),
            "تاریخ میلادی در {$url} دیده شد: ".implode('، ', array_unique($matches[0])),
        );
    }
}
