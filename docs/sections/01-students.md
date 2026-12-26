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

## تست‌ها
- `StudentمدیریتTest`, `StudentProfileTest`, `StudentProfilePageTest`
- `DisciplineTest`, `TranscriptTest`, `AcademicReportTest`
- `IranianCodeRulesTest` (واحد)

## باقی‌مانده
- **#76 عکس پروفایل کاربر**: فعلاً فقط رشتهٔ `file_path` در اسناد است؛
  آپلود تصویر پروفایل و نمایشش وجود ندارد.
