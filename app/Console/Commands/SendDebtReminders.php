<?php

namespace App\Console\Commands;

use App\Rules\ValidJalaliDate;
use App\Services\DebtReminderService;
use Illuminate\Console\Command;

class SendDebtReminders extends Command
{
    protected $signature = 'academy:send-debt-reminders
        {--date= : تاریخ ملاک به شمسی (Y/m/d)؛ پیش‌فرض امروز}';

    protected $description = 'ارسال یادآوری پیامک/واتساپ بدهی‌های سررسیدشده به سرپرستان';

    public function handle(DebtReminderService $service): int
    {
        $on = null;

        if ($this->option('date') !== null && $this->option('date') !== '') {
            if (! ValidJalaliDate::passes($this->option('date'))) {
                $this->error('تاریخ باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.');

                return self::FAILURE;
            }

            $on = miladi_date($this->option('date'));
        }

        $counts = $service->sendDue($on);

        $this->info(
            'ارسال شد: '.to_persian_digits($counts['sent'])
            .' | ناموفق: '.to_persian_digits($counts['failed'])
            .' | ردشده: '.to_persian_digits($counts['skipped']),
        );

        return self::SUCCESS;
    }
}
