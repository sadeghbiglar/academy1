<?php

namespace Database\Factories;

use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    protected $model = Holiday::class;

    public function definition(): array
    {
        // یک روزِ یکتا؛ unique بودنِ تاریخ در دیتابیس است و فابریک نباید
        // به آن بخورد
        $day = today()->addDays(fake()->unique()->numberBetween(-400, 400));

        return [
            'name' => 'تعطیل رسمی '.$day->format('md'),
            'observed_on' => $day->toDateString(),
        ];
    }

    /** تعطیلی درون بازهٔ داده‌شده — برای تست تقویم. */
    public function between(string $from, string $to): static
    {
        return $this->state(function () use ($from, $to): array {
            $start = Carbon::parse($from);
            $span = max(0, (int) $start->diffInDays(Carbon::parse($to)));

            return [
                'observed_on' => $start->addDays(random_int(0, $span))->toDateString(),
            ];
        });
    }
}
