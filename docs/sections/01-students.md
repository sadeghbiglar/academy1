# بخش ۱: دانش‌آموزان

## هدف
پروندهٔ کامل یک دانش‌آموز از ثبت‌نام تا کارنامه: هویت، ولیّ، مدارک، وضعیت
تحصیلی، انضباط، سوابق مدرسهٔ قبلی و ثبت‌نام در دوره‌ها.

## مدل‌ها و جدول‌ها
- `Student` + `student_profiles` (وضعیت، تاریخ تولد/ورود و جزئیات پرونده)
- `Guardian` (ولیّ)، `Document` (مدارک)، `Discipline` (انضباط)
- `PreviousEnrollment` (سابقهٔ تحصیل قبلی)
- `CourseEnrollment` (پیوند دانش‌آموز و دوره؛ وابسته به بخش ۳)

کد ملی ۱۰ رقم با اعتبارسنجی الگوریتمی `App\Rules\IranianNationalCode` بررسی
می‌شود و در جدول `students` یکتاست. وضعیت پرونده از enum `App\Enums\Status`
می‌آید و توزیع واقع‌نمایی در `StudentSeeder` دارد (فعال، در حال ثبت‌نام،
مرخصی، فارغ‌التحصیل، انصرافی).

## مسیرها
| مسیر | نام | مجوز |
|---|---|---|
| `/students` | `students.index` | نقش‌های تعریف‌شده در `routes/web.php` |
| `/students/{student}` | `students.show` | همان |
| `/students/{student}/transcript` | `students.transcript.print` | مدیریت |

صفحهٔ فهرست (`resources/views/pages/students/⚡index.blade.php`) ایجاد،
ویرایش، حذف با تأیید و جستجو را در مودال‌های maryUI دارد. صفحهٔ پرونده
(`students/⚡show.blade.php`) تب‌هایی برای دوره‌ها، نمره، حضور، پرداخت،
انضباط، مدارک و چاپ کارنامه دارد.

## قواعد مهم
- چاپ کارنامه (`TranscriptController::print`) سربرگ،لوگو و شمارهٔ سند را از
  `ExportService` می‌گیرد و تاریخ‌ها را با `jalali_date_fa()` (ارقام فارسی)
  نشان می‌دهد.
- ورودی تاریخ تولد در فرم قدیمی به‌صورت متن شمسی است و با `miladi_date()`
  ذخیره می‌شود؛ فیلدهای تازه از `jalali-date-picker` با پراپرتی ISO استفاده
  می‌کنند.
- انضباط و مدارک از جستجوی بازهٔ شمسی پشتیبانی می‌کنند و خروجی CSV/Excel/PDF
  دارند (بخش ۶).
- پایهٔ تحصیلی (#98): فیلد انتخاب «پایهٔ تحصیلی» در مودال ایجاد و ویرایش
  (`new_grade_level_id` / `edit_grade_level_id`، فقط پایه‌های فعال)، ستون و فیلتر
  «پایه» در فهرست و نمایش نام پایه در پرونده. ستون `students.grade_level_id`
  (nullable) است و `Student::gradeLevelLabel()` نام پایه یا «—» می‌دهد؛ ورودیِ
  نامعتبر پیش از ذخیره رد می‌شود و هرگز روی مقدار درستِ ثبت‌شده نمی‌نشیند.
  همین پایه، ورودی واجدیت ثبت‌نام (`EnrollmentEligibility`) است.

## تست‌ها
- `StudentمدیریتTest`, `StudentProfileTest`, `StudentProfilePageTest`
- `StudentGradeLevelTest` (پایهٔ دانش‌آموز)
- `DisciplineTest`, `TranscriptTest`, `AcademicReportTest`
- `IranianCodeRulesTest` (واحد)

## باقی‌مانده
- **#76 عکس پروفایل کاربر**: فعلاً فقط رشتهٔ `file_path` در اسناد است؛
  آپلود تصویر پروفایل و نمایشش وجود ندارد.

## لیست کلاسی دوره / روستر (شماره 93)
- صفحهٔ `/courses/{course}/roster` (`courses.roster`، کامپوننت
  `pages::courses.roster`): ثبت‌نام‌های همان دوره با نام، کد ملی، موبایل،
  سرپرست و موبایل سرپرست، وضعیت ثبت‌نام و درصد حضور
  (`Attendance::attendanceRateFor`). پیش‌فرض فقط ثبت‌نام‌های **قطعی**؛
  فیلتر وضعیت (قطعی/در انتظار/صف انتظار/لغو/همه) و جست‌وجو روی نام، کد ملی،
  موبایل و سرپرست (ارقام فارسی هم نرمال می‌شوند). ترتیب پایدار: نام خانوادگی،
  نام، شناسه.
- خروجی‌ها از یک منبع (`App\Services\CourseRoster`) و با همان فیلترها:
  - `/courses/{course}/roster/csv` (`courses.roster.csv`): CSV با BOM UTF-8،
    سرستون فارسی و تاریخ شمسی (`ExportService::csv`).
  - `/courses/{course}/roster/print` (`courses.roster.print`): نمای چاپی بدون
    layout با سربرگ آموزشگاه، تاریخ چاپ و محل امضا.
  - `/courses/{course}/roster/pdf` (`courses.roster.pdf`): فایل واقعی PDF با
    فونت Vazirmatn (`PdfGenerator`).
- مجوز: `role:admin,deputy,teacher`؛ **دبیر فقط دورهٔ خودش** را می‌بیند
  (`CourseRoster::authorize` هم در mount کامپوننت و هم در RosterController، نه
  فقط پنهان‌کردن لینک). لینک «لیست کلاسی دوره» در مودال دوره اضافه شد.
- تست: `tests/Feature/CourseRosterTest.php` (۷ تست، ۶۷ assert) — محتوای روستر و
  ترتیب، فیلتر/جست‌وجو، CSV (BOM/سرستون/تاریخ شمسی)، چاپ و PDF، محدودیت دبیر و
  رد نقش‌های دیگر.

## سرپرست: شماره حساب و شبای ایران (شماره 96)
- ستونهای `bank_name`، `account_number` و `iban` در جدول `guardians` با
  اعتبارسنجی شمارهٔ حساب (۸ تا ۲۴ رقم) و شبای ایران (IR + ۲ رقم کنترل +
  ۲۲ رقم، الگوریتم mod-97); `Guardian::isValidIban`/`isValidAccountNumber`
  و نرمال‌سازی ارقام فارسی.
- فرم ثبت/ویرایش دانش‌آموز سرپرست مقدارهای بانک/حساب/شبا را می‌گیرد و در
  جدول `guardians` (سرپرست اصلی) ذخیره می‌کند.
- در پروندهٔ دانش‌آموز و صفحهٔ دانش‌آموز (بخش‌های مالی/مدیر/سوپر ادمین)
  مقدارهای کامل نمایش داده می‌شود؛ در نقش‌های دیگر ماسک‌شده:
  `maskedAccountNumber()` (۴ رقم آخر) و `maskedIban()` (IR + `••••` + ۴ رقم آخر).
- تست: `tests/Feature/GuardianBankDetailsTest.php` (۴ تست، ۵۰ assert) —
  اعتبارسنجی/نرمال‌سازی، ذخیره و ویرایش، رد داده نامعتبر و ماسک برای نقش‌های
  بدون مجوز مالی.
