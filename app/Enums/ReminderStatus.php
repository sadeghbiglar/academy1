<?php

namespace App\Enums;

enum ReminderStatus: string
{
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'ارسال شد',
            self::Failed => 'ناموفق',
            self::Skipped => 'ردشده (بدون شماره)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Sent => 'badge-success',
            self::Failed => 'badge-error',
            self::Skipped => 'badge-warning',
        };
    }
}
