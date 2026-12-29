<?php

namespace App\Contracts;

/**
 * قرارداد درگاه پیام‌رسانی (شماره 71).
 *
 * یادآوری بدهی به MessagingGateway وابسته نیست، به این interface وابسته است
 * تا تست‌ها بدون تماس بیرونی و بدون شمارهٔ واقعی، درگاه را mock کنند.
 */
interface MessagingSender
{
    /** @return array{sent: bool, message: string} */
    public function send(string $to, string $message, string $channel = 'sms'): array;
}
