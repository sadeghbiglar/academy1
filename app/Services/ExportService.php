<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\XlsxWriter;
use DateTimeInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * سرویس مشترک خروجی گزارش‌ها (شماره 60).
 *
 * هر گزارش همین یک دروازه را دارد: Excel برای کارِ داده‌ای و PDF برای چاپ.
 * ساختن فایل، سربرگ سند و شماره‌گذاری این‌جاست تا هر گزارش دوباره اختراع
 * نشود و شمارهٔ اسناد یک دنبالهٔ واحد داشته باشد.
 *
 * قاعدهٔ تاریخ (R1) همین‌جا اعمال می‌شود: هر مقدار تاریخی — چه شیء تاریخ
 * چه رشتهٔ میلادی ISO — پیش از نوشتن به شمسی برمی‌گردد. نشتِ یک تاریخ
 * میلادی به فایل خروجی یعنی گزارشِ غلطِ بی‌صدا.
 */
class ExportService
{
    /** پوشهٔ خروجی‌ها روی دیسک local؛ نادیده گرفتهٔ git است. */
    public const DIRECTORY = 'exports';

    public function __construct(private readonly XlsxWriter $writer = new XlsxWriter) {}

    /**
     * فایل Excel می‌سازد و مسیرش را برمی‌گرداند.
     *
     * @param  array<int, string>  $headers  نام ستون‌ها، فارسی
     * @param  iterable<int, array>  $rows  سلول‌ها؛ هم فهرستِ به‌ترتیبِ ستون‌ها
     *                                      هم آرایهٔ نام‌دار با نامِ ستون‌ها
     * @return string مسیر کامل فایل
     */
    public function excel(string $filename, array $headers, iterable $rows): string
    {
        $path = $this->path($filename, 'xlsx');

        // اول در نام موقت نوشته می‌شود، بعد جای‌گزین می‌شود: rename اتمی است
        // و دانلودِ هم‌زمانِ نفر دوم نیمهٔ فایل را نمی‌گیرد
        $temporary = $path.'.'.Str::random(6).'.tmp';

        $this->writer->write(
            $temporary,
            $this->headers($headers),
            $this->values($headers, $rows),
        );

        if (! @rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("فایل Excel جای‌گذاری نشد: {$path}");
        }

        return $path;
    }

    /**
     * فایل CSV می‌سازد و مسیرش را برمی‌گرداند (شماره 74).
     *
     * برای کارِ داده‌ای است مثل Excel: سرستون فارسی، تاریخ شمسی، اعداد خام.
     * BOM UTF-8 اول فایل نوشته می‌شود وگرنه Excel فارسی را «Ù…Ø§Ù†Ø¯Ù‡» نشان
     * می‌دهد و کاربر فکر می‌کند فایل خراب است.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array>  $rows
     * @return string مسیر کامل فایل
     */
    public function csv(string $filename, array $headers, iterable $rows): string
    {
        $path = $this->path($filename, 'csv');
        $temporary = $path.'.'.Str::random(6).'.tmp';

        $handle = @fopen($temporary, 'wb');

        if ($handle === false) {
            throw new RuntimeException("فایل CSV ساخته نشد: {$path}");
        }

        try {
            fwrite($handle, "\xEF\xBB\xBF");

            // escape خالی مطابق RFC 4180؛ مقدارِ پیش‌فرضِ بک‌اسلش در PHP 8.4
            // هشدار deprecation می‌دهد و فایل استاندارد نمی‌سازد
            fputcsv($handle, $this->headers($headers), ',', '"', '');

            foreach ($this->values($headers, $rows) as $row) {
                fputcsv(
                    $handle,
                    array_map(fn ($value) => $value === null ? '' : (string) $value, $row),
                    ',',
                    '"',
                    '',
                );
            }
        } finally {
            fclose($handle);
        }

        if (! @rename($temporary, $path)) {
            @unlink($temporary);

            throw new RuntimeException("فایل CSV جای‌گذاری نشد: {$path}");
        }

        return $path;
    }

