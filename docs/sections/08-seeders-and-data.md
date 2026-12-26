# بخش ۸: دادهٔ نمونه، تست و فرایند توسعه

## دادهٔ نمونه (seeder)
`DatabaseSeeder` با ترتیب وابستگی اجرا می‌شود و فقط روی جدول خالی/ناقص
افزوده می‌کند (تکرارپذیر):

1. حساب مدیر (`admin@academy.test` / `password`) و یک نمونه از هر نقش
2. `TeacherSeeder`, `SubjectSeeder` (خود دوره و جلسات را هم می‌سازد),
   `StudentSeeder` (۲۰ دانش‌آموز با توزیع وضعیت واقع‌نما + پروفایل و ولیّ)
3. `SettingSeeder` — مقدارهای پیش‌فرض تنظیمات؛ مقدار واردشدهٔ مدیر را
   بازنویسی نمی‌کند
4. `AcademicCalendarSeeder` — ترم جاری (مهر تا خرداد همان سال شمسی) و ۱۰
   تعطیل رسمی ثابت؛ اگر ترمی از قبل باشد دست نمی‌خورد
5. `OperationsSeeder` — ثبت‌نام، حضور (فقط جلسات تاریخ‌دارِ گذشته)، نمرهٔ
   مستمر/پایان‌ترم، فاکتور (نیمی پرداخت‌شده با `Payment::pay`)، هزینه،
   تخفیف، حقوق، انضباط، مدارک و سابقهٔ تحصیل قبلی
6. وصل کردن حساب `teacher` به استادی که واقعاً دوره دارد

دو نکته‌ای که هزینه داده‌است:
- `DatabaseSeeder` از `WithoutModelEvents` استفاده می‌کند؛ پس هوک `saving`
  در حین seed خاموش است و مثلاً `Payroll::net` را باید خود seeder پر کند کند.
- در sqlite ستون `date` به `YYYY-MM-DD 00:00:00` ذخیره می‌شود؛ برای
  برابری/وجود باید `whereDate()` نه `firstOrCreate(['observed_on' => ...])`.

## فابریک‌ها
همهٔ فابریک‌ها در `database/factories/`، از جمله
`GeneratesNationalCode` برای کد ملی معتبر ۱۰ رقمی. مدل‌های فاقد فابریک:
`Grade`, `Invoice`, `Payment`, `Expense`, `Discount`, `Installment` —
مستقیماً با `::create()` یا دروازهٔ مربوط (`Payment::pay`,
`Expense::record`) ساخته می‌شوند.

## دروازه‌های کیفیت
پیش از هر push روی `academy`:

```bash
php artisan test
php vendor/laravel/pint/builds/pint --test
```

- بهتر است فایل تک‌تک `⚡*.blade.php` را به pint ندهید (پارس
  متفاوتش گاهی خطا می‌دهد)؛ اجرای سراسری یا روی پوشه کافی است.
- CI در `.github/workflows/ci.yml` همین دو را روی push به `academy` و PR
  به `main` اجرا می‌کند؛ جزئیات و dry run در [CI و تست](../ci-and-tests.md).

## آشکارسازهای رگرسیون
- `AcademyFlowTest`: مسیر کامل ثبت‌نام → دوره → فاکتور → پرداخت شمسی →
  حضور → نمره → کارنامه، و خزیدن ۱۹ صفحه برای نشت تاریخ میلادی (R1)
- `PersianDigitsInPrintTest`: نبودِ تاریخ شمسی با ارقام لاتین در اسناد چاپی (R9)
- `SeedIdempotencyTest`: اجرای دوم seed چیزی نمی‌سازد و نصب نیمه‌کاره
  تکمیل می‌شود
- `HolidayTest` و `TeacherCrudTest`: قواعد تقویم و CRUD اساتید

## روند issueها
ترتیب اجرا در `.academy/queue.json` (`next` / `done`) است و وضعیت هر بخش
در جدول [REQUIREMENTS.md](../../REQUIREMENTS.md) با شاهد کد/تست نگه
داشته می‌شود. هر issue = یک کامیت فارسی روی `academy`، سپس push، سپس
بستن issue با ذکر کامیت و شمارهٔ تست‌ها. ادغام نهایی در `main` از طریق PR
انجام می‌شود؛ مستقیم به `main` push نشود.
