<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicTerm>
 */
class AcademicTermFactory extends Factory
{
    protected $model = AcademicTerm::class;

    public function definition(): array
    {
        // هر ترم بازهٔ ۶۰ روزه‌ای دارد که از بازهٔ ترمِ قبلی جلو نمی‌زند؛
        // قاعدهٔ مدل هم‌پوشانی را رد می‌کند و فابریک باید همیشه سالم بسازد.
        $slot = fake()->unique()->numberBetween(1, 400);

        $starts = today()->subYears(2)->addDays($slot * 70);

        return [
            'name' => 'ترم '.$slot.' '.$starts->year,
            'starts_on' => $starts->toDateString(),
            'ends_on' => $starts->addDays(59)->toDateString(),
            'is_current' => false,
        ];
    }

    public function current(): static
    {
        return $this->state(fn () => ['is_current' => true]);
    }

    /** ترمی که امروز داخل بازهٔ آن است — برای تست‌های وضعیت. */
    public function running(): static
    {
        return $this->state(fn () => [
            'starts_on' => today()->subDays(10)->toDateString(),
            'ends_on' => today()->addDays(20)->toDateString(),
        ]);
    }
}