    /**
     * سند چاپی PDF می‌سازد: سربرگ آموزشگاه با لوگو و شمارهٔ سند، بعد جدول.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array>  $rows
     * @return string مسیر کامل فایل
     */
    public function tablePdf(string $filename, string $title, array $headers, iterable $rows): string
    {
        $path = $this->path($filename, 'pdf');
        $html = $this->printHtml($title, $headers, $rows);

        // HTML میانی باید جایی باشد که مرورگر بتواند فایل‌های جانبی‌اش را بخواند
        $htmlPath = rtrim(sys_get_temp_dir(), '/').'/print-'.Str::random(12).'.html';
        file_put_contents($htmlPath, $html);

        // مثل Excel: نام موقت، بعد rename اتمی تا خوانندهٔ هم‌زمان PDF نیمه‌نگیرد
        $temporary = $path.'.'.Str::random(6).'.tmp';

        try {
            $this->renderPdf($htmlPath, $temporary);

            if (! is_file($temporary) || filesize($temporary) === 0) {
                throw new RuntimeException('سند PDF ساخته نشد؛ خروجی مرورگر خالی بود.');
            }

            if (! @rename($temporary, $path)) {
                throw new RuntimeException("سند PDF جای‌گذاری نشد: {$path}");
            }
        } finally {
            @unlink($htmlPath);
            @unlink($temporary);
        }

        return $path;
    }

    /**
     * HTML سند چاپی — همان چیزی که PDF از دلش درمی‌آید.
     *
     * جدا بودنش از tablePdf برای تست است: محتوای سربرگ (لوگو، شمارهٔ سند،
     * نام ستون‌ها) بدون اجرای مرورگر قابل بررسی است.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array>  $rows
     */
    public function printHtml(string $title, array $headers, iterable $rows, ?string $documentNumber = null): string
    {
        // یک بار ساخته می‌شود: $rows ممکن است تولیدکننده باشد و بار دوم خالی است
        $rows = $this->display($headers, $rows);

        return view('exports.print', [
            'title' => $title,
            'headers' => $this->headers($headers),
            'rows' => $rows,
            'rowCount' => count($rows),
            'documentNumber' => $documentNumber ?? $this->documentNumber(),
            'generatedAt' => jalali_date_time(now()),
            'academyName' => Setting::academyName(),
            'academyPhone' => Setting::academyPhone(),
            'academyAddress' => Setting::academyAddress(),
            'logo' => $this->logoUrl(),
        ])->render();
    }

    /**
     * شمارهٔ سند: کد نوع، تاریخ شمسیِ روز، و شمارهٔ ترتیبی همان روز.
     *
     * شمارنده روی فایل با قفل نوشته می‌شود تا دو خروجی هم‌زمان یک شماره
     * نگیرند؛ بی‌شماره بودن یعنی سند قابل پیگیری نیست.
     */
    public function documentNumber(string $code = 'RPT'): string
    {
        return sprintf('%s-%s-%04d', $code, jalali_date(now(), 'Ymd'), $this->nextSequence());
    }

    /** @param  array<int, string>  $headers */
    private function headers(array $headers): array
    {
        return array_values(array_map(fn ($header) => (string) $header, $headers));
    }

    /**
     * سلول‌های خام برای Excel: تاریخ شمسی، اعداد دست‌نخورده.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array>  $rows
     * @return array<int, array<int, mixed>>
     */
    private function values(array $headers, iterable $rows): array
    {
        $headers = $this->headers($headers);
        $out = [];

        foreach ($rows as $row) {
            $row = is_array($row) ? $row : iterator_to_array($row);
            $cells = array_is_list($row) ? array_values($row) : array_map(
                fn (string $header) => $row[$header] ?? null,
                $headers,
            );

            $out[] = array_map(fn ($value) => $this->cellValue($value), $cells);
        }

        return $out;
    }

    /**
     * سلول‌های آمادهٔ نمایش برای سند چاپی: ارقام فارسی، خالی به‌جای تهی.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array>  $rows
     * @return array<int, array<int, string>>
     */
    private function display(array $headers, iterable $rows): array
    {
        $out = [];

        foreach ($this->values($headers, $rows) as $row) {
            $out[] = array_map(fn ($value) => $this->text($value), $row);
        }

        return $out;
    }

