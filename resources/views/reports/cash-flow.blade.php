@extends('layouts.academy')

@section('title', 'ترازنامهٔ جریان نقدی')

<div>
    <h1 class="text-2xl font-bold mb-1">ترازنامهٔ جریان نقدی</h1>
    <p class="text-sm opacity-60 mb-4">
        ورودی، برگشتی و خروجی نقد به تفکیک ماه شمسی. ماندهٔ انباشته تنها داخل
        بازهٔ انتخاب‌شده محاسبه می‌شود، چون موجودی افتتاحیه در سامانه ثبت
        نمی‌شود و نباید آن را موجودی حساب بانکی پنداشت.
    </p>

    <form method="GET" action="{{ route('reports.cash-flow') }}"
          class="bg-base-100 rounded-box shadow p-4 mb-6 flex flex-wrap items-end gap-3">
        <label class="form-control">
            <span class="label-text mb-1">از تاریخ (شمسی)</span>
            <input type="text" name="from" value="{{ $from }}" placeholder="۱۴۰۵/۰۱/۰۱"
                   class="input input-bordered input-sm" dir="ltr" />
        </label>
        <label class="form-control">
            <span class="label-text mb-1">تا تاریخ (شمسی)</span>
            <input type="text" name="to" value="{{ $to }}" placeholder="۱۴۰۵/۱۲/۲۹"
                   class="input input-bordered input-sm" dir="ltr" />
        </label>
        <button type="submit" class="btn btn-sm btn-primary">اعمال بازه</button>
        @if ($from || $to)
            <a href="{{ route('reports.cash-flow') }}" class="btn btn-sm btn-ghost">حذف فیلتر</a>
        @endif
    </form>

    @php($exportQuery = array_filter(['from' => $from, 'to' => $to]))
    <div class="flex flex-wrap gap-2 mb-6">
        <a class="btn btn-sm" href="{{ route('reports.cash-flow.export', $exportQuery + ['format' => 'excel']) }}">
            خروجی Excel
        </a>
        <a class="btn btn-sm" href="{{ route('reports.cash-flow.export', $exportQuery + ['format' => 'csv']) }}">
            خروجی CSV
        </a>
        <a class="btn btn-sm" href="{{ route('reports.cash-flow.export', $exportQuery + ['format' => 'pdf']) }}">
            خروجی PDF چاپ
        </a>
    </div>

    <div class="stats stats-vertical sm:stats-horizontal shadow mb-6">
        <div class="stat">
            <div class="stat-title">ورودی نقدی</div>
            <div class="stat-value text-lg text-success">{{ to_persian_digits(number_format($totals['inflow'])) }}</div>
            <div class="stat-desc">تومان</div>
        </div>
        <div class="stat">
            <div class="stat-title">برگشت پرداخت</div>
            <div class="stat-value text-lg text-warning">{{ to_persian_digits(number_format($totals['refunds'])) }}</div>
            <div class="stat-desc">سطرهای معکوس</div>
        </div>
        <div class="stat">
            <div class="stat-title">خروجی نقدی</div>
            <div class="stat-value text-lg text-error">{{ to_persian_digits(number_format($totals['outflow'])) }}</div>
            <div class="stat-desc">تومان</div>
        </div>
        <div class="stat">
            <div class="stat-title">خالص جریان بازه</div>
            <div class="stat-value text-lg {{ $totals['net'] >= 0 ? 'text-success' : 'text-error' }}">
                {{ to_persian_digits(number_format($totals['net'])) }}
            </div>
            <div class="stat-desc">تومان</div>
        </div>
    </div>

    <div class="bg-base-100 rounded-box shadow overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>ماه (شمسی)</th>
                    <th class="text-left">ورودی نقدی</th>
                    <th class="text-left">برگشتی</th>
                    <th class="text-left">خروجی</th>
                    <th class="text-left">خالص جریان</th>
                    <th class="text-left">ماندهٔ انباشته در بازه</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td class="text-left">{{ to_persian_digits(number_format($row['inflow'])) }}</td>
                        <td class="text-left">{{ to_persian_digits(number_format($row['refunds'])) }}</td>
                        <td class="text-left">{{ to_persian_digits(number_format($row['outflow'])) }}</td>
                        <td class="text-left font-medium {{ $row['net'] >= 0 ? 'text-success' : 'text-error' }}">
                            {{ to_persian_digits(number_format($row['net'])) }}
                        </td>
                        <td class="text-left {{ $row['balance'] >= 0 ? '' : 'text-error' }}">
                            {{ to_persian_digits(number_format($row['balance'])) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center opacity-60 py-8">تراکنش نقدی در این بازه ثبت نشده است.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="font-bold bg-base-200/60">
                    <td>جمع بازه</td>
                    <td class="text-left">{{ to_persian_digits(number_format($totals['inflow'])) }}</td>
                    <td class="text-left">{{ to_persian_digits(number_format($totals['refunds'])) }}</td>
                    <td class="text-left">{{ to_persian_digits(number_format($totals['outflow'])) }}</td>
                    <td class="text-left">{{ to_persian_digits(number_format($totals['net'])) }}</td>
                    <td class="text-left">{{ to_persian_digits(number_format($totals['balance'])) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
