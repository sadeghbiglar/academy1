<!DOCTYPE html>
<html lang="fa" dir="rtl">
{{--
| سند چاپی گزارش‌ها (شماره 60).
|
| سربرگ مشترکِ همهٔ خروجی‌های PDF است: نام و نشانی آموزشگاه با لوگو در
| سمت راست، شمارهٔ سند و تاریخ صدور در سمت چپ. بدون این سربرگ، کاغذِ
| چاپ‌شده سند نیست — نمی‌شود فهمید متعلق به کدام آموزشگاه است و کِی گرفته
| شده.
|
| این صفحه عمداً layout پنل را ندارد: منو و دکمه‌ها روی کاغذ می‌افتند.
--}}
<head>
    <meta charset="utf-8" />
    <title>{{ $title }}</title>
    <style>
        @font-face { font-family: 'Vazirmatn'; src: local('Vazirmatn'); }
        * { box-sizing: border-box; }
        body {
            font-family: Vazirmatn, Tahoma, sans-serif;
            margin: 0;
            padding: 14mm 12mm;
            color: #111;
            font-size: 12px;
            line-height: 1.8;
        }
        .head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            border-bottom: 2px solid #111;
            padding-bottom: 10px;
        }
        .brand { display: flex; align-items: flex-start; gap: 10px; }
        .brand img { width: 54px; height: 54px; object-fit: contain; }
        h1 { font-size: 17px; margin: 0 0 2px; }
        .muted { color: #555; font-size: 11px; }
        .doc { text-align: left; font-size: 11px; }
        .doc .number { font-size: 13px; font-weight: bold; letter-spacing: .5px; }
        h2 { font-size: 14px; margin: 14px 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 5px 7px; text-align: right; }
        th { background: #f2f2f2; font-weight: bold; }
        tbody tr:nth-child(even) td { background: #fafafa; }
        tfoot td { font-weight: bold; background: #f7f7f7; }
        .empty { text-align: center; color: #777; padding: 18px; }
        .signatures { display: flex; justify-content: space-between; margin-top: 34px; }
        .signatures div { width: 42%; border-top: 1px solid #333; padding-top: 5px; text-align: center; }
        .foot { margin-top: 12px; border-top: 1px dashed #999; padding-top: 5px; font-size: 10px; color: #555; }
    </style>
</head>
<body>
    <div class="head">
        <div class="brand">
            @if ($logo)
                <img src="{{ $logo }}" alt="لوگوی آموزشگاه" />
            @endif
            <div>
                <h1>{{ $academyName }}</h1>
                <div class="muted">
                    @if ($academyPhone)
                        تلفن: {{ $academyPhone }}
                    @endif
                    @if ($academyAddress)
                        — {{ $academyAddress }}
                    @endif
                </div>
            </div>
        </div>

        <div class="doc">
            <div class="number">شمارهٔ سند: {{ $documentNumber }}</div>
            <div>تاریخ صدور: {{ $generatedAt }}</div>
        </div>
    </div>

    <h2>{{ $title }}</h2>

    @if ($rowCount > 0)
        <table>
            <thead>
                <tr>
                    @foreach ($headers as $header)
                        <th>{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="{{ count($headers) }}">
                        تعداد ردیف: {{ to_persian_digits($rowCount) }}
                    </td>
                </tr>
            </tfoot>
        </table>
    @else
        <div class="empty">در این بازه داده‌ای ثبت نشده است.</div>
    @endif

    <div class="signatures">
        <div>مهر و امضای مدیر</div>
        <div>امضای مسئول بخش</div>
    </div>

    <div class="foot">
        این سند در {{ $generatedAt }} از سامانهٔ آموزشگاه صادر شده است.
        تاریخ‌ها شمسی‌اند.
    </div>
</body>
</html>
