<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * قاعدهٔ رمز عبور (شماره 82): حداقل ۸ کاراکتر و ترکیب حرف و رقم.
 *
 * روی رمزهای موقت اعمال نمی‌شود چون خود سامانه تولیدشان می‌کند؛ روی هر رمزی
 * که انسان انتخاب می‌کند (ایجاد/ویرایش کاربر، تغییر رمز، بازنشانی) اعمال است.
 */
class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) < 8) {
            $fail('رمز عبور باید حداقل ۸ کاراکتر باشد.');

            return;
        }

        if (! preg_match('/\p{L}/u', $value) || ! preg_match('/\d/', $value)) {
            $fail('رمز عبور باید ترکیبی از حرف و رقم باشد.');
        }
    }
}
