<?php

namespace App\Enums;

/** درگاه پیامک/واتساپ (شماره 72). */
enum MessagingProvider: string
{
    case None = 'none';
    case Kavenegar = 'kavenegar';
    case Ghasedak = 'ghasedak';
    case Webhook = 'webhook';

    public function label(): string
    {
        return match ($this) {
            self::None => 'غیرفعال',
            self::Kavenegar => 'کاونگار',
            self::Ghasedak => 'غصه‌داد',
            self::Webhook => 'درگاه وب‌هوک',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $provider) => ['id' => $provider->value, 'name' => $provider->label()], self::cases());
    }
}
