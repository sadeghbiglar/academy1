<?php

namespace App\Enums;

enum ReminderChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'پیامک',
            self::WhatsApp => 'واتساپ',
        };
    }
}
