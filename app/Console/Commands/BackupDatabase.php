<?php

namespace App\Console\Commands;

use App\Support\DatabaseBackup;
use Illuminate\Console\Command;
use RuntimeException;

/*
||--------------------------------------------------------------------------
|| پشتیبان روزانه از پایگاه داده (شماره 61)
||--------------------------------------------------------------------------
|| در زمان‌بندی (routes/console.php) اجرا می‌شود؛ مسیر و تعداد نسخه از
|| تنظیمات آموزشگاه می‌آید. خروجی فرمان باید برای لاگِ cron خوانا باشد:
|| مسیر فایل و تعداد نسخه‌های باقی‌مانده هر دو چاپ می‌شوند.
*/
class BackupDatabase extends Command
{
    protected $signature = 'academy:backup
        {--keep= : تعداد نسخه‌های نگهداری‌شده به‌جای مقدار تنظیمات}';

    protected $description = 'گرفتن پشتیبان از پایگاه داده و حذف نسخه‌های اضافه';

    public function handle(DatabaseBackup $backup): int
    {
        $keep = $this->option('keep');

        if ($keep !== null && (! is_numeric($keep) || (int) $keep < 1)) {
            $this->error('--keep باید عددی بزرگ‌تر از صفر باشد.');

            return self::FAILURE;
        }

        try {
            $path = $backup->run($keep === null ? null : (int) $keep);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("پشتیبان ساخته شد: {$path}");
        $this->info('نسخه‌های موجود: '.$backup->count());

        return self::SUCCESS;
    }
}
