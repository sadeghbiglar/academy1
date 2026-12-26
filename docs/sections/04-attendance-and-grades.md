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