    /** تاریخ میلادی هرگز به فایل خروجی نمی‌رسد (R1). */
    private function cellValue(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return jalali_date($value);
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?/', $value) === 1) {
            return jalali_date($value);
        }

        return $value;
    }

    private function text(mixed $value): string
    {
        $value = $this->cellValue($value);

        if ($value === null || $value === '') {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'بله' : 'خیر';
        }

        if (is_int($value) || is_float($value)) {
            $decimals = is_float($value) && fmod($value, 1.0) !== 0.0 ? 2 : 0;

            return to_persian_digits(number_format($value, $decimals));
        }

        return to_persian_digits((string) $value);
    }

    /** مسیر فایل خروجی؛ نامِ ناامن اصلاح می‌شود، پسوند همیشه افزوده. */
    private function path(string $filename, string $extension): string
    {
        $directory = $this->directory();

        $safe = preg_replace('~[/\\\\:*?"<>|]+~u', '-', trim($filename)) ?? '';
        $safe = trim($safe, ". \t\n\r\0\x0B");
        $safe = $safe === '' ? 'export' : $safe;

        return $directory.'/'.$safe.'.'.$extension;
    }

    private function directory(): string
    {
        $disk = Storage::disk('local');
        $path = $disk->path(self::DIRECTORY);

        if (! is_dir($path)) {
            $disk->makeDirectory(self::DIRECTORY);
        }

        return $path;
    }

    /**
     * شمارهٔ ترتیبی روز؛ با قفل فایل تا دو خروجی هم‌زمان یکی نگیرند.
     */
    private function nextSequence(): int
    {
        $file = $this->directory().'/.sequence.json';
        $handle = fopen($file, 'c+');

        if ($handle === false) {
            throw new RuntimeException('شمارهٔ سند قابل ثبت نیست؛ فایل شمارنده باز نشد.');
        }

        try {
            flock($handle, LOCK_EX);

            $data = json_decode((string) stream_get_contents($handle), true);
            $today = jalali_date(now(), 'Ymd');

            $sequence = is_array($data) && ($data['date'] ?? null) === $today
                ? (int) ($data['seq'] ?? 0) + 1
                : 1;

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode(['date' => $today, 'seq' => $sequence]));
            fflush($handle);

            return $sequence;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * آدرس لوگو برای سربرگ؛ فقط وقتی فایل واقعاً در public/ هست.
     *
     * آدرس مطلقِ file:// است چون سند HTML در مرورگرِ بدون شبکه باز می‌شود؛
     * مسیر نسبی در آن حالت پیدا نمی‌شود و سربرگ بی‌لوگو می‌ماند.
     */
    private function logoUrl(): ?string
    {
        $logo = Setting::academyLogo();

        if (blank($logo)) {
            return null;
        }

        $absolute = public_path(ltrim($logo, '/'));

        return is_file($absolute) ? 'file://'.$absolute : null;
    }

    /** HTML را با مرورگرِ headless به PDF تبدیل می‌کند. */
    private function renderPdf(string $htmlPath, string $path): void
    {
        $process = new Process([
            $this->browser(),
            '--headless',
            '--no-sandbox',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            '--no-pdf-header-footer',
            '--print-to-pdf='.$path,
            'file://'.$htmlPath,
        ], null, null, null, 90);

        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'تبدیل HTML به PDF شکست خورد: '.Str::limit($process->getErrorOutput(), 300),
            );
        }
    }

    /** مرورگر برای تبدیل PDF: از CHROMIUM_BIN شروع، وگرنه از PATH. */
    private function browser(): string
    {
        $configured = getenv('CHROMIUM_BIN') ?: null;

        if ($configured !== null) {
            if (is_file($configured) && is_executable($configured)) {
                return $configured;
            }

            throw new RuntimeException("مرورگرِ تنظیم‌شده پیدا نشد: {$configured}");
        }

        $finder = new ExecutableFinder;

        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $name) {
            $found = $finder->find($name);

            if ($found !== null) {
                return $found;
            }
        }

        throw new RuntimeException(
            'مرورگری برای تبدیل HTML به PDF نصب نیست؛ CHROMIUM_BIN را تنظیم کنید.',
        );
    }
}
