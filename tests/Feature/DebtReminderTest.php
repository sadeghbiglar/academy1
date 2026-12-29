<?php

namespace Tests\Feature;

use App\Contracts\MessagingSender;
use App\Enums\InvoiceStatus;
use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\DebtReminder;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Services\DebtReminderService;
use App\Services\MessagingGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| یادآوری پیامکی/واتساپ بدهی (شماره 71)
|--------------------------------------------------------------------------|
| درگاه پشت MessagingSender mock می‌شود؛ بدون شمارهٔ واقعی، ارسال دستی و
| گروهی، جلوگیری از تکرار، نبود سرپرست و ثبت در activity_logs سنجیده می‌شود.
*/

class DebtReminderTest extends TestCase
{
    use RefreshDatabase;

    private function dueInvoice(?string $dueAt = '2026-09-01', int $amount = 1_500_000): Invoice
    {
        $student = Student::factory()->create();
        Guardian::create([
            'student_id' => $student->id,
            'first_name' => 'پدر',
            'last_name' => 'دانش‌آموز',
            'relation' => 'پدر',
            'mobile' => '09123456789',
            'is_primary' => true,
        ]);

        return Invoice::issue($student, Course::factory()->create(), $amount, dueAt: $dueAt);
    }

    private function enableSms(): void
    {
        Setting::put(Setting::MESSAGING_PROVIDER, 'kavenegar', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '1', 'messaging');
        Setting::put(Setting::MESSAGING_WHATSAPP_ENABLED, '0', 'messaging');
    }

    public function test_gateway_is_bound_to_the_interface(): void
    {
        $this->assertInstanceOf(MessagingGateway::class, app(MessagingSender::class));
    }

    public function test_manual_sms_reminder_goes_to_primary_guardian_and_logs_masked_recipient(): void
    {
        $this->enableSms();
        $invoice = $this->dueInvoice();
        $finance = User::factory()->role(Role::Finance)->create();

        $sender = $this->mock(MessagingSender::class);
        $sender->shouldReceive('send')->once()
            ->withArgs(function (string $to, string $message, string $channel) use ($invoice) {
                return $to === '09123456789'
                    && $channel === 'sms'
                    && str_contains($message, $invoice->student->full_name)
                    && str_contains($message, to_persian_digits($invoice->number))
                    && str_contains($message, to_persian_digits(number_format($invoice->remaining())));
            })
            ->andReturn(['sent' => true, 'message' => 'ارسال شد']);

        $response = $this->actingAs($finance)
            ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms']);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $reminder = DebtReminder::query()->sole();
        $this->assertSame($invoice->id, $reminder->invoice_id);
        $this->assertSame($invoice->student_id, $reminder->student_id);
        $this->assertSame(ReminderChannel::Sms, $reminder->channel);
        $this->assertSame(ReminderStatus::Sent, $reminder->status);
        $this->assertSame('0912****6789', $reminder->maskedRecipient());
        $this->assertSame($finance->id, $reminder->sent_by);

        $log = ActivityLog::query()->where('event', 'debt_reminder_sent')->sole();
        $this->assertSame('0912****6789', $log->after['recipient']);
        $this->assertStringNotContainsString('09123456789', json_encode($log->after, JSON_UNESCAPED_UNICODE));
    }

    public function test_failed_gateway_response_is_recorded_as_failed(): void
    {
        $this->enableSms();
        $invoice = $this->dueInvoice();

        $this->mock(MessagingSender::class)
            ->shouldReceive('send')->once()
            ->andReturn(['sent' => false, 'message' => 'درگاه پاسخ ناموفق داد (کد 401).']);

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms'])
            ->assertSessionHas('error');

        $reminder = DebtReminder::query()->sole();
        $this->assertSame(ReminderStatus::Failed, $reminder->status);
        $this->assertStringContainsString('401', (string) $reminder->error);
        $this->assertDatabaseHas('activity_logs', ['event' => 'debt_reminder_failed']);
    }

