<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * تاریخ شمسی معتبر (شماره 81).
 *
 * فقط سال‌های ۱۳۰۰ تا ۱۴۹۹ را می‌پذیرد تا تاریخ میلادی (مثل 2026-10-04) که
 * پس از تبدیل خط تیره به اسلش «معتبر» به نظر می‌رسد رد شود.
 */
class ValidJalaliDate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $normalized = normalize_jalali_input((string) $value);

        if (! preg_match('#^(1[34]\d{2})/(\d{1,2})/(\d{1,2})$#', $normalized)
            || ! is_valid_jalali_date($normalized)) {
            $fail('تاریخ باید شمسی معتبر باشد؛ مثل ۱۴۰۵/۰۷/۰۱.');
        }
    }
}
