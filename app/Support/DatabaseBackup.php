<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;

/*
||--------------------------------------------------------------------------
|| پشتیبان‌گیری و بازیابی پایگاه داده (شماره 61)
||--------------------------------------------------------------------------
|| یک نسخه در هر اجرا، نگهداری «چند» نسخه، مسیر قابل تنظیم از صفحهٔ
|| تنظیمات. درایورها فرق دارند:
||   - sqlite: VACUUM INTO یک نسخهٔ سازگار (snapshot) می‌گیرد؛ copy() می‌تواند
||     وسطِ نوشتن فایل بگیرد و نسخهٔ ناقص تحویل دهد.
||   - mysql/mariadb: mysqldump با --single-transaction تا قفل نگیرد.
|| بازیابی عمداً بی‌محافظ نیست: فایل باید وجود داشته باشد، و فرمانِ بازیابی
|| پشت سوییچ --force می‌آید تا یک خطای تایپی نتواند کل داده را بازنویسی کند.
*/
class DatabaseBackup
{
    /** پسوند نسخهٔ sqlite؛ با mysqldump فرق دارد چون خروجی SQL نیست. */
    private const SQLITE_EXTENSION = '.sqlite';

    private const MYSQL_EXTENSION = '.sql';

    public function directory(): string
    {
        $path = Setting::get(Setting::BACKUP_PATH);

        return rtrim(filled($path) ? $path : storage_path('app/backups'), '/');
    }

    /** تعداد نسخه‌ای که نگه داشته می‌شود؛ مقدار خراب پیش‌فرض را برمی‌گرداند. */
    public function keep(): int
    {
        $value = Setting::get(Setting::BACKUP_KEEP);

        return is_numeric($value) && (int) $value >= 1
            ? (int) $value
            : Setting::BACKUP_KEEP_DEFAULT;
    }

    /**
     * یک نسخه می‌گیرد، نسخه‌های اضافه را حذف و مسیر فایل را برمی‌گرداند.
     *
     * @throws RuntimeException اگر پوشه ساخته نشود یا درایور پشتیبانی نشود
     */
    public function run(?int $keep = null): string
    {
        $directory = $this->directory();

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("پوشهٔ پشتیبان ساخته نشد: {$directory}");
        }

        $target = $this->nextTarget($directory);

        match ($this->driver()) {
            'sqlite' => $this->dumpSqlite($target),
            'mysql', 'mariadb' => $this->dumpMysql($target),
            default => throw new RuntimeException(
                "پشتیبان برای درایور «{$this->driver()}» پشتیبانی نمی‌شود."
            ),
        };

        if (! is_file($target) || filesize($target) === 0) {
            throw new RuntimeException("پشتیبان ساخته نشد: {$target}");
        }

        $this->prune($keep ?? $this->keep());

