<?php

use App\Services\ReportCharts;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * نمودارهای درآمد و هزینه در بازه‌های شمسی (شماره 97).
 *
 * همهٔ نمودارها با Chart.js از CDN رندر می‌شوند؛ محور تاریخ شمسی است.
 * رابطه دسترسی: admin, finance, staff.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    public string $range = 'day';

    #[Computed]
    public function series()
    {
        return app(ReportCharts::class)->forRange($this->range);
    }
}
?>

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <a href="{{ route('reports.balances') }}" class="text-xs opacity-60 hover:opacity-100">→ بازگشت به گزارش‌های مالی</a>
            <h1 class="text-2xl font-bold mt-1">نمودارهای درآمد و هزینه</h1>
            <p class="text-xs opacity-60 mt-1">بازهٔ شمسی؛ محور تاریخ شمسی؛ دو خط درآمد و هزینه</p>
        </div>
        <x-select label="بازه" wire:model="range"
                  :options="[['id' => 'day', 'name' => 'روز'], ['id' => 'week', 'name' => 'هفته'], ['id' => 'month', 'name' => 'ماه'], ['id' => 'year', 'name' => 'سال']]"
                  option-value="id" option-label="name" />
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">درآمد</h2>
                <div class="h-56">
                    <canvas id="income-{{ $this->range }}" role="img" aria-label="درآمد {{ $this->range }}"></canvas>
                </div>
            </div>
        </div>
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <h2 class="card-title text-base">هزینه</h2>
                <div class="h-56">
                    <canvas id="expense-{{ $this->range }}" role="img" aria-label="هزینه {{ $this->range }}"></canvas>
                </div>
            </div>
        </div>
    </div>

    @php
        $series = $this->series;
        $hasData = count($series['labels']) > 0;
    @endphp

    @if ($hasData)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" defer></script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Chart === 'undefined') {
                    return;
                }

                const cfg = @json($series);

                ['income', 'expense'].forEach(function (name) {
                    const canvas = document.getElementById(name.'-'.cfg.unit);

                    if (!canvas) {
                        return;
                    }

                    new Chart(canvas, {
                        type: 'bar',
                        data: {
                            labels: cfg.labels,
                            datasets: [{
                                label: name === 'income' ? 'درآمد' : 'هزینه',
                                data: name === 'income' ? cfg.income : cfg.expense,
                                backgroundColor: name === 'income' ? '#3b82f6' : '#ef4444',
                                borderWidth: 1,
                            }],
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: { y: { beginAtZero: true } },
                        },
                    });
                });
            });
        </script>
    @endif
</div>
