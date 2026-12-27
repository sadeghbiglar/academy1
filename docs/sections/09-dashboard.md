# بخش ۹: داشبورد

## هدف
یک نگاهِ نقش‌محور به وضعیت آموزشگاه: کارت‌های شاخص، نمودارها و «کارهای
امروز» — هر بخش فقط وقتی رندر می‌شود که نقش کاربر اجازهٔ دیدن آن را داشته
باشد (`Section::canSee`).

## مسیر
`/dashboard` — `dashboard` — همهٔ نقش‌های واردشده

## داده‌ها
`App\Services\DashboardReport`:
- `activeStudents()`، `todaySessions(?int $teacherId)`، `monthIncome()`،
  `debtors()`، `attendanceRate(?int $teacherId)`
- `enrollmentTrend(int $months)`، `incomeTrend(int $months)`،
  `expenseTrend(int $months)` — ماه شمسیِ ناقص با `CalendarBuilder` و
  بدون ماه‌های خالی (صفر) نمی‌آید
- `weeklyAttendance(?int $teacherId)` — هفتهٔ شمسی، شنبه تا جمعه
- `newAbsences(?int $teacherId)`، `dueInstallments(?int $limit)` — برای
  «اعلان‌ها»/«کارهای امروز» با همان منطقِ «امروزِ شمسی»

## نمودارها
Chart.js از CDN (`chart.js@4.4.1`) در صفحه بارگذاری می‌شود. برچسب‌ها شمسی‌اند
و دادهٔ خامِ `enrollmentTrend`/`incomeTrend`/`expenseTrend`/`weeklyAttendance`
در JSON داخل صفحه به اسکریپت می‌رسد:
- «روند ثبت‌نام» (بار) — ۶ ماه اخیر، بدون ثبت‌نام لغوشده
- «درآمد و هزینه ۱۲ ماه» (بار) — دو مجموعه از `ProfitAndLoss`
- «حضور هفته» (بار) — حاضر/غایب هفتهٔ جاری؛ برای دبیر فقط جلسه‌های خودش

## اعلان‌ها / کارهای امروز
- کلاس‌های امروز (برای نقش‌هایی که `Schedule` را می‌بینند)
- قسط‌های سررسیدشده و پوشش‌نخورده (برای نقش‌های مالی)
- غیبت‌های جدید روی جلسه‌های تاریخ‌دار امروز (برای نقش‌های آموزشی)

## تست‌ها
`DashboardReportTest` (کارت‌ها، روندها، هفته، اعلان‌ها، بازهٔ شمسی)،
`DashboardPageTest` (نقش‌محور بودن، کارت‌ها، رندر نمودارها و CDN).
