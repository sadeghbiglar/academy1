# بخش ۳: دروس، دوره‌ها و تقویم

## هدف
تعریف درس (`Subject`) و دوره (`Course`)، برنامه‌ریزی جلسات هفتگی یا
تاریخ‌دار، جلوگیری از تداخل فضا/استاد و نمایش تقویم ماه شمسی با تعطیلات رسمی.

## مدل‌ها و جدول‌ها
- `Subject` و `Course` (`subject_id`, `teacher_id`, `capacity`, `base_fee`,
  `session_count`, `session_duration`, `status`, `code`, `starts_at`)
- `ClassSession`: دو گونه جلسه را یک‌جا نگه می‌دارد —
  **تاریخ‌دار** (`session_date`) و **الگوی هفتگی** (`week_day`, `week_number`
  بدون تاریخ). جلسهٔ هفتگی فقط از `starts_at` دوره به بعد در تقویم ظاهر
  می‌شود.
- `Holiday`: تعطیل رسمی با `observed_on` میلادی و نام فارسی؛ تاریخ یکتاست.

## سرویس‌ها
- `App\Services\ClassOccurrence`: یک occurrence از یک جلسه در یک تاریخ
- `App\Services\CalendarBuilder`:
  - `forRange($from, $to, $teacherId)`: تاریخ‌های واقعی جلسات در بازه
  - `grid($jalaliYear, $jalaliMonth, $teacherId)`: شبکهٔ هفته‌های شنبه تا
    جمعه با خانهٔ `holiday` (نام تعطیل یا null) و `occurrences`
  - تعطیلات ماه را **با یک کوئری** (`Holiday::mapBetween`) می‌گیرد، نه داخل
    حلقهٔ روزها
- `App\Models\ClassSession::overlapsWith`: تداخل دو جلسه را در سطح «هفتهٔ
  شماره‌دار» بررسی می‌کند، برخلاف تقویم که یک تاریخ مشخص را مقایسه می‌کند.

## مسیرها و رابط
| مسیر | نام | مجوز |
|---|---|---|
| `/courses` | `courses.index` | `admin,deputy,reception,teacher` |
| `/courses/{course}/transcript` | `courses.transcript.print` | `admin,deputy,teacher` |
| `/schedule` | `schedule.index` | `admin,deputy,teacher` |

صفحهٔ دوره‌ها (`courses/index.blade.php`) فرم ایجاد/ویرایش، جزئیات، حذف با
تأیید و انتخابگر شمسی (`jalali-date-picker`) دارد. صفحهٔ تقویم
(`schedule/⚡index.blade.php`) شبکهٔ ماه را با پرش به تاریخ شمسی، فیلتر استاد
و نشان «تعطیل» بر روی خانهٔ تعطیل رسمی نشان می‌دهد.

## تاریخ و ارقام
- تمام تاریخ‌ها میلادی ذخیره و شمسی نمایش داده می‌شوند (R1).
- `jalali_date()` لاتین برمی‌گرداند؛ برای نمایش حتماً `jalali_date_fa()` یا
  `to_persian_digits(jalali_date(...))` به‌کار ببر (R9، issue #80).
- مقایسهٔ تاریخ در sqlite با `whereDate()` نه `whereBetween` رشته‌ای:
  ستون `date` به‌صورت `YYYY-MM-DD 00:00:00` ذخیره می‌شود و مقایسهٔ رشته‌ای
  آخرین روز ماه را از قلم می‌انداخت.

## تست‌ها
`CourseAndSubjectTest`, `CourseCreateFormTest`, `CourseEditFormTest`,
`CourseDetailsTest`, `CourseDeleteTest`, `ClassSessionTest`,
`ConflictDetectorTest`, `ScheduleCalendarTest`, `AcademyFlowTest`,
`AcademicTermTest`, `HolidayTest`.

## باقی‌مانده
- **#69 محتوا و سرفصل دوره**: فصل‌بندی و منابع درسی جدولی ندارد.
- **#70 کلاس جبرانی، تغییر مکان و رزرو اتاق**: `is_makeup` و `room` وجود
  دارند ولی جریان جبرانی/رزرو اتاق کامل نیست.
