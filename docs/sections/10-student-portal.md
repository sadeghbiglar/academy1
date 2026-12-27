# بخش ۱۰ — پرتال دانش‌آموز (#86)

حساب دانش‌آموز فقط برای دیدن اطلاعات **خودش** است: نمرات، حضور، مالی و برنامه.
هیچ فهرست مدیریتی در دسترس او نیست و هیچ `student_id` از URL یا payload خوانده نمی‌شود.

## نقش و دسترسی
| موضوع | مقدار |
|---|---|
| نقش | `Role::Student = 'student'` (برچسب «دانش‌آموز») |
| بخش‌های `Role::sections()` | `Dashboard`، `MyPortal` (`my_portal`)، `Profile` |
| اتصال به پرونده | ستون `users.student_id` (nullable، `nullOnDelete`) |
| مسیر | `GET /portal` (`portal.index`) با میان‌ور `role:student` |
| منو | آیتم «پرتال من» (`Section::MyPortal`، مسیر `portal.index`، آیکن 🎓) |

اگر `student_id` حساب `null` باشد (پروندهٔ دانش‌آموزی حذف شده یا حساب بدون پرونده ساخته شده)
`/portal` خطای ۴۰۳ می‌دهد؛ داده‌ای با حدس زدن نمایش داده نمی‌شود.

## کامپوننت و ویو
- `resources/views/pages/portal/⚡index.blade.php` — کامپوننت تک‌فایلی Livewire با
  `#[Computed]` برای `student`، `grades`، `attendances`، `attendanceRate`،
  `averageGrade`، `invoices`، `payments`، `outstanding`، `enrollments`، `sessions`.
- تمام پرس‌وجوها از `auth()->user()->student` شروع می‌شوند:
  `$student->grades()`, `$student->attendances()`, `$student->invoices()`,
  `$student->payments()`, `$student->enrollments()`, `$student->outstanding()`.
- برنامهٔ هفتگی از `ClassSession`های دوره‌های ثبت‌نام‌شده (به‌جز وضعیت `Cancelled`) ساخته می‌شود.
- آمار: ماندهٔ قابل پرداخت، نرخ حضور (درصد رکوردهای `attended()`)، میانگین وزنی نمرات (`percentage()`).

## مدیریت حساب دانش‌آموز
در صفحهٔ `/users` هنگام انتخاب نقش «دانش‌آموز» یک فیلد انتخابی «پروندهٔ دانش‌آموز»
(`student_id` با اعتبارسنجی `required_if:role,student` و `exists:students,id`) ظاهر می‌شود؛
با تغییر نقش به غیر دانش‌آموز، `student_id` پاک می‌شود. رمز اولیه مثل بقیهٔ نقش‌ها
موقت است و کاربر در نخستین ورود به `/password/change` می‌رود.

## تست‌ها
`tests/Feature/StudentPortalTest.php`:
- دسترسی فقط به `dashboard`، `my_portal`، `profile` و ۴۰۳ برای مسیرهای مدیریتی.
- نمایش فقط دادهٔ خود دانش‌آموز و نبود نام/نمره/فاکتور/اتاق دانش‌آموز دیگر در HTML.
- ۴۰۳ برای حساب بدون پرونده و برای پنج نقش مدیریتی/استاد؛ مهمان به `/login` می‌رود.
- ساخت حساب دانش‌آموز با `student_id` اجباری و رمز موقت.
- حذف پرونده، حساب را با `student_id = null` сохраняет (بدون لینک شکسته).

## قرارداد با کلاس‌های دیگر
- `User::student()` (BelongsTo) و `User::isStudent()`.
- `UserFactory::student(?Student $student = null)`.
- `Section::MyPortal` در `Section::cases()`, `label()`, `icon()`, `routeName()`, `menuOrder()`.
