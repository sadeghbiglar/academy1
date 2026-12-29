<?php

namespace App\Http\Controllers;

use App\Enums\ReminderChannel;
use App\Models\Invoice;
use App\Services\DebtReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** ارسال دستی و گروهی یادآوری بدهی (شماره 71). */
class DebtReminderController extends Controller
{
    public function store(Request $request, Invoice $invoice, DebtReminderService $service): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:'.implode(',', array_column(ReminderChannel::cases(), 'value'))],
        ]);

        try {
            $reminder = $service->sendOne($invoice, ReminderChannel::from($data['channel']), auth()->user(), true);
        } catch (ValidationException $exception) {
            return back()->with('error', collect($exception->errors())->flatten()->first());
        }

        return back()->with(
            $reminder->status->value === 'sent' ? 'success' : 'error',
            $reminder->status->value === 'sent'
                ? 'یادآوری ارسال شد.'
                : 'ارسال نشد: '.($reminder->error ?? 'علت نامشخص'),
        );
    }

    public function sendDue(DebtReminderService $service): RedirectResponse
    {
        $counts = $service->sendDue(null, auth()->user());

        return back()->with('success', sprintf(
            'یادآوری‌ها: %s ارسال شد، %s ناموفق، %s ردشده.',
            to_persian_digits($counts['sent']),
            to_persian_digits($counts['failed']),
            to_persian_digits($counts['skipped']),
        ));
    }
}
