<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Course;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\PdfGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| تولید واقعی فایل PDF (شماره 75)
|--------------------------------------------------------------------------|
| فاکتور، رسید و هر دو کارنامه به جای «نمای چاپ مرورگر» فایل PDF واقعی
| می‌دهند؛ فونت فارسی Vazirmatn در مخزن بسته شده و مجوزها همان مسیر چاپ‌اند.
*/

class PdfDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(): Invoice
    {
        $student = Student::factory()->create();
        $course = Course::factory()->create();

        return Invoice::issue($student, $course, 2_500_000);
    }

    private function assertPdfResponse($response, string $filename): void
    {
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString($filename, (string) $response->headers->get('Content-Disposition'));

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(3000, strlen($content));
        $this->assertStringContainsString('Vazirmatn', $content);
        $this->assertStringContainsString('/FontFile2', $content);
    }

    public function test_invoice_pdf_is_downloaded_with_persian_font(): void
    {
        $invoice = $this->invoice();

        foreach ([Role::Admin, Role::Finance, Role::Staff, Role::Reception] as $role) {
            $response = $this->actingAs(User::factory()->role($role)->create())
                ->get(route('finance.invoice.pdf', $invoice));

            $this->assertPdfResponse($response, 'invoice-'.$invoice->number.'.pdf');
        }
    }

    public function test_receipt_pdf_is_downloaded(): void
    {
        $invoice = $this->invoice();
        $payment = Payment::pay($invoice, 1_000_000, PaymentMethod::Cash, today());

        $response = $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->get(route('finance.receipt.pdf', $payment));

        $this->assertPdfResponse($response, 'receipt-'.$payment->id.'.pdf');
    }

    public function test_student_and_course_transcript_pdfs_are_downloaded(): void
    {
        $student = Student::factory()->create();
        $course = Course::factory()->create();
        $actor = User::factory()->role(Role::Deputy)->create();

        $this->assertPdfResponse(
            $this->actingAs($actor)->get(route('students.transcript.pdf', $student)),
            'transcript-'.$student->id.'.pdf',
        );

        $this->assertPdfResponse(
            $this->actingAs($actor)->get(route('courses.transcript.pdf', $course)),
            'course-transcript-'.$course->id.'.pdf',
        );
    }

    public function test_pdf_routes_enforce_the_same_roles_as_print_routes(): void
    {
        $invoice = $this->invoice();
        $payment = Payment::pay($invoice, 500_000, PaymentMethod::Cash, today());
        $student = $invoice->student;
        $course = $invoice->course;

        foreach ([Role::Teacher, Role::Deputy, Role::Student] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('finance.invoice.pdf', $invoice))->assertForbidden();
            $this->actingAs($user)->get(route('finance.receipt.pdf', $payment))->assertForbidden();
        }

        foreach ([Role::Finance, Role::Reception] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('students.transcript.pdf', $student))->assertForbidden();
            $this->actingAs($user)->get(route('courses.transcript.pdf', $course))->assertForbidden();
        }

        auth()->logout();
        $this->get(route('finance.invoice.pdf', $invoice))->assertRedirect(route('login'));
        $this->get(route('students.transcript.pdf', $student))->assertRedirect(route('login'));
    }

    public function test_print_toolbars_link_to_the_real_pdf_downloads(): void
    {
        $invoice = $this->invoice();
        $payment = Payment::pay($invoice, 300_000, PaymentMethod::Cash, today());
        $user = User::factory()->role(Role::Finance)->create();

        $this->actingAs($user)
            ->get(route('finance.invoice.print', $invoice))
            ->assertOk()
            ->assertSee(route('finance.invoice.pdf', $invoice));

        $this->actingAs($user)
            ->get(route('finance.receipt.print', $payment))
            ->assertOk()
            ->assertSee(route('finance.receipt.pdf', $payment));

        $this->actingAs(User::factory()->role(Role::Deputy)->create())
            ->get(route('students.transcript.print', $invoice->student))
            ->assertOk()
            ->assertSee(route('students.transcript.pdf', $invoice->student));

        $this->actingAs(User::factory()->role(Role::Deputy)->create())
            ->get(route('courses.transcript.print', $invoice->course))
            ->assertOk()
            ->assertSee(route('courses.transcript.pdf', $invoice->course));
    }

    public function test_pdf_generator_replaces_local_font_face_with_bundled_font(): void
    {
        $invoice = $this->invoice();
        $html = app(PdfGenerator::class)->html('finance.print.invoice', [
            'invoice' => $invoice->load(['student', 'course', 'payments.user', 'installments']),
            'issuedBy' => null,
        ]);

        $this->assertStringContainsString('Vazirmatn-Regular.ttf', $html);
        $this->assertStringContainsString('Vazirmatn-Bold.ttf', $html);
        $this->assertStringNotContainsString("src: local('Vazirmatn')", $html);
        $this->assertStringContainsString('direction: rtl', $html);
    }
}
