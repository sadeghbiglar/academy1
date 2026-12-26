<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * تعطیل رسمی یک روز.
 *
 * روز یکتاست (unique) چون نامِ تعطیل توضیحی بیش نیست؛ تاریخ میلادی ذخیره
 * می‌شود و نمایش شمسی است (R1).
 */
class Holiday extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'observed_on',
    ];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
        ];
    }

    /**
     * تعطیلات داخل یک بازهٔ میلادی، به‌صورت تاریخ => نام.
     *
     * تقویم با یک کوئری همهٔ تعطیلات ماه را می‌گیرد؛ تک‌تک روزها را
     * جستجو کردن برای هر خانهٔ شبکه کارِ اضافه است.
     *
     * @return array<string, string>
     */
    public static function mapBetween(string $from, string $to): array
    {
        return static::query()
            ->whereBetween('observed_on', [$from, $to])
            ->get()
            ->keyBy(fn (self $holiday) => $holiday->observed_on->toDateString())
            ->map(fn (self $holiday) => $holiday->name)
            ->all();
    }

    public function scopeBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('observed_on', [$from, $to]);
    }

    /** تاریخ شمسی با ارقام فارسی، برای لیست تنظیمات. */
    public function jalaliLabel(): string
    {
        return to_persian_digits(jalali_date($this->observed_on));
    }
}
