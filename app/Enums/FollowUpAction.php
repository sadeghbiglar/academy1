<?php

namespace App\Enums;

/** نوع اقدام پیگیری غیبت (شماره 95). */
enum FollowUpAction: string
{
    case Call = 'call';
    case Message = 'message';
    case Meeting = 'meeting';
    case Warning = 'warning';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'تماس تلفنی',
            self::Message => 'پیام به سرپرست',
            self::Meeting => 'جلسه با سرپرست',
            self::Warning => 'اخطار کتبی',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Call => 'badge-info',
            self::Message => 'badge-primary',
            self::Meeting => 'badge-warning',
            self::Warning => 'badge-error',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $action) => ['id' => $action->value, 'name' => $action->label()], self::cases());
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
