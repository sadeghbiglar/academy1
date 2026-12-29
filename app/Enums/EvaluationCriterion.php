<?php

namespace App\Enums;

/** پنج معیار ارزیابی عملکرد استاد (شماره 68)؛ نمرهٔ هر کدام ۱ تا ۵ است. */
enum EvaluationCriterion: string
{
    case Teaching = 'teaching';
    case Method = 'method';
    case Discipline = 'discipline';
    case Communication = 'communication';
    case Collaboration = 'collaboration';

    public function label(): string
    {
        return match ($this) {
            self::Teaching => 'تسلط علمی و تدریس',
            self::Method => 'روش تدریس و انتقال مطلب',
            self::Discipline => 'نظم و وقت‌شناسی',
            self::Communication => 'ارتباط با دانش‌آموزان',
            self::Collaboration => 'همکاری و مسئولیت‌پذیری',
        };
    }

    public static function options(): array
    {
        return array_map(fn (self $criterion) => ['id' => $criterion->value, 'name' => $criterion->label()], self::cases());
    }

    /** گزینه‌های نمره ۱ تا ۵ برای فرم. */
    public static function scoreOptions(): array
    {
        return array_map(
            fn (int $score) => ['id' => (string) $score, 'name' => to_persian_digits($score).' — '.self::scoreLabel($score)],
            range(1, 5),
        );
    }

    public static function scoreLabel(int $score): string
    {
        return match ($score) {
            5 => 'عالی',
            4 => 'خوب',
            3 => 'متوسط',
            2 => 'ضعیف',
            1 => 'بسیار ضعیف',
            default => '—',
        };
    }
}
