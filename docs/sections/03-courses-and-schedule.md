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

## صفحهٔ ثبت‌نام‌ها و لیست انتظار (#92)
- مسیر `/enrollments` (`enrollments.index`) با `role:admin,deputy,staff,reception`؛
  `Section::Enrollments` هم به همین مسیر وصل شد و در منوی نقش‌های مجاز دیده می‌شود.
- `resources/views/pages/enrollments/⚡index.blade.php`: آمار هر وضعیت، جست‌وجوی
  نام/کد ملی، فیلتر وضعیت و دوره، صفحه‌بندی ۱۵تایی.
- تأیید (`confirmEnrollment`) از `CourseEnrollment::confirm()` استفاده می‌کند؛
  ظرفیت و تداخل زمانی دوباره داخل مدل بررسی می‌شود و خطا (`ValidationException`)
  به پیام قابل‌فهم تبدیل می‌شود. لغو (`cancelEnrollment`) با `cancel()` وضعیت را
  `cancelled` می‌کند و رکورد می‌ماند.
- تست‌ها: `tests/Feature/EnrollmentsPageTest.php` (نقش‌ها، فیلترها، تأیید، پر بودن
  ظرفیت، لغو، لینک منو).

## تست‌ها
`CourseAndSubjectTest`, `EnrollmentsPageTest`, `CourseCreateFormTest`, `CourseEditFormTest`,
`CourseDetailsTest`, `CourseDeleteTest`, `ClassSessionTest`,
`ConflictDetectorTest`, `ScheduleCalendarTest`, `AcademyFlowTest`,
`AcademicTermTest`, `HolidayTest`.

## باقی‌مانده
- **#69 محتوا و سرفصل دوره**: فصل‌بندی و منابع درسی جدولی ندارد.
- **#70 کلاس جبرانی، تغییر مکان و رزرو اتاق**: `is_makeup` و `room` وجود
  دارند ولی جریان جبرانی/رزرو اتاق کامل نیست.

## سرفصل و منابع دوره (#69)
دوره‌ها حالا سرفصل (فصل‌بندی) و منابع دارند.

### جدول‌ها و مدل‌ها
- `course_chapters` (`App\Models\CourseChapter`): `course_id`، `title`،
  `description` (اختیاری)، `position`. اگر ترتیب داده نشود، فصل خودکار به
  انتهای سرفصل می‌چسبد (`max(position)+1`). عنوان خالی در مدل رد می‌شود.
- `course_resources` (`App\Models\CourseResource`): `course_id`،
  `chapter_id` (nullable؛ `cascadeOnDelete` فصل)، `kind`
  (`App\Enums\ResourceKind`: کتاب/جزوه/پیوند/سایر)، `title`، `author`،
  `publisher`، `url`. `chapter_id = null` یعنی منبع عمومی دوره.
- قواعد مدل `CourseResource`: عنوان لازم؛ منبع پیوندی بدون نشانی رد؛ فصل
  انتخاب‌شده باید مال همان دوره باشد (دور زدن فرم ممکن نیست).
- روی `Course`: `chapters()` مرتب بر `position` و `resources()`.

### صفحهٔ سرفصل
- `/courses/{course}/curriculum` با نام `courses.curriculum` و همان نقش‌های
  صفحهٔ دوره‌ها (`admin,deputy,staff,reception,teacher`)؛ کامپوننت
  `pages::courses.curriculum.index`.
- **مجوز ویرایش:** مدیر/سوپرادمین/معاون همهٔ دوره‌ها؛ دبیر فقط دورهٔ خودش
  (`user.teacher_id == course.teacher_id`). بقیه فقط «فقط مشاهده» می‌بینند و
  تمام اکشن‌های تغییردهنده در خود کامپوننت ۴۰۳ می‌دهند (نه با پنهان‌کردن دکمه).
- امکانات: افزودن/ویرایش فصل، جابه‌جایی بالا/پایین (swap + نرمال‌سازی به
  ۱..n در تراکنش)، حذف فصل با تأیید (منابعش cascade حذف و شماره‌ها نرمال)،
  افزودن/ویرایش/حذف منبع برای فصل یا عمومی دوره، فیلتر فصل در فرم منبع با
  `Rule::exists(...)->where('course_id', ...)`. برای منبع پیوندی `url` با
  `required_if:resource_kind,link` الزامی است.
- **نمایش در صفحهٔ دوره:** مودال جزئیات دوره در `pages/courses` بخش «سرفصل و
  منابع» (منابع عمومی + فصل‌ها با منابع) و دکمهٔ «صفحهٔ سرفصل» را نشان می‌دهد؛
  `viewedCourse` حالا `chapters.resources` و `resources` را eager بار می‌کند.
- تست‌ها: `tests/Feature/CurriculumTest.php` (۱۰ تست، ۷۵ assert) — نقش‌ها،
  ایجاد/ویرایش/جابه‌جایی فصل، عنوان خالی، حذف آبشاری و نرمال‌سازی ترتیب،
  دبیر فقط دورهٔ خودش، فقط‌خواندنی برای کارمند/پذیرش، منابع فصل و عمومی،
  پیوند بدون URL، فصل دورهٔ دیگر، ویرایش/حذف منبع، نمایش در مودال دوره.

