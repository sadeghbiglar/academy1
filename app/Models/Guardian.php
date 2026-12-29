<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * سرپرست دانش‌آموز.
 *
 * هر دانش‌آموز چند سرپرست دارد ولی فقط یکی «اصلی» است — همانی که به او زنگ
 * می‌زنند. این قاعده با ایندکس یکتا enforce نشد چون
 * unique(student_id, is_primary) بیش از حد سخت‌گیر است و حتی دو سرپرست
 * غیر‌اصلی را هم رد می‌کند؛ partial index هم بین sqlite و mysql یکسان رفتار
 * نمی‌کند. پس در مدل اعمال می‌شود.
 */
class Guardian extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'first_name',
        'last_name',
        'relation',
        'mobile',
        'phone',
        'email',
        'national_code',
        'bank_name',
        'account_number',
        'iban',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * نسبت سرپرست به دانش‌آموز.
     *
     * متن آزاد است و در جدول مقدار دارد؛ نگاشت به فهرست ثابت یعنی هر
     * نسبت جدیدی یک مهاجرت دیتابیس می‌خواهد، در حالی که «عمو» هم یک نسبت
     * معتبر است.
     */
    public function relationLabel(): string
    {
        return $this->relation ?: '—';
    }

    /** نرمال‌سازی شبای ایران: ارقام فارسی، حذف فاصله/خط تیره و بزرگ‌کردن IR. */
    public static function normalizeIban(?string $iban): ?string
    {
        if ($iban === null || trim($iban) === '') {
            return null;
        }

        $normalized = strtoupper(preg_replace('/[\s\x{200C}\x{200D}-]+/u', '', to_english_digits(trim($iban))) ?? '');

        return $normalized === '' ? null : $normalized;
    }

    /** اعتبارسنجی شبای ایران (IR + ۲ رقم کنترل + ۲۲ رقم، الگوریتم mod-97). */
    public static function isValidIban(?string $iban): bool
    {
        $normalized = self::normalizeIban($iban);

        if ($normalized === null || ! preg_match('/^IR\d{24}$/', $normalized)) {
            return false;
        }

        // جابه‌جایی ۴ نویسهٔ ابتدا به انتها و تبدیل IR به ۱۸۲۷
        $rearranged = substr($normalized, 4).'1827'.substr($normalized, 2, 2);
        $remainder = 0;

        foreach (str_split($rearranged) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }

    /** شمارهٔ حساب فقط رقم و بین ۸ تا ۲۴ نویسه. */
    public static function isValidAccountNumber(?string $number): bool
    {
        $normalized = self::normalizeAccountNumber($number);

        return $normalized !== null && (bool) preg_match('/^\d{8,24}$/', $normalized);
    }

    public static function normalizeAccountNumber(?string $number): ?string
    {
        if ($number === null || trim($number) === '') {
            return null;
        }

        $normalized = to_english_digits(trim($number));

        return $normalized === '' ? null : $normalized;
    }

    public function hasBankDetails(): bool
    {
        return $this->iban !== null || $this->account_number !== null;
    }

    public function maskedIban(): string
    {
        $iban = $this->iban;

        return $iban !== null && strlen($iban) >= 8
            ? substr($iban, 0, 2).'••••••••••••••••••'.substr($iban, -4)
            : '—';
    }

    public function maskedAccountNumber(): string
    {
        $number = $this->account_number;

        return $number !== null && strlen($number) >= 5
            ? '••••'.substr($number, -4)
            : '—';
    }

    protected static function booted(): void
    {
        // قبل از هر نوشتن، نه فقط هنگام درج
        static::saving(function (self $guardian) {
            $guardian->bank_name = $guardian->bank_name !== null && trim($guardian->bank_name) !== ''
                ? trim($guardian->bank_name)
                : null;
            $guardian->account_number = self::normalizeAccountNumber($guardian->account_number);
            $guardian->iban = self::normalizeIban($guardian->iban);

            if ($guardian->account_number !== null && ! self::isValidAccountNumber($guardian->account_number)) {
                throw ValidationException::withMessages([
                    'account_number' => 'شمارهٔ حساب باید ۸ تا ۲۴ رقم باشد.',
                ]);
            }

            if ($guardian->iban !== null && ! self::isValidIban($guardian->iban)) {
                throw ValidationException::withMessages([
                    'iban' => 'شبای ایران معتبر نیست (باید IR و ۲۴ رقم و کنترل mod-97 درست باشد).',
                ]);
            }

            if (! $guardian->is_primary) {
                return;
            }

            $duplicate = static::query()
                ->where('student_id', $guardian->student_id)
                ->where('is_primary', true)
                ->when($guardian->exists, fn ($query) => $query->whereKeyNot($guardian->getKey()))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'is_primary' => 'این دانش‌آموز از قبل سرپرست اصلی دارد.',
                ]);
            }
        });
    }
}
