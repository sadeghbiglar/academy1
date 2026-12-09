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

    {{-- نمودارها: میله‌های CSS‌اند، نه کتابخانهٔ جاوااسکریپت — داده از سرور
         می‌آید و همین‌جا رندر می‌شود، پس بدون اسکریپتِ جانبی هم کار می‌کند --}}
    @if ($enrollments || $income || $week)
        <div class="grid gap-4 md:grid-cols-3 mt-4">
            @if ($enrollments)
                <div class="card bg-base-100 shadow">
                    <div class="card-body">
                        <h2 class="card-title text-base">روند ثبت‌نام</h2>
                        <p class="text-xs opacity-60">
                            {{ $enrollments->first()['label'] }} تا {{ $enrollments->last()['label'] }}
                        </p>

                        <div class="flex items-end gap-1 h-32 border-b border-base-300">
                            @foreach ($enrollments as $bar)
                                <div class="flex-1 bg-primary rounded-t"
                                     style="height: {{ $bar['percent'] }}%"
                                     title="{{ $bar['label'] }} {{ to_persian_digits($bar['value']) }}"></div>
                            @endforeach
                        </div>

                        <div class="flex gap-1 text-xs opacity-70 mt-1">
                            @foreach ($enrollments as $bar)
                                <div class="flex-1 text-center">{{ to_persian_digits($bar['month']) }}</div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if ($income)
                <div class="card bg-base-100 shadow">
                    <div class="card-body">
                        <h2 class="card-title text-base">درآمد شش ماه</h2>
                        <p class="text-xs opacity-60">
                            {{ $income->first()['label'] }} تا {{ $income->last()['label'] }}
                        </p>

                        <div class="flex items-end gap-1 h-32 border-b border-base-300">
                            @foreach ($income as $bar)
                                <div class="flex-1 bg-secondary rounded-t"
                                     style="height: {{ $bar['percent'] }}%"
                                     title="{{ $bar['label'] }}: {{ to_persian_digits(number_format($bar['value'])) }} تومان"></div>
                            @endforeach
                        </div>

                        <div class="flex gap-1 text-xs opacity-70 mt-1">
                            @foreach ($income as $bar)
                                <div class="flex-1 text-center">{{ to_persian_digits($bar['month']) }}</div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if ($week)
                <div class="card bg-base-100 shadow">
                    <div class="card-body">
                        <h2 class="card-title text-base">حضور هفته</h2>
                        <p class="text-xs opacity-60">سبز حاضر، قرمز غایب؛ تأخیر حاضر حساب می‌شود</p>

                        <div class="flex items-end gap-1 h-32 border-b border-base-300">
                            @foreach ($week as $day)
                                <div class="flex-1 flex flex-col justify-end h-full"
                                     title="{{ $day['label'] }}: {{ to_persian_digits($day['present']) }} حاضر، {{ to_persian_digits($day['absent']) }} غایب">
                                    @if ($day['total'] > 0)
                                        <div class="bg-error rounded-t"
                                             style="height: {{ (int) round($day['percent'] * (100 - $day['presentPercent']) / 100) }}%"></div>
                                        <div class="bg-success"
                                             style="height: {{ (int) round($day['percent'] * $day['presentPercent'] / 100) }}%"></div>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        <div class="flex gap-1 text-xs opacity-70 mt-1">
                            @foreach ($week as $day)
                                <div class="flex-1 text-center" title="{{ $day['label'] }}">{{ $day['short'] }}</div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>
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
