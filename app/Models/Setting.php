<?php

namespace App\Models;

use App\Enums\MessagingMode;
use App\Enums\MessagingProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * تنظیمات آموزشگاه، کلید/مقدار.
 *
 * یک مدل ساده که در صفحهٔ تنظیمات هم خوانده می‌شود هم در رسید چاپی. اولی که
 * صفحهٔ تنظیمات ساخته شد، خواندنش از همین‌جا می‌آید.
 */
class Setting extends Model
{
    public const ACADEMY_NAME = 'academy.name';

    public const ACADEMY_PHONE = 'academy.phone';

    public const ACADEMY_ADDRESS = 'academy.address';

    public const ACADEMY_LOGO = 'academy.logo';

    public const ATTENDANCE_WARNING = 'attendance.warning_below';

    // ── مالی ───────────────────────────────────────────────

    public const CURRENCY = 'finance.currency';

    public const TAX_PERCENT = 'finance.tax_percent';

    /** شمارهٔ بعدیِ فاکتور؛ هنگام صدور رزرو و جلو برده می‌شود. */
    public const INVOICE_NEXT_NUMBER = 'finance.invoice_next_number';

    // ── سال و ترم جاری ────────────────────────────────────

    public const ACADEMIC_YEAR = 'academic.year';

    public const TERM = 'academic.term';

    // ── پیامک و واتساپ (شماره 72؛ فقطمدیر) ─────────────

    public const BACKUP_PATH = 'system.backup_path';

    public const BACKUP_KEEP = 'system.backup_keep';

    // ── پیامک و واتساپ (شماره 72؛ کلید فقط با نقش مدیر) ─────────

    public const MESSAGING_PROVIDER = 'messaging.provider';

    public const MESSAGING_MODE = 'messaging.mode';

    public const MESSAGING_API_KEY = 'messaging.api_key';

    public const MESSAGING_SENDER = 'messaging.sender';

    public const MESSAGING_WEBHOOK_URL = 'messaging.webhook_url';

    public const MESSAGING_SMS_ENABLED = 'messaging.sms_enabled';

    public const MESSAGING_WHATSAPP_ENABLED = 'messaging.whatsapp_enabled';

    public const MESSAGING_LAST_TEST_AT = 'messaging.last_test_at';

    public const MESSAGING_LAST_TEST_RESULT = 'messaging.last_test_result';

    /** تعداد پیش‌فرض نسخه‌های نگهداری‌شده اگر مدیر تنظیم نکرده باشد. */
    public const BACKUP_KEEP_DEFAULT = 14;

    protected $fillable = ['key', 'value', 'group'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::query()->where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, ?string $value, string $group = 'general'): self
    {
        return static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
    }

    public static function messagingProvider(): MessagingProvider
    {
        return MessagingProvider::tryFrom(static::get(self::MESSAGING_PROVIDER) ?? '')
            ?? MessagingProvider::None;
    }

    public static function messagingMode(): MessagingMode
    {
        return MessagingMode::tryFrom(static::get(self::MESSAGING_MODE) ?? '')
            ?? MessagingMode::Log;
    }

    public static function messagingApiKey(): ?string
    {
        $key = static::get(self::MESSAGING_API_KEY);

        return $key === null || trim($key) === '' ? null : $key;
    }

    /** برای نمایش در UI: هرگز کلید کامل برگردانده نمی‌شود. */
    public static function maskedMessagingApiKey(): ?string
    {
        $key = static::messagingApiKey();

        if ($key === null) {
            return null;
        }

        $tail = substr($key, -4);

        return '••••••'.$tail;
    }

    public static function messagingSender(): ?string
    {
        return static::get(self::MESSAGING_SENDER);
    }

    public static function messagingWebhookUrl(): ?string
    {
        return static::get(self::MESSAGING_WEBHOOK_URL);
    }

    public static function smsEnabled(): bool
    {
        return static::get(self::MESSAGING_SMS_ENABLED) === '1';
    }

    public static function whatsappEnabled(): bool
    {
        return static::get(self::MESSAGING_WHATSAPP_ENABLED) === '1';
    }

    /** نام آموزشگاه برای سربرگ رسید. نبودنش نباید صفحه را خراب کند. */
    public static function academyName(): string
    {
        return static::get(self::ACADEMY_NAME, 'آموزشگاه') ?? 'آموزشگاه';
    }