        return $target;
    }

    /**
     * بازیابی از یک فایل پشتیبان.
     *
     * @throws RuntimeException اگر فایل نباشد یا بازیابی شکست بخورد
     */
    public function restore(string $file): void
    {
        if (! is_file($file)) {
            throw new RuntimeException("فایل پشتیبان پیدا نشد: {$file}");
        }

        match ($this->driver()) {
            'sqlite' => $this->restoreSqlite($file),
            'mysql', 'mariadb' => $this->restoreMysql($file),
            default => throw new RuntimeException(
                "بازیابی برای درایور «{$this->driver()}» پشتیبانی نمی‌شود."
            ),
        };
    }

    /**
     * فایل‌های پشتیبان موجود، از تازه‌ترین به کهنه‌ترین.
     *
     * @return array<int, string>
     */
    public function files(): array
    {
        $directory = $this->directory();

        if (! is_dir($directory)) {
            return [];
        }

        $files = array_merge(
            glob($directory.'/academy-*.sql') ?: [],
            glob($directory.'/academy-*.sqlite') ?: [],
        );

        // mtime اول، نام دوم: دو فایلِ هم‌زمان باید ترتیب قطعی داشته باشند
        // وگرنه prune در دو اجرا می‌تواند فایل متفاوتی حذف کند.
        usort($files, function (string $a, string $b): int {
            return (filemtime($b) <=> filemtime($a))
                ?: strcmp(basename($b), basename($a));
        });

        return $files;
    }

    /** حذف نسخه‌های فراتر از سقف؛ تعداد حذف‌شده را برمی‌گرداند. */
    public function prune(int $keep): int
    {
        $deleted = 0;

        foreach (array_slice($this->files(), max(1, $keep)) as $file) {
            if (@unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** تعداد نسخه‌های موجود. */
    public function count(): int
    {
        return count($this->files());
    }

    /**
     * آرگومان‌های mysqldump — جدا و عمومی تا بدون اجرا قابل تست باشد.
     *
     * رمز عبور اینجا نمی‌آید؛ از طریق متغیر محیطی MYSQL_PWD داده می‌شود تا
     * در فهرست پروسه‌های سیستم (ps) دیده نشود.
     *
     * @return array<int, string>
     */
    public function mysqldumpArguments(string $target, ?string $connection = null): array
    {
        $config = $this->connectionConfig($connection);

        return array_values(array_filter([
            'mysqldump',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            '--single-transaction',
            '--routines',
            '--triggers',
            '--no-tablespaces',
            '--result-file='.$target,
            $config['database'] ?? '',
        ], fn ($value) => $value !== '' && $value !== null));
    }

    /** آرگومان‌های بازیابی mysql (بدون رمز؛ MYSQL_PWD). */
    public function mysqlRestoreArguments(string $database, ?string $connection = null): array
    {
        $config = $this->connectionConfig($connection);

        return array_values(array_filter([
            'mysql',
            '--host='.($config['host'] ?? '127.0.0.1'),
            '--port='.($config['port'] ?? 3306),
            '--user='.($config['username'] ?? ''),
            $database,
        ], fn ($value) => $value !== '' && $value !== null));
    }

    private function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    /** نام فایل بعدی؛ اگر در همان ثانیه فایلی ساخته شده باشد پسوند می‌گیرد. */
    private function nextTarget(string $directory): string
    {
        $extension = $this->driver() === 'sqlite' ? self::SQLITE_EXTENSION : self::MYSQL_EXTENSION;
        $base = $directory.'/academy-'.now()->format('Ymd-His');
        $target = $base.$extension;

        $suffix = 1;
        while (file_exists($target)) {
            $target = $base.'-'.$suffix.$extension;
            $suffix++;
        }

        return $target;
    }

    private function dumpSqlite(string $target): void
    {
        DB::unprepared('VACUUM INTO '.$this->quote($target));
    }

    private function dumpMysql(string $target): void
    {
        $process = new Process(
            $this->mysqldumpArguments($target),
            null,
            ['MYSQL_PWD' => (string) ($this->connectionConfig()['password'] ?? '')],
        );
        $process->setTimeout(null);
        $process->run();

        if (! $process->isSuccessful()) {
            @unlink($target);

            throw new RuntimeException('پشتیبان mysqldump ناموفق بود: '.$process->getErrorOutput());
        }
    }

    private function restoreSqlite(string $file): void
    {
        $target = config('database.connections.'.config('database.default').'.database');

        // دیتابیس :memory: فایلی برای بازنویسی ندارد؛ باید صریح گفته شود،
        // نه اینکه بی‌صدا عملیات روی حافظهٔ موقت انجام شود و بعد از بین برود.
        if (! is_string($target) || $target === '' || $target === ':memory:') {
            throw new RuntimeException(
                'بازیابی sqlite فقط روی پایگاه دادهٔ فایلی ممکن است؛ '
                .'DB_DATABASE باید مسیر یک فایل باشد نه :memory:.'
            );
        }

        // بستن اتصال پیش از جایگزینی فایل؛ PDO ویندوز/لینوکس روی فایلِ باز قفل دارد.
        DB::purge();

        // نسخهٔ فعلی قبل از بازنویسی نگه داشته می‌شود تا بازیابیِ اشتباه
        // خودِ دادهٔ موجود را هم از بین نبرد.
        if (is_file($target)) {
            @copy($target, $target.'.before-restore');
        }

        if (! copy($file, $target)) {
            throw new RuntimeException("کپی فایل پشتیبان روی {$target} ناموفق بود.");
        }

        DB::purge();
    }

    private function restoreMysql(string $file): void
    {
        $process = new Process(
            $this->mysqlRestoreArguments((string) config('database.connections.'.config('database.default').'.database')),
            null,
            ['MYSQL_PWD' => (string) ($this->connectionConfig()['password'] ?? '')],
        );
        $process->setInput(file_get_contents($file));
        $process->setTimeout(null);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('بازیابی mysql ناموفق بود: '.$process->getErrorOutput());
        }

        DB::purge();
    }

    /**
     * تنظیمات اتصالِ دلخواه یا اتصال پیش‌فرض.
     *
     * @return array<string, mixed>
     */
    private function connectionConfig(?string $connection = null): array
    {
        $name = $connection ?? (string) config('database.default');

        return config("database.connections.{$name}") ?: [];
    }

    private function quote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
}
