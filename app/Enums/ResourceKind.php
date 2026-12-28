<?php

namespace App\Enums;

/** نوع منبع آموزشی دوره (شماره 69). */
enum ResourceKind: string
{
    case Book = 'book';
    case Handout = 'handout';
    case Link = 'link';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Book => 'کتاب',
            self::Handout => 'جزوه',
            self::Link => 'پیوند',
            self::Other => 'سایر',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Book => 'badge-primary',
            self::Handout => 'badge-info',
            self::Link => 'badge-success',
            self::Other => 'badge-ghost',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $kind) => ['id' => $kind->value, 'name' => $kind->label()], self::cases());
    }
}
