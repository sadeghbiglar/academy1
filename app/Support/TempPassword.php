<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * صدور رمز موقت هنگام ساخت کاربر یا بازنشانی رمز او (شماره 77).
 *
 * رمز موقت فقط یک بار به مدیر نشان داده می‌شود؛ نه در جدولی جدا ذخیره
 * می‌شود نه در لاگ و نه در ایمیلِ متنی. در دیتابیس فقط hash آن می‌ماند و
 * پرچم must_change_password کاربر را پیش از هر کاری به صفحهٔ تغییر رمز
 * می‌فرستد.
 */
class TempPassword
{
    /** رمز ۱۰ کاراکتری شامل حرف و عدد، بدون نماد تا تایپش آسان باشد. */
    public static function generate(int $length = 10): string
    {
        return Str::password($length, true, true, false);
    }

    /**
     * کاربر جدید می‌سازد؛ اگر رمز خالی گذاشته شود رمز موقت صادر می‌کند.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: User, 1: string, 2: bool} کاربر، رمز صریح، موقت‌بودن
     */
    public static function createUser(array $data): array
    {
        $plain = trim((string) ($data['password'] ?? ''));
        $isTemporary = $plain === '';

        if ($isTemporary) {
            $plain = self::generate();
        }

        unset($data['password']);

        $user = User::create(array_merge($data, [
            'password' => $plain,
        ]));

        if ($isTemporary) {
            // ستون fillable نیست: پرچم را فقط همین مسیر می‌تواند روشن کند
            $user->forceFill(['must_change_password' => true])->save();
        }

        return [$user, $plain, $isTemporary];
    }

    /** بازنشانی رمز یک حساب موجود با رمز موقت تازه. */
    public static function reset(User $user): string
    {
        $plain = self::generate();

        $user->forceFill([
            'password' => $plain,
            'must_change_password' => true,
        ])->save();

        return $plain;
    }
}
