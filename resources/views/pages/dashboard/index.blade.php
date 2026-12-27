<div>
    <h1 class="text-2xl font-bold mb-4">داشبورد</h1>

    <div class="grid gap-4 md:grid-cols-3">
        <div class="card bg-base-100 shadow">
            <div class="card-body">
                <p class="text-sm opacity-70">خوش آمدید</p>
                <p class="text-xl font-bold">{{ auth()->user()->display_name }}</p>
                <span class="badge badge-primary mt-2">{{ auth()->user()->role_label }}</span>
            </div>
        </div>

        @foreach ($counts as $label => $value)
            <div class="card bg-base-100 shadow">
                <div class="card-body">
                    <p class="text-sm opacity-70">{{ $label }}</p>
                    <p class="text-3xl font-bold">{{ to_persian_digits($value) }}</p>
                </div>
            </div>
        @endforeach
    </div>

    {{-- کارت‌های شاخص: هر کدام فقط برای نقشی که اجازهٔ دیدن همان بخش را دارد --}}
    @if ($cards !== [])
        <div class="grid gap-4 grid-cols-2 md:grid-cols-3 lg:grid-cols-5 mt-4">
            @foreach ($cards as $card)
                <div class="card bg-base-100 shadow">
                    <div class="card-body">
                        <p class="text-sm opacity-70">{{ $card['label'] }}</p>

                        <p class="text-2xl font-bold">
                            @if (! empty($card['money']))
                                {{ to_persian_digits(number_format($card['value'])) }}
                                <span class="text-sm font-normal opacity-70">تومان</span>
                            @elseif (! empty($card['percent']))
                                @if ($card['value'] === null)
                                    <span class="opacity-60">—</span>
                                @else
                                    {{ to_persian_digits(number_format($card['value'], 1)) }}
                                    <span class="text-sm font-normal opacity-70">درصد</span>
                                @endif
                            @else
                                {{ to_persian_digits($card['value']) }}
                            @endif
                        </p>

                        @if (! empty($card['hint']))
                            <p class="text-xs opacity-60">{{ $card['hint'] }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- نمودارها با Chart.js از CDN رندر می‌شوند؛ داده از سرور و از همان
         سرویس‌های DashboardReport/ProfitAndLoss می‌آید و در JSON پایین صفحه
         به اسکریپت می‌رسد. هر نمودار فقط برای نقشی که بخشِ آن را می‌بیند
         ساخته می‌شود --}}
    @if ($charts !== [])
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" defer></script>

        <div class="grid gap-4 md:grid-cols-3 mt-4">
            @foreach ($charts as $chart)
                <div class="card bg-base-100 shadow">
                    <div class="card-body">
                        <h2 class="card-title text-base">{{ $chart['title'] }}</h2>

                        <div class="h-56">
                            <canvas id="{{ $chart['id'] }}" role="img" aria-label="{{ $chart['title'] }}"></canvas>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Chart === 'undefined') {
                    return;
                }

                const charts = @json($charts);

                charts.forEach(function (cfg) {
                    const canvas = document.getElementById(cfg.id);

                    if (!canvas) {
                        return;
                    }

                    new Chart(canvas, {
                        type: cfg.type,
                        data: { labels: cfg.labels, datasets: cfg.datasets },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { position: 'bottom' } },
                            scales: { y: { beginAtZero: true } },
                        },
                    });
                });
            });
        </script>
    @endif

    {{-- کارهای امروز --}}
    @if ($canSchedule || $canFinance || $canAttendance)
        <div class="card bg-base-100 shadow mt-4">
            <div class="card-body">
                <h2 class="card-title text-base">کارهای امروز</h2>

                <div class="grid gap-4 md:grid-cols-3">
                    @if ($canSchedule)
                        <div>
                            <p class="text-sm font-semibold mb-2">
                                کلاس‌های امروز ({{ to_persian_digits($todayClasses->count()) }})
                            </p>

                            <ul class="text-sm">
                                @forelse ($todayClasses as $occurrence)
                                    <li class="flex items-center justify-between gap-2 border-b border-base-200 py-1">
                                        <span class="truncate">{{ $occurrence->title() }}</span>
                                        <span class="text-xs opacity-70 whitespace-nowrap">{{ $occurrence->timeLabel() }}</span>
                                    </li>
                                @empty
                                    <li class="py-1 opacity-60">امروز کلاسی نداریم.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif

                    @if ($canFinance)
                        <div>
                            <p class="text-sm font-semibold mb-2">
                                قسط‌های سررسیدشده ({{ to_persian_digits($dueInstallments->count()) }})
                            </p>

                            <ul class="text-sm">
                                @forelse ($dueInstallments as $installment)
                                    <li class="flex items-center justify-between gap-2 border-b border-base-200 py-1">
                                        <span class="truncate">{{ $installment->invoice->student->full_name }}</span>
                                        <span class="text-xs opacity-70 whitespace-nowrap">{{ $installment->dueAtJalali() }}</span>
                                        <span class="whitespace-nowrap">{{ $installment->amountLabel() }}</span>
                                    </li>
                                @empty
                                    <li class="py-1 opacity-60">قسط سررسیدشده‌ای نداریم.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif

                    @if ($canAttendance)
                        <div>
                            <p class="text-sm font-semibold mb-2">
                                غیبت‌های جدید ({{ to_persian_digits($newAbsences->count()) }})
                            </p>

                            <ul class="text-sm">
                                @forelse ($newAbsences as $absence)
                                    <li class="flex items-center justify-between gap-2 border-b border-base-200 py-1">
                                        <span class="truncate">{{ $absence->student->full_name }}</span>
                                        <span class="text-xs opacity-70 truncate">{{ $absence->classSession->course?->title ?? '—' }}</span>
                                    </li>
                                @empty
                                    <li class="py-1 opacity-60">غیبت تازه‌ای ثبت نشده.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($pending !== [])
        <div class="card bg-base-100 shadow mt-4">
            <div class="card-body">
                <h2 class="card-title text-base">در دست ساخت</h2>
                <p class="text-sm opacity-70">
                    این بخش‌ها در نقشه راه هستند و به‌زودی فعال می‌شوند.
                </p>

                <div class="flex flex-wrap gap-2 mt-2">
                    @foreach ($pending as $section)
                        <span class="badge badge-ghost">
                            {{ $section->icon() }} {{ $section->label() }}
                        </span>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
