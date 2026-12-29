<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Support\Carbon;

/**
 * نمودارهای درآمد و هزینه در بازه‌های شمسی (شماره 97).
 *
 * بازه‌ها بر اساس روز/هفته/ماه/سال ساخته می‌شوند و محور نمودار با تاریخ شمسی
 * نمایش داده می‌شود. درآمد = مجموع پرداخت‌ها (paid_at)، هزینه = مجموع
 * هزینه‌ها (spent_at).
 */
class ReportCharts
{
    public function forRange(string $unit): array
    {
        [$from, $to] = $this->rangeFor($unit);
        $keys = $this->keysFor($from, $unit);

        $income = array_fill_keys($keys, 0);
        $expense = array_fill_keys($keys, 0);

        foreach (Payment::query()->whereBetween('paid_at', [$from, $to])->get() as $payment) {
            $key = $this->keyFor($payment->paid_at, $unit);

            if (array_key_exists($key, $income)) {
                $income[$key] += (int) $payment->amount;
            }
        }

        foreach (Expense::query()->whereBetween('spent_at', [$from, $to])->get() as $expenseRow) {
            $key = $this->keyFor($expenseRow->spent_at, $unit);

            if (array_key_exists($key, $income)) {
                $expense[$key] += (int) $expenseRow->amount;
            }
        }

        $labels = array_map(function (string $key) use ($unit) {
            if ($unit === 'month') {
                return jalali_date(Carbon::createFromFormat('Y-m', $key)->startOfDay());
            }

            if ($unit === 'year') {
                return jalali_date(Carbon::createFromFormat('Y', $key)->startOfDay());
            }

            return jalali_date(Carbon::parse($key)->startOfDay());
        }, $keys);

        return [
            'unit' => $unit,
            'labels' => $labels,
            'income' => array_values($income),
            'expense' => array_values($expense),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function rangeFor(string $unit): array
    {
        return match ($unit) {
            'day' => [Carbon::today()->copy()->subDays(13), Carbon::today()],
            'week' => [Carbon::today()->copy()->startOfWeek()->subDays(7 * 7), Carbon::today()],
            'month' => [Carbon::today()->copy()->startOfMonth()->subMonths(5), Carbon::today()],
            'year' => [Carbon::today()->copy()->startOfYear(), Carbon::today()],
            default => [Carbon::today(), Carbon::today()],
        };
    }

    /** کلید گروه‌بندی برای یک تاریخ (Y-m-d برای روز و هفته، Y-m برای ماه، Y برای سال). */
    private function keyFor(Carbon $date, string $unit): string
    {
        return match ($unit) {
            'day' => $date->copy()->startOfDay()->format('Y-m-d'),
            'week' => $date->copy()->startOfWeek()->format('Y-m-d'),
            'month' => $date->copy()->startOfMonth()->format('Y-m'),
            'year' => $date->copy()->startOfYear()->format('Y'),
            default => $date->copy()->startOfDay()->format('Y-m-d'),
        };
    }

    /** کلیدهای بازه به ترتیب. */
    private function keysFor(Carbon $from, string $unit): array
    {
        if ($unit === 'day') {
            return collect(range(0, 13))->map(fn ($i) => $from->copy()->addDays($i)->format('Y-m-d'))->all();
        }

        if ($unit === 'week') {
            return collect(range(0, 7))->map(fn ($i) => $from->copy()->startOfWeek()->addWeeks($i)->format('Y-m-d'))->all();
        }

        if ($unit === 'month') {
            return collect(range(0, 5))->map(fn ($i) => $from->copy()->startOfMonth()->addMonths($i)->format('Y-m'))->all();
        }

        return [$from->copy()->startOfYear()->format('Y')];
    }
}