    public function test_missing_guardian_mobile_is_recorded_as_skipped_without_calling_gateway(): void
    {
        $this->enableSms();
        $student = Student::factory()->create();
        $invoice = Invoice::issue($student, Course::factory()->create(), 900_000, dueAt: '2026-09-01');

        $sender = $this->mock(MessagingSender::class);
        $sender->shouldNotReceive('send');

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms']);

        $reminder = DebtReminder::query()->sole();
        $this->assertSame(ReminderStatus::Skipped, $reminder->status);
        $this->assertStringContainsString('سرپرست', (string) $reminder->error);
    }

    public function test_batch_send_due_only_targets_overdue_invoices_and_is_idempotent_per_day(): void
    {
        Setting::put(Setting::MESSAGING_PROVIDER, 'kavenegar', 'messaging');
        Setting::put(Setting::MESSAGING_SMS_ENABLED, '0', 'messaging');
        Setting::put(Setting::MESSAGING_WHATSAPP_ENABLED, '1', 'messaging');

        $due = $this->dueInvoice('2026-09-01');
        $future = $this->dueInvoice('2027-01-01');

        $sender = $this->mock(MessagingSender::class);
        $sender->shouldReceive('send')->once()
            ->with('09123456789', \Mockery::type('string'), 'whatsapp')
            ->andReturn(['sent' => true, 'message' => 'ارسال شد']);

        $first = app(DebtReminderService::class)->sendDue('2026-10-01');
        $this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 0], $first);

        $second = app(DebtReminderService::class)->sendDue('2026-10-01');
        $this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 1], $second);

        $this->assertSame(1, DebtReminder::query()->where('status', ReminderStatus::Sent->value)->count());
        $this->assertDatabaseCount('debt_reminders', 2);
        $this->assertSame($due->id, DebtReminder::query()->where('status', ReminderStatus::Sent->value)->sole()->invoice_id);
        $this->assertNotSame($future->id, $due->id);
    }

    public function test_command_uses_shamsi_date_and_reports_counts(): void
    {
        $this->enableSms();
        $this->dueInvoice('2026-09-01');

        $this->mock(MessagingSender::class)
            ->shouldReceive('send')->once()
            ->andReturn(['sent' => true, 'message' => 'ارسال شد']);

        $this->artisan('academy:send-debt-reminders', ['--date' => '۱۴۰۵/۰۷/۱۰'])
            ->assertSuccessful()
            ->expectsOutputToContain('ارسال شد: ۱');

        $this->artisan('academy:send-debt-reminders', ['--date' => '2026-10-04'])
            ->assertFailed();
    }

    public function test_roles_and_invoice_history_display(): void
    {
        $this->enableSms();
        $invoice = $this->dueInvoice();

        $this->mock(MessagingSender::class)
            ->shouldReceive('send')->andReturn(['sent' => true, 'message' => 'ارسال شد']);

        foreach ([Role::Admin, Role::Finance, Role::Staff, Role::Reception] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('finance.index'))
                ->assertOk()
                ->assertSee(route('finance.debt-reminders.send-due'));
        }

        foreach ([Role::Deputy, Role::Teacher, Role::Student] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms'])
                ->assertForbidden();
        }

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms']);

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->get(route('finance.show', $invoice))
            ->assertOk()
            ->assertSee('تاریخچهٔ یادآوری‌ها')
            ->assertSee('0912****6789')
            ->assertDontSee('09123456789');
    }

    public function test_paid_invoice_cannot_get_a_reminder(): void
    {
        $this->enableSms();
        $invoice = $this->dueInvoice();
        $invoice->update(['status' => InvoiceStatus::Paid]);

        $sender = $this->mock(MessagingSender::class);
        $sender->shouldNotReceive('send');

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->post(route('finance.debt-reminders.store', $invoice), ['channel' => 'sms'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('debt_reminders', 0);
    }
}
