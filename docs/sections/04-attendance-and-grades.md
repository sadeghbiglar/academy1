# بخش ۴: حضور و غیاب و نمره

## هدف
ثبت حضور روزانهٔ دانش‌آموزان در جلسات، ثبت نمره در انواع مختلف و محاسبهٔ
میانگین وزنی و رتبه‌بندی.

## مدل‌ها و جدول‌ها
- `Attendance` (`class_session_id`, `student_id`, `status`) با کلید یکتای
  `(class_session_id, student_id)`؛ وضعیت‌ها از `AttendanceStatus`:
  `present`, `absent`, `late`, `excused`.
- `Grade` (`student_id`, `course_id`, `user_id`, `type`, `title`, `score`,
  `max_score`, `graded_at`)؛ انواع `GradeType`: تکلیف، آزمون کوتاه،
  میان‌ترم، پایان‌ترم، مستمر.

## مسیرها
| مسیر | نام | مجوز |
|---|---|---|
| `/attendance` | `attendance.index` | `admin,deputy,teacher` |

برگهٔ حضور (`attendance/⚡index.blade.php`) بر اساس جلسه/تاریخ شمسی، فهرست
دانش‌آموزان همان دوره را می‌آورد و وضعیت هرکدام را ثبت یا اصلاح می‌کند.

## محاسبات
- `App\Services\AcademicReport`: سیاست هشدار حضور (`Setting::ATTENDANCE_WARNING`)
  و نرخ حضور هر دانش‌آموز در یک بازه.
- `App\Services\WeightedAverage`: میانگین وزنی نمره و رتبه‌بندی؛ وزن انواع
  نمره در این سرویس است، نه پراکنده در ویوها.
- نمایش نمره و درصد با ارقام فارسی (`to_persian_digits`) است.

## قواعد مهم
- جلسهٔ **الگوی هفتگی** تا تاریخ مشخص نشود، برایش حضور ثبت معنا ندارد؛
  `OperationsSeeder` فقط جلسات تاریخ‌دارِ گذشته را تغذیه می‌کند.
- ثبت‌نام در دوره پیش‌نیاز حضور و نمره است؛ `CourseEnrollment` وضعیت
  `confirmed` دارد و `EnrollmentEligibilityTest` قواعد وابسته را می‌سنجد.

## تست‌ها
`AttendanceTest`, `AttendanceSheetTest`, `GradeTest`, `AcademicReportTest`,
`EnrollmentTest`, `EnrollmentEligibilityTest`, `TranscriptTest`,
`CourseTranscriptTest`, `AcademyFlowTest`.

## باقی‌مانده
- **#67 حضور و غیاب اساتید** (جدا از حضور دانش‌آموزان).
- **#68 ارزیابی عملکرد استاد**.

## پیگیری غیبت‌های زیر آستانه و ثبت اقدام (#95)
- صفحهٔ `/attendance/follow-ups` (`attendance.follow-ups`، کامپوننت
  `pages::attendance.follow-ups`، مجوز `role:admin,deputy,teacher`) فهرست
  ردیف‌های (دانش‌آموز، دوره) را نشان می‌دهد که درصد حضورشان با
  `Attendance::attendanceRateFor` زیر آستانهٔ `AttendanceThreshold`
  (تنظیم `attendance.warning_below`؛ بحرانی زیر ۶۵٪) است: درصد حضور، تعداد
  غیبت‌های `absent`، برچسب سطح («حضور زیر آستانه»/«غیبت بیش از حد»)، آخرین
  اقدام و شمار اقدام‌ها. فیلتر دوره و جست‌وجوی نام/کد ملی دارد.
- جدول `attendance_follow_ups` (`student_id`, `course_id nullable`,
  `created_by`, `action_type`, `note`, `followed_up_at` date) با مدل
  `AttendanceFollowUp` و enum `FollowUpAction` (تماس/پیام/جلسه/اخطار)؛
  `course_id` خالی یعنی اقدام عمومی دربارهٔ دانش‌آموز که در تاریخچهٔ همهٔ
  دوره‌ها دیده می‌شود. مدل یادداشت خالی و تاریخ آینده را رد می‌کند.
- ثبت اقدام از مودال فرم: نوع اقدام، **تاریخ شمسی** (با `ValidJalaliDate`؛ در
  DB میلادی)، یادداشت؛ `created_by` کاربر جاری و هر ثبت در `activity_logs`
  می‌آید. تاریخچهٔ اقدام‌ها در مودال جداگانه برای هر دانش‌آموز (همراه اقدام‌های
  عمومی، جدیدترین اول).
- مجوز: **دبیر فقط دوره‌های خودش** را در فهرست می‌بیند (`teacher_id` در کوئری)
  و فقط برای همان دوره‌ها می‌تواند اقدام ثبت کند؛ تلاش برای دورهٔ دیگر ۴۰۳ است
  (`AttendanceFollowUpService::record`). نقش‌های مالی/پذیرش/کارمند/دانش‌آموز به
  صفحه دسترسی ندارند. لینک صفحه در سربرگ حضور و غیاب روزانه برای نقش‌های مجاز.
- تست: `tests/Feature/AttendanceFollowUpTest.php` (۷ تست، ۶۲ assert) — فهرست و
  سطح هشدار، ثبت اقدام و تاریخ شمسی/لاگ، اعتبارسنجی (یادداشت خالی، تاریخ
  میلادی/آینده، اقدام ناشناخته)، تاریخچه و اقدام عمومی، محدودیت دبیر، نقش‌ها،
  فیلتر/جست‌وجو.