    public static function academyPhone(): ?string
    {
        return static::get(self::ACADEMY_PHONE);
    }

    public static function academyAddress(): ?string
    {
        return static::get(self::ACADEMY_ADDRESS);
    }

    /**
     * مسیر فایل لوگو نسبت به public/ — مثلاً «logo.png».
     *
     * نبودش null است نه خطا: سربرگ چاپ باید بدون لوگو هم سندِ قابل استفاده
     * بدهد، چون تنظیم لوگو ممکن است هنوز انجام نشده باشد.
     */
    public static function academyLogo(): ?string
    {
        return static::get(self::ACADEMY_LOGO);
    }

    /**
     * آستانهٔ هشدار حضور.
     *
     * مقدار خراب در تنظیمات نباید کل گزارش حضور را از کار بیندازد؛ مقدار
     * پیش‌فرض برمی‌گردد.
     */
    public static function attendanceWarning(): float
    {
        $value = static::get(self::ATTENDANCE_WARNING);

        return is_numeric($value) ? (float) $value : 80.0;
    }

    /**
     * واحد پول برای مبالغ چاپی (فاکتور، رسید).
     *
     * پیش‌فرض «تومان»: آموزشگاهی که هنوز تنظیم نکرده باید سندِ درست بگیرد،
     * نه برچسبِ خالی کنار مبلغ.
     */
    public static function currency(): string
    {
        return static::get(self::CURRENCY) ?: 'تومان';
    }

    /**
     * درصد مالیات/عوارض فاکتور.
     *
     * مقدار خراب (غیرعددی یا بیرون از ۰ تا ۱۰۰) صفر برمی‌گرداند: تنظیمِ
     * اشتباه نباید روی سند مالی درصدِ نامفهوم چاپ کند. محدوده در صفحهٔ
     * تنظیمات هم اعتبارسنجی می‌شود؛ این‌جا فقط نگهبانِ لایهٔ نمایش است.
     */
    public static function taxPercent(): float
    {
        $value = static::get(self::TAX_PERCENT);

        if (! is_numeric($value)) {
            return 0.0;
        }

        $percent = (float) $value;

        return $percent >= 0 && $percent <= 100 ? $percent : 0.0;
    }

    /**
     * شمارهٔ فاکتور بعدی.
     *
     * null یعنی تنظیم نشده؛ آن‌وقت شماره‌گذاری مثل قبل از بیشترین شناسهٔ
     * موجود ادامه می‌یابد (Invoice::nextNumber). مقدار صفر یا غیرعدد هم
     * null می‌شود چون شمارهٔ فاکتور نمی‌تواند صفر باشد.
     */
    public static function invoiceNextNumber(): ?int
    {
        $value = static::get(self::INVOICE_NEXT_NUMBER);

        return is_numeric($value) && (float) $value >= 1 ? (int) $value : null;
    }

    /**
     * سال تحصیلی جاری، مثلاً «۱۴۰۴–۱۴۰۵» — رشتهٔ نمایشی است، نه بازهٔ
     * تاریخی؛ بازهٔ واقعی سال/ترم در بخش زمان‌بندی ثبت می‌شود.
     */
    public static function academicYear(): ?string
    {
        return static::get(self::ACADEMIC_YEAR);
    }

    /** ترم جاری: اول، دوم یا تابستان. */
    public static function term(): ?string
    {
        return static::get(self::TERM);
    }

    /**
     * مسیر پوشهٔ پشتیبان.
     *
     * نبودنِ تنظیم نباید پشتیبان را از کار بیندازد؛ پیش‌فرض storage/app/backups
     * همیشه قابل نوشتن است و در داکیومنت هم اعلام شده.
     */
    public static function backupPath(): string
    {
        $path = static::get(self::BACKUP_PATH);

        return filled($path) ? $path : storage_path('app/backups');
    }

    /** تعداد نسخه‌های نگهداری‌شده؛ مقدار خراب یا کمتر از ۱ پیش‌فرض را می‌دهد. */
    public static function backupKeep(): int
    {
        $value = static::get(self::BACKUP_KEEP);

        return is_numeric($value) && (int) $value >= 1 ? (int) $value : self::BACKUP_KEEP_DEFAULT;
    }
}
