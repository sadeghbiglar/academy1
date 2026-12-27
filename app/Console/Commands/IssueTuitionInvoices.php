<?php

namespace App\Console\Commands;

use App\Rules\ValidJalaliDate;
use App\Services\TuitionBilling;
use Illuminate\Console\Command;

class IssueTuitionInvoices extends Command
{
    protected $signature = 'academy:issue-tuition
        {--date= : تاریخ ملاک به شمسی (Y/m/d)؛ پیش‌فرض امروز}';

    protected $description = 'صدور خودکار شهریهٔ دوره‌ای و ماهانهٔ ثبت‌نام‌های قطعی (تکرارپذیر)';

    public function handle(TuitionBilling $billing): int
    {
        $on = null;

        if ($this->option('date') !== null && $this->option('date') !== '') {
            if (! ValidJalaliDate::passes($this->option('date'))) {
                $this->error('تاریخ باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.');

                return self::FAILURE;
            }

            $on = miladi_date($this->option('date'));
        }

        $result = $billing->run($on);

        $this->info('فاکتورهای تازه: '.to_persian_digits($result['created']).' | ردشده‌های تکراری: '.to_persian_digits($result['skipped']));

        return self::SUCCESS;
    }
}
