<?php

namespace App\Services;

use App\Contracts\MessagingSender;
use App\Enums\MessagingMode;
use App\Enums\MessagingProvider;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * درگاه پیامک/واتساپ (شماره 72).
 *
 * حالت پیش‌فرض «آزمایشی» است: پیام فقط در لاگ ثبت می‌شود تا بدون کلید و بدون
 * هزینهٔ بیرونی بتوان وضعیت اتصال و ارسال آزمایشی را سنجید. با انتخاب حالت
 * «واقعی» و کلید API، درخواست به سرویس انتخاب‌شده فرستاده می‌شود؛ خطای شبکه
 * یا پاسخ ناموفق به‌جای استثنای خام، پیام فارسیِ خوانا برمی‌گرداند.
 *
 * کلید API هرگز در لاگ و هرگز در پاسخ Models/Setting به نقش‌های دیگر فاش
 * نمی‌شود؛ دسترسی به صفحهٔ تنظیمات خود مسیر `role:admin` است.
 */
class MessagingGateway implements MessagingSender
{
    /** وضعیت فعلی اتصال، مناسب نمایش در صفحهٔ تنظیمات. */
    public function status(): array
    {
        $provider = Setting::messagingProvider();
        $mode = Setting::messagingMode();
        $key = Setting::messagingApiKey();

        $configured = $provider !== MessagingProvider::None && $key !== null;

        if (! $configured) {
            $label = 'تنظیم نشده';
            $color = 'badge-ghost';
        } elseif ($mode === MessagingMode::Log) {
            $label = 'آمادهٔ آزمایش (ارسال واقعی خاموش)';
            $color = 'badge-warning';
        } else {
            $label = 'فعال (ارسال واقعی)';
            $color = 'badge-success';
        }

        return [
            'provider' => $provider->label(),
            'mode' => $mode->label(),
            'has_key' => $key !== null,
            'masked_key' => Setting::maskedMessagingApiKey(),
            'sender' => Setting::messagingSender(),
            'sms_enabled' => Setting::smsEnabled(),
            'whatsapp_enabled' => Setting::whatsappEnabled(),
            'configured' => $configured,
            'status_label' => $label,
            'status_color' => $color,
            'last_test_at' => Setting::get(Setting::MESSAGING_LAST_TEST_AT),
            'last_test_result' => Setting::get(Setting::MESSAGING_LAST_TEST_RESULT),
        ];
    }

    /**
     * ارسال یک پیام.
     *
     * @return array{sent: bool, message: string}
     */
    public function send(string $to, string $message, string $channel = 'sms'): array
    {
        $to = trim(to_english_digits($to));

        if (! preg_match('/^(\+98|0)?9\d{9}$/', $to)) {
            return ['sent' => false, 'message' => 'شمارهٔ موبایل معتبر نیست؛ مثل ۰۹۱۲۳۴۵۶۷۸۹.'];
        }

        if ($channel === 'whatsapp' && ! Setting::whatsappEnabled()) {
            return ['sent' => false, 'message' => 'ارسال واتساپ فعال نیست.'];
        }

        if ($channel === 'sms' && ! Setting::smsEnabled()) {
            return ['sent' => false, 'message' => 'ارسال پیامک فعال نیست.'];
        }

        $provider = Setting::messagingProvider();
        $mode = Setting::messagingMode();
        $key = Setting::messagingApiKey();

        if ($provider === MessagingProvider::None) {
            return ['sent' => false, 'message' => 'درگاه پیامک انتخاب نشده است.'];
        }

        if ($mode === MessagingMode::Http && $key === null) {
            return ['sent' => false, 'message' => 'کلید API تنظیم نشده است؛ برای ارسال واقعی ابتدا کلید را وارد کنید.'];
        }

        if ($provider === MessagingProvider::Webhook && $mode === MessagingMode::Http && Setting::messagingWebhookUrl() === null) {
            return ['sent' => false, 'message' => 'نشانی وب‌هوک تنظیم نشده است.'];
        }

        Log::info('academy.messaging.outbound', [
            'provider' => $provider->value,
            'mode' => $mode->value,
            'channel' => $channel,
            'to' => $to,
            'sender' => Setting::messagingSender(),
            'message' => $message,
            'has_api_key' => $key !== null,
        ]);

        if ($mode === MessagingMode::Log) {
            return ['sent' => true, 'message' => 'پیام در گزارش ثبت شد (حالت آزمایشی؛ ارسال واقعی خاموش است).'];
        }

        return $this->dispatchHttp($provider, $key, $to, $message, $channel);
    }

    /** ارسال آزمایشی + ثبت نتیجه و تاریخ در settings. */
    public function sendTest(string $to, string $channel = 'sms', ?string $text = null): array
    {
        $text ??= 'پیام آزمایشی '.Setting::academyName().' — سامانهٔ مدیریت آموزشگاه.';

        $result = $this->send($to, $text, $channel);

        Setting::put(Setting::MESSAGING_LAST_TEST_AT, today()->toDateString(), 'messaging');
        Setting::put(Setting::MESSAGING_LAST_TEST_RESULT, $result['message'], 'messaging');

        return $result;
    }

    /** @return array{sent: bool, message: string} */
    private function dispatchHttp(MessagingProvider $provider, ?string $key, string $to, string $message, string $channel): array
    {
        $sender = Setting::messagingSender();

        try {
            $response = match ($provider) {
                MessagingProvider::Kavenegar => Http::timeout(8)->get(
                    'https://api.kavenegar.com/v1/'.$key.'/sms/send.json',
                    ['receptor' => $to, 'sender' => $sender, 'message' => $message],
                ),
                MessagingProvider::Ghasedak => Http::timeout(8)->asForm()
                    ->withHeader('apikey', (string) $key)
                    ->post('https://api.ghasedak.me/v2/message/send/simple', [
                        'receptor' => $to,
                        'sender' => $sender,
                        'message' => $message,
                    ]),
                MessagingProvider::Webhook => Http::timeout(8)
                    ->withToken((string) $key)
                    ->post((string) Setting::messagingWebhookUrl(), [
                        'to' => $to,
                        'message' => $message,
                        'channel' => $channel,
                        'sender' => $sender,
                    ]),
                MessagingProvider::None => null,
            };

            if ($response === null || $response->failed()) {
                return [
                    'sent' => false,
                    'message' => 'درگاه پاسخ ناموفق داد'.($response === null ? '.' : ' (کد '.$response->status().').'),
                ];
            }

            return ['sent' => true, 'message' => 'پیام با موفقیت به درگاه ارسال شد.'];
        } catch (Throwable $exception) {
            return ['sent' => false, 'message' => 'خطا در ارتباط با درگاه: '.$exception->getMessage()];
        }
    }
}
