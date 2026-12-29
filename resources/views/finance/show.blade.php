@extends('layouts.academy')

@section('title', 'فاکتور '.$invoice->number)

<div>
    <div class="flex items-center gap-2 mb-4">
        <a href="{{ route('finance.index') }}" class="btn btn-sm btn-ghost">بازگشت به فاکتورها</a>
        <span class="text-sm opacity-60">{{ $invoice->number }}</span>
        <a href="{{ route('finance.invoice.pdf', $invoice) }}" class="btn btn-sm btn-primary">دانلود PDF</a>
        <a href="{{ route('finance.invoice.print', $invoice) }}" class="btn btn-sm" target="_blank">
            فاکتور چاپی
        </a>
    </div>

    @if (session('success'))
        <div class="alert alert-success mb-4">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error mb-4">{{ session('error') }}</div>
    @endif

    <div class="grid lg:grid-cols-3 gap-4">
        <div class="lg:col-span-2 space-y-4">
            <div class="bg-base-100 rounded-box shadow p-4">
                <div class="flex flex-wrap justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-bold">{{ $invoice->student?->full_name }}</h2>
                        <p class="text-sm opacity-70">
                            {{ $invoice->course?->title ?? 'بدون دوره' }}
                        </p>
                    </div>
                    <span class="badge {{ $invoice->status->color() }}">{{ $invoice->statusLabel() }}</span>
                </div>

                <div class="divider"></div>

                <dl class="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm">
                    <div>
                        <dt class="opacity-60">مبلغ</dt>
                        <dd class="font-medium">{{ $invoice->amountLabel() }}</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">تخفیف</dt>
                        <dd class="font-medium">
                            {{ $invoice->discountLabel() ? to_persian_digits(number_format($invoice->discount_amount)) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="opacity-60">قابل پرداخت</dt>
                        <dd class="font-medium">{{ to_persian_digits(number_format($invoice->payable)) }} تومان</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">پرداخت‌شده</dt>
                        <dd class="font-medium">{{ to_persian_digits(number_format($invoice->paidAmount())) }} تومان</dd>
                    </div>
                    <div>
                        <dt class="opacity-60">مانده</dt>
                        <dd class="font-medium {{ $invoice->remaining() > 0 ? 'text-error' : '' }}">
                            {{ $invoice->payableLabel() }}
                        </dd>
                    </div>
                    <div>
                        <dt class="opacity-60">موعد</dt>
                        <dd class="font-medium">{{ $invoice->dueAtJalali() ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($invoice->overdueAmount() > 0)
                    <div class="alert alert-warning mt-4">
                        معوق: {{ to_persian_digits(number_format($invoice->overdueAmount())) }} تومان
                    </div>
                @endif
            </div>

            <div class="bg-base-100 rounded-box shadow p-4">
                <h3 class="font-bold mb-3">سوابق پرداخت</h3>
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>مبلغ</th>
                            <th>روش</th>
                            <th>تاریخ</th>
                            <th>پیگیری</th>
                            <th>ثبت‌کننده</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($invoice->payments->sortByDesc('paid_at') as $payment)
                            <tr class="{{ $payment->isReversal() ? 'opacity-60' : '' }}">
                                <td class="{{ $payment->isReversal() ? 'line-through' : '' }}">
                                    {{ $payment->amountLabel() }}
                                </td>
                                <td>{{ $payment->methodLabel() }}</td>
                                <td>{{ $payment->paidAtJalali() }}</td>
                                <td>{{ $payment->reference ?? '—' }}</td>
                                <td>{{ $payment->user?->display_name ?? '—' }}</td>
                                <td>
                                    @if (! $payment->isReversal())
                                        <a href="{{ route('finance.receipt.print', $payment) }}"
                                           class="btn btn-xs btn-ghost" target="_blank">رسید</a>
                                    @else
                                        <span class="badge badge-ghost badge-xs">برگشت</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center opacity-60 py-4">پرداختی ثبت نشده است.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($invoice->hasInstallmentPlan())
                <div class="bg-base-100 rounded-box shadow p-4">
                    <h3 class="font-bold mb-3">برنامهٔ اقساط</h3>
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>قسط</th>
                                <th>مبلغ</th>
                                <th>سررسید</th>
                                <th>وضعیت</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoice->installments()->orderBy('sequence')->get() as $installment)
                                <tr>
                                    <td>{{ to_persian_digits($installment->sequence) }}</td>
                                    <td>{{ $installment->amountLabel() }}</td>
                                    <td>{{ $installment->dueAtJalali() }}</td>
                                    <td>
                                        @if ($installment->isOverdue())
                                            <span class="badge badge-error badge-sm">معوق</span>
                                        @elseif ($installment->isDue())
                                            <span class="badge badge-warning badge-sm">سررسید امروز</span>
                                        @else
                                            <span class="badge badge-ghost badge-sm">در انتظار</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            {{-- تاریخچهٔ تغییرات: چه کسی، چه چیزی را، از چه مقداری به چه
                 مقداری عوض کرده — و با چه IP (issue 62) --}}
            @include('partials.activity-log', ['logs' => $logs])
        </div>

        <div class="space-y-4">
            @if ($invoice->status->acceptsPayment())
                {{-- فرمِ پرداخت یک کامپوننت Livewire است: تنها راه ورود تاریخ
                     JalaliDatePicker است (R2) و این فرم تنها جایی بود که هنوز
                     `<input type="date">` میلادی داشت. خودِ صفحه Blade است،
                     پس رندرِ بقیهٔ فاکتور بعد از ثبت با redirect تازه می‌شود. --}}
                <livewire:payment-form :invoice="$invoice" />
            @else
                <div class="alert alert-info">
                    این فاکتور در وضعیت «{{ $invoice->statusLabel() }}» پرداخت نمی‌پذیرد.
                </div>
            @endif

            @if ($invoice->status->countsAsReceivable() && $invoice->remaining() > 0)
                <div class="bg-base-100 rounded-box shadow p-4 space-y-2">
                    <h3 class="font-bold text-sm">یادآوری بدهی به سرپرست</h3>
                    <p class="text-xs opacity-60">
                        پیام به موبایل سرپرست اصلی ارسال می‌شود؛ وضعیت درگاه از تنظیمات پیامک خوانده می‌شود.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Enums\ReminderChannel::cases() as $channel)
                            <form method="POST" action="{{ route('finance.debt-reminders.store', $invoice) }}">
                                @csrf
                                <input type="hidden" name="channel" value="{{ $channel->value }}" />
                                <button type="submit" class="btn btn-xs btn-outline">{{ 'ارسال '.$channel->label() }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif

            @php($reminders = $invoice->reminders()->with('sentBy')->get())
            @if ($reminders->isNotEmpty())
                <div class="bg-base-100 rounded-box shadow p-4 space-y-2">
                    <h3 class="font-bold text-sm">تاریخچهٔ یادآوری‌ها</h3>
                    @foreach ($reminders as $reminder)
                        <div class="text-xs border-b border-base-200 last:border-0 pb-2" wire:key="reminder-{{ $reminder->id }}">
                            <span class="badge badge-sm {{ $reminder->status?->color() }}">{{ $reminder->status?->label() }}</span>
                            <span>{{ $reminder->channel?->label() }}</span>
                            <span class="opacity-60">· {{ to_persian_digits($reminder->sentAtJalali() ?? '') }} · {{ $reminder->maskedRecipient() }}</span>
                            @if ($reminder->sentBy)
                                <span class="opacity-60">· {{ $reminder->sentBy->full_name ?? $reminder->sentBy->name }}</span>
                            @endif
                            @if ($reminder->error)
                                <p class="text-error mt-1">{{ $reminder->error }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
