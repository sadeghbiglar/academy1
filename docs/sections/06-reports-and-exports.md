# بخش ۶: گزارش‌ها و خروجی‌ها

## هدف
گزارش‌های مدیریتی و مالی با فیلتر بازهٔ شمسی، و خروجی قابل دانلود در سه
فرمت Excel، CSV و PDF با همان مجوزِ خودِ صفحه.

## مسیرها
| مسیر | نام | مجوز |
|---|---|---|
| `/reports/balances` | `reports.balances` | `admin,finance` |
| `/reports/academic` | `reports.academic` | `admin,deputy,teacher` |
| `/reports/teacher-hours` | `reports.teacher-hours` | `admin,deputy,teacher` |
| `/reports/discipline` | `reports.discipline` | `admin,deputy,teacher` |
| `/reports/profit-and-loss` | `reports.profit-and-loss` | `admin,finance` |
| `/reports/cash-flow` | `reports.cash-flow` | `admin,finance` |
| `/reports/{name}/export` | `reports.{name}.export` | دقیقاً همان مجوز صفحه |

## سرویس‌ها
- `BalanceReport`: جمع فاکتور، پرداخت‌شده، مانده و آخرین پرداخت هر دانش‌آموز
- `AcademicReport`: نرخ حضور و میانگین نمره در بازه
- `ProfitAndLoss`: درآمد، هزینه و سود به تفکیک ماه شمسی
- `CashFlow` (شماره 79): جدا شدن ورودی، برگشت پرداخت (سطرهای منفی)، خروجی و
  ماندهٔ انباشته به تفکیک ماه شمسی؛ ربط `ProfitAndLoss::monthKeys`
- `TeacherHours`: ساعت کارکرد استادان — «ساعت تدریس‌شده» (از جلسه‌هایی که
  حضور دانش‌آموز دارند) و «ساعت حاضر» (از `teacher_attendances`) کنار هم،
  چون تفاوت این دو مبنای حقوق است. خروجی Excel/CSV/PDF هر دو ستون را دارد.
- `ExportService` — تنها دروازهٔ ساخت فایل:
  - `excel()`:XlsxWriter و سلول‌های خام (تاریخ شمسی، اعداد خام)
  - `csv()`: BOM UTF-8 + RFC 4180، همان قرارداد Excel (#74)
  - `tablePdf()` / `printHtml()`: سربرگ آموزشگاه، لوگو و شمارهٔ سند با
    دنبالهٔ واحد، سپس جدول
  - تمام فرمت‌ها نام موقت می‌نویسند و اتمی `rename` می‌کنند تا دانلود
    هم‌زمان نیمهٔ فایل نگیرد
  - هر مقدار تاریخی (DateTime یا ISO) پیش از نوشتن به فایل شمسی می‌شود (R1)

## فرمت خواسته‌شده
`?format=excel` (پیش‌فرض)، `?format=csv`، `?format=pdf`. فرمت ناشناخته به
Excel می‌افتد تا یک پارامترِ خراب گزارش را از دسترس خارج نکند.

## تست‌ها
`ReportExportTest` (مجوز، Excel، CSV، PDF، سقوط به پیش‌فرض، لینک‌های صفحه)،
`ExportServiceTest`, `BalanceReportTest`, `DashboardReportTest`,
`ProfitAndLossTest`, `CashFlowReportTest`, `TeacherHoursTest`, `PersianDigitsInPrintTest`.

## باقی‌مانده
- **#75 تولید واقعی فایل PDF**: `ExportService::renderPdf` از مرورگر/ابزار
  نصب‌شده بهره می‌برد؛ روی محیطی که آن ابزار نباشد، مسیر PDF نیاز به
  کتابخانهٔ خالص PHP (مثل dompdf) دارد.

## ترازنامهٔ جریان نقدی (#79)

`/reports/cash-flow` و خروجی مشابه آن (`reports.cash-flow.export`)، فقط برای
`admin,finance`:

- ورودی = مجموع پرداخت‌های مثبت (پول دریافتی)
- برگشت = مجموع پرداخت‌های منفی (برگشت پرداخت)
- خروجی = مجموع هزینه‌ها
- خالص = ورودی − برگشت − خروجی، و ماندهٔ انباشته در بازه محاسبه می‌شود
- ماه‌ها از `ProfitAndLoss::monthKeys` می‌سازند و از ماه
  شمسیِ قبل (مثلاً بازهٔ از ۱ آبان ۱۴۰۵) نمی‌آیند.

## نمودارهای درآمد و هزینه (شماره 97)
صفحهٔ `/reports/charts` (`reports.charts`، کامپوننت `pages::reports.charts`,
مجوز `admin,finance,staff`) دو نمودار خطی/بار (درآمد از پرداخت‌ها و هزینه از
هزینه‌ها) برای بازه‌های **روز، هفته، ماه و سال** شمسی. محور با تاریخ شمسی
است و همه از CDN Chart.js rندر می‌شوند (همان استاندارد داشبورد). داده از
`App\Services\ReportCharts` محاسبه می‌شود (به‌ازای هر بازه ۱۴ روز/۸ هفته/
۶ ماه/۱ سال نقطه). رابطه دسترسی: `admin,finance,staff`.