## جلسهٔ جبرانی، تغییر اتاق/زمان و اتاق‌ها (#70)
### اتاق به‌عنوان منبع دارای گنجایش
- جدول `rooms` (`App\Models\Room`): `name` یکتا، `capacity` (۰ = نامحدود)،
  `location`، `is_active`، `notes`. نام خالی و گنجایش منفی در مدل رد می‌شود؛
  `fits()` و `capacityLabel()` برای نمایش.
- `class_sessions.room_id` (nullable، `nullOnDelete`) به اتاق ارجاع می‌دهد؛ ستون
  قدیمی `room` (رشته) برای سازگاری می‌ماند. رابطهٔ اتاق `roomRecord()` نام دارد
  چون ستون `room` همنام است و `$session->room` همیشه رشتهٔ قدیمی را می‌دهد؛
  `roomName()` نام را از رابطه یا رشته برمی‌گرداند.
- **گنجایش:** در `ClassSession::saving` اگر `room_id` ست شده باشد و گنجایش اتاق
  (غیرصفر) کمتر از ظرفیت دوره باشد، `ValidationException` با پیام فارسی.
- `ConflictDetector`/`ClassOccurrence::room()` حالا نام اتاق را از رابطه می‌خواند،
  پس دو جلسه با `room_id` یکسان و `room` خالی هم تعارض اتاق‌اند.
- `CalendarBuilder` رابطهٔ `roomRecord` را eager بار می‌کند.

### جلسهٔ جبرانی، تغییر اتاق و زمان با تاریخچه
- جدول `session_changes` (`App\Models\SessionChange`): `class_session_id`،
  `changed_by` (nullable)، `type` (`App\Enums\SessionChangeType`: جبرانی، تغییر
  زمان، تغییر اتاق)، `from/to` برای تاریخ/ساعت/اتاق، `reason`. با حذف جلسه
  تاریخچه‌اش هم cascade می‌رود؛ نام اتاق‌ها به‌صورت رشته در تاریخچه می‌ماند تا
  حذف اتاق آن را ناخوانا نکند.
- `App\Services\RoomAvailability`: تعارض اتاق در یک روز مشخص از روی تقویم واقعی
  (`CalendarBuilder::forRange($date, $date)`) — پس کلاس هفتگی همان روز هم دیده
  می‌شود — و برای الگوی هفتگی بررسی همان روز هفته/ساعت. تطبیق اتاق با `room_id`
  یا رشتهٔ همنام قدیمی. خطا با `ValidationException` و پیام شامل تاریخ شمسی،
  ساعت و نام کلاس متداخل.
- `App\Services\SessionScheduler` (همه در تراکنش، تاریخ ورودی شمسی با
  `ValidJalaliDate`، ساعت `HH:MM` با `parseTime` که ارقام فارسی را هم می‌پذیرد):
  - `makeup(Course, jalaliDate, start, end, ?Room, ?reason, ?by)`: جلسهٔ
    `is_makeup=true` با `session_date` میلادی، `week_day` مشتق از تاریخ، اتاق و
    ردیف تاریخچه `Makeup` (`to_*` و `reason` و `changed_by`) می‌سازد. اگر اتاق
    داده شود، پیش از ساخت تعارض بررسی می‌شود.
  - `changeRoom(session, Room, reason, by)`: دلیل ≥۲ نویسه الزامی، اتاق یکسان رد،
    تعارض تاریخ‌دار با `conflictsOnDate(ignore)` و تعارض هفتگی با
    `weeklyConflicts`؛ سپس `room_id`/`room` به‌روز و ردیف `RoomChange` با
    `from_room/to_room/reason`.
  - `reschedule(session, jalaliDate, start, end, ?Room, reason, by)`: فقط برای
    جلسهٔ تاریخ‌دار؛ الگوی هفتگی پیام روشن می‌گیرد. تعارض اتاق در تاریخ تازه با
    نادیده‌گرفتن خود جلسه؛ ردیف `Reschedule` با از/به تاریخ و ساعت و دلیل.
- صفحهٔ `/schedule/sessions` (`schedule.sessions`، کامپوننت
  `pages::schedule.sessions.index`، نقش‌های `admin,deputy,teacher`، لینک از
  سربرگ تقویم): انتخاب دوره (دبیر فقط دوره‌های خودش)، فهرست اتاق‌ها، فهرست
  جلسه‌ها با نشان جبرانی/هفتگی، اتاق و تاریخچه، مودال‌های جلسهٔ جبرانی، تغییر
  اتاق، تغییر زمان و اتاق تازه. مدیریت اتاق‌ها (ساخت/ویرایش/فعال‌غیرفعال) فقط
  مدیر/معاون؛ دبیر روی دورهٔ دیگری ۴۰۳ می‌گیرد.
- تست‌ها: `tests/Feature/SessionSchedulingTest.php` (۱۲ تست، ۷۱ assert) — نقش‌ها،
  ساخت جبرانی با تاریخ شمسی و تاریخچه، تاریخ/ساعت نامعتبر، تعارض اتاق هفتگی و
  تاریخ‌دار، گنجایش اتاق، تغییر اتاق با دلیل/تعارض/تاریخچه، جابه‌جایی جلسهٔ
  تاریخ‌دار، رد جابه‌جایی هفتگی، تعارض اتاق با `room_id` بدون متن، مدیریت اتاق و
  محدودیت دبیر.
