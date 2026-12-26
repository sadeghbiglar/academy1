<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/*
||--------------------------------------------------------------------------
|| بازیابی پایگاه داده از فایل پشتیبان (شماره 61)
||--------------------------------------------------------------------------
|| بازیابی یعنی بازنویسی کل دادهٔ فعلی، پس بدون --force اجرا نمی‌شود.
|| حین بازیابی برنامه به حالت تعمیر می‌رود تا درخواست‌های همزمان روی
|| دیتابیسِ نیمه‌بازیابی‌شده ننویسند؛ در هر دو مسیر موفق و شکست، از
|| حالت تعمیر بیرون می‌آییم.
*/
class RestoreDatabase extends Command
{
    protected $signature = 'academy:restore
        {file : مسیر فایل پشتیبان}
        {--force : تأیید بازنویسی پایگاه دادهٔ فعلی}';

    protected $description = 'بازیابی پایگاه داده از یک فایل پشتیبان';

    public function handle(DatabaseBackup $backup): int
    {
        $file = (string) $this->argument('file');

        if (! $this->option('force')) {
            $this->error('بازیابی بدون --force اجرا نمی‌شود؛ این فرمان کل پایگاه دادهٔ فعلی را بازنویسی می‌کند.');

            return self::FAILURE;
        }

        if (! is_file($file)) {
            $this->error("فایل پشتیبان پیدا نشد: {$file}");

            return self::FAILURE;
        }

        Artisan::call('down');

        try {
            $backup->restore($file);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            Artisan::call('up');
        }

        $this->info("بازیابی انجام شد: {$file}");

        return self::SUCCESS;
    }
}
