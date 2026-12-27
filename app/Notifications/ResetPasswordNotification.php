<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ایمیل بازنشانی رمز عبور (شماره 82).
 *
 * لینک یک‌بارمصرف با توکن منقضی‌شونده (پیش‌فرض ۶۰ دقیقه در config/auth.php)
 * است و متن فارسی دارد. ایمیل‌رسان فعلی `log` است؛ وقتی سرویس ایمیل وصل شد
 * همین نوتیفیکیشن بدون تغییر ارسال می‌شود.
 */
class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('بازنشانی رمز عبور سامانهٔ آموزشگاه')
            ->greeting('سلام '.($notifiable->full_name ?: $notifiable->name))
            ->line('برای حساب شما درخواست بازنشانی رمز عبور ثبت شده است.')
            ->action('تعیین رمز عبور تازه', $url)
            ->line('این لینک تا '.to_persian_digits($minutes).' دقیقه اعتبار دارد و فقط یک بار کار می‌کند.')
            ->line('اگر این درخواست از طرف شما نبوده، این ایمیل را نادیده بگیرید؛ رمز فعلی شما تغییر نمی‌کند.');
    }
}
