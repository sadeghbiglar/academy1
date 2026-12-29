<!DOCTYPE html>
<html lang="fa" dir="rtl">
{{-- نمای چاپی لیست کلاسی دوره (شماره 93)؛ بدون layout پنل تا منو و دکمه‌ها روی کاغذ نیایند. --}}
<head>
    <meta charset="utf-8" />
    <title>لیست کلاسی {{ $course->title }}</title>
    <style>
        @font-face { font-family: 'Vazirmatn'; src: local('Vazirmatn'); }
        * { box-sizing: border-box; }
        body { font-family: Vazirmatn, Tahoma, sans-serif; margin: 0; padding: 14mm 10mm; color: #111; font-size: 11px; line-height: 1.8; }
        h1 { font-size: 17px; margin: 0; }
        h2 { font-size: 13px; margin: 14px 0 4px; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 8px; }
        .muted { color: #555; font-size: 10px; }
        .meta { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 4px 18px; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: right; }
        th { background: #f2f2f2; font-weight: bold; }
        td.center, th.center { text-align: center; }
        .signatures { display: flex; justify-content: space-between; margin-top: 40px; }
        .signatures div { width: 45%; border-top: 1px solid #333; padding-top: 4px; text-align: center; }
        .foot { margin-top: 12px; border-top: 1px dashed #999; padding-top: 5px; font-size: 9px; color: #555; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
@php
    $query = array_filter(['status' => $status, 'search' => $search], fn ($v) => $v !== null && $v !== '');
    $statusLabel = $status === 'all' ? 'همهٔ وضعیت‌ها' : (\App\Enums\EnrollmentStatus::tryFrom($status)?->label() ?? $status);
@endphp
<div class="no-print" style="margin-bottom: 10px; display: flex; gap: 8px;">
    <button onclick="window.print()">چاپ</button>
    <a href="{{ route('courses.roster.pdf', ['course' => $course] + $query) }}">دانلود فایل PDF</a>
    <a href="{{ route('courses.roster.csv', ['course' => $course] + $query) }}">خروجی CSV</a>
</div>

<div class="head">
    <div>
        <h1>{{ \App\Models\Setting::academyName() }}</h1>
        @if (\App\Models\Setting::academyPhone())
            <div class="muted">تلفن: {{ to_persian_digits(\App\Models\Setting::academyPhone()) }}</div>
        @endif
        @if (\App\Models\Setting::academyAddress())
            <div class="muted">{{ \App\Models\Setting::academyAddress() }}</div>
        @endif
    </div>
    <div style="text-align: left;">
        <h2 style="margin: 0;">لیست کلاسی دوره</h2>
        <div class="muted">تاریخ چاپ: {{ to_persian_digits(jalali_date(now())) }}</div>
    </div>
</div>

<div class="meta">
    <span><b>دوره:</b> {{ $course->title }}</span>
    <span><b>درس:</b> {{ $course->subject?->name ?? '—' }}</span>
    <span><b>دبیر:</b> {{ $course->teacher?->full_name ?? '—' }}</span>
    <span><b>فیلتر وضعیت:</b> {{ $statusLabel }}</span>
    @if ($search)
        <span><b>جست‌وجو:</b> {{ $search }}</span>
    @endif
    <span><b>تعداد:</b> {{ to_persian_digits($rows->count()) }} نفر</span>
</div>

<table>
    <thead>
        <tr>
            <th class="center" style="width: 24px;">#</th>
            @foreach (\App\Services\CourseRoster::HEADERS as $header)
                <th>{{ $header }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>
                <td class="center">{{ to_persian_digits($loop->iteration) }}</td>
                <td>{{ $row['name'] }}</td>
                <td>{{ to_persian_digits($row['national_code'] ?? '—') }}</td>
                <td>{{ to_persian_digits($row['mobile'] ?? '—') }}</td>
                <td>{{ $row['guardian'] ?? '—' }}</td>
                <td>{{ to_persian_digits($row['guardian_mobile'] ?? '—') }}</td>
                <td>{{ $row['status_label'] }}</td>
                <td>{{ to_persian_digits($row['enrolled_at_jalali'] ?? '—') }}</td>
                <td class="center">{{ $row['attendance_label'] }}</td>
            </tr>
        @empty
            <tr><td colspan="9" class="center">دانش‌آموزی با این فیلترها ثبت نشده است.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="signatures">
    <div>امضاء دبیر</div>
    <div>امضاء مدیر آموزشگاه</div>
</div>
<div class="foot">سند در {{ to_persian_digits(jalali_date(now(), 'Y/m/d H:i')) }} تولید شد — {{ \App\Models\Setting::academyName() }}</div>
</body>
</html>
