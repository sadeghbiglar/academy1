<?php

namespace App\Services;

use App\Contracts\MessagingSender;
use App\Enums\InvoiceStatus;
use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use App\Models\ActivityLog;
use App\Models\DebtReminder;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * یادآوری قسطِ سررسیدشده و بدهی معوق به سرپرست (شماره 71).
 *
 * ارسال از طریق MessagingSender (پشت interface، قابل mock در تست) است و هر
 * نتیجه در debt_reminders و activity_logs ثبت می‌شود. تکرار همان فاکتور در
 * همان روز جلوگیری می‌شود؛ شمارهٔ سرپرست هرگز در پیام‌های هشدار/لاگ کامل
 * نمایش داده نمی‌شود.
 */
class DebtReminderService
{
    public function __construct(private readonly MessagingSender $sender) {}

    /** فاکتورهایی که تا تاریخ $on سررسید داشته و هنوز بدهی دارند. */
    public function candidates(?string $on = null)
    {
        $on ??= today()->toDateString();

        return Invoice::query()
            ->whereIn('status', [
                InvoiceStatus::Issued->value,
                InvoiceStatus::Partial->value,
                InvoiceStatus::Overdue->value,
            ])
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<=', $on)
            ->with(['student.guardians', 'course'])
            ->orderBy('due_at')
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->remaining() > 0)
            ->values();
    }

    /** @return array{sent: int, failed: int, skipped: int} */
    public function sendDue(?string $on = null, ?User $by = null): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($this->candidates($on) as $invoice) {
            $channel = $this->defaultChannel();

            if ($channel === null) {
                $counts['skipped']++;

                continue;
            }

            $reminder = $this->sendOne($invoice, $channel, $by);

            if ($reminder->status === ReminderStatus::Sent) {
                $counts['sent']++;
            } elseif ($reminder->status === ReminderStatus::Failed) {
                $counts['failed']++;
            } else {
                $counts['skipped']++;
            }
        }

        return $counts;
    }

    /** ارسال دستی (یاогда در sendDue) برای یک فاکتور. */
    public function sendOne(
        Invoice $invoice,
        ReminderChannel $channel,
        ?User $by = null,
        bool $force = false,
    ): DebtReminder {
        if (! $invoice->status->countsAsReceivable() || $invoice->remaining() <= 0) {
            throw ValidationException::withMessages([
                'invoice' => 'این فاکتور بدهی ندارد و یادآوری نمی‌خواهد.',
            ]);
        }

        if (! $force && $this->alreadySentToday($invoice, $channel)) {
            return DebtReminder::create([
                'student_id' => $invoice->student_id,
                'invoice_id' => $invoice->id,
                'channel' => $channel,
                'recipient' => '',
                'message' => '',
                'status' => ReminderStatus::Skipped,
                'error' => 'امروز برای این فاکتور یادآوری ارسال شده است.',
                'sent_by' => $by?->id,
                'sent_at' => now(),
            ]);
        }

        $guardian = $this->guardianFor($invoice);
        $recipient = $guardian?->mobile !== null ? trim(to_english_digits($guardian->mobile)) : '';

        if ($recipient === '') {
            return $this->record($invoice, $guardian, $channel, '', '', ReminderStatus::Skipped,
                'شمارهٔ موبایلی برای سرپرست این دانش‌آموز ثبت نشده است.', $by);
        }

        $message = $this->message($invoice);

        try {
            $result = $this->sender->send($recipient, $message, $channel->value);
        } catch (\Throwable $exception) {
            $result = ['sent' => false, 'message' => 'خطا در درگاه: '.$exception->getMessage()];
        }

        return $this->record(
            $invoice,
            $guardian,
            $channel,
            $recipient,
            $message,
            $result['sent'] ? ReminderStatus::Sent : ReminderStatus::Failed,
            $result['sent'] ? null : $result['message'],
            $by,
        );
    }

    public function defaultChannel(): ?ReminderChannel
    {
        if (Setting::whatsappEnabled()) {
            return ReminderChannel::WhatsApp;
        }

        return Setting::smsEnabled() ? ReminderChannel::Sms : null;
    }

    private function alreadySentToday(Invoice $invoice, ReminderChannel $channel): bool
    {
        return DebtReminder::query()
            ->where('invoice_id', $invoice->id)
            ->where('channel', $channel->value)
            ->where('status', ReminderStatus::Sent->value)
            ->whereDate('sent_at', today()->toDateString())
            ->exists();
    }

    private function guardianFor(Invoice $invoice): ?Guardian
    {
        $guardians = $invoice->student?->guardians;

        if ($guardians === null || $guardians->isEmpty()) {
            return null;
        }

        return $guardians->first(fn (Guardian $g) => $g->is_primary && trim((string) $g->mobile) !== '')
            ?? $guardians->first(fn (Guardian $g) => trim((string) $g->mobile) !== '');
    }

    private function message(Invoice $invoice): string
    {
        $student = $invoice->student?->full_name ?? 'دانش‌آموز';
        $amount = to_persian_digits(number_format($invoice->remaining())).' '.Setting::currency();
        $due = $invoice->dueAtJalali() ? to_persian_digits($invoice->dueAtJalali()) : 'سررسیدشده';

        return sprintf(
            'یادآوری بدهی | %s | فاکتور %s | مبلغ باقی‌مانده: %s | سررسید: %s. لطفاً برای تسویه با %s تماس بگیرید.',
            $student,
            to_persian_digits($invoice->number),
            $amount,
            $due,
            Setting::academyName(),
        );
    }

    private function record(
        Invoice $invoice,
        ?Guardian $guardian,
        ReminderChannel $channel,
        string $recipient,
        string $message,
        ReminderStatus $status,
        ?string $error,
        ?User $by,
    ): DebtReminder {
        $reminder = DebtReminder::create([
            'student_id' => $invoice->student_id,
            'invoice_id' => $invoice->id,
            'guardian_id' => $guardian?->id,
            'sent_by' => $by?->id,
            'channel' => $channel,
            'recipient' => $recipient,
            'message' => $message,
            'status' => $status,
            'error' => $error,
            'sent_at' => now(),
        ]);

        ActivityLog::record(
            $invoice,
            'debt_reminder_'.$status->value,
            null,
            [
                'channel' => $channel->label(),
                'recipient' => $reminder->maskedRecipient(),
                'status' => $status->label(),
                'error' => $error,
                'message' => $message,
            ],
        );

        return $reminder;
    }
}
