# بخش ۷: تنظیمات، تقویم رسمی و دسترسی

## هدف
اطلاعات پایهٔ آموزشگاه، بازهٔ واقعی سال/ترم تحصیلی، تعطیلات رسمی،
نقش‌ها و مجوزها، و پشتیبان‌گیری از پایگاه داده.

## تنظیمات (`Setting`)
مدل `Setting` یک جدول کلید–مقدار است؛ ثابت‌های کلیدها در خود مدل تعریف
شده‌اند: `ACADEMY_NAME`, `ACADEMY_PHONE`, `ACADEMY_ADDRESS`, `ACADEMY_LOGO`,
`ATTENDANCE_WARNING`, `CURRENCY`, `TAX_PERCENT`, `INVOICE_NEXT_NUMBER`,
`ACADEMIC_YEAR`, `TERM`, `BACKUP_PATH`, `BACKUP_KEEP`.

`ACADEMIC_YEAR` و `TERM` فقط **رشتهٔ سربرگ چاپ**اند و بازهٔ تاریخی نیستند؛
مستند مدل هم تصریح می‌کند که بازهٔ واقعی در جدول جداگانه نگه داشته می‌شود.

## سال/ترم تحصیلی (#66)
جدول `academic_terms` (`name`, `starts_on`, `ends_on`, `is_current`):

- ورود شمسی با `jalali-date-picker`، ذخیره میلادی (R1) و نمایش شمسی با
  ارقام فارسی (`jalaliRange()`).
- قواعد داخل مدل است، نه در ویو: پایان پیش از شروع ممنوع، هم‌پوشانی ممنوع،
  و `makeCurrent()` در یک تراکنش فقط یک ترم جاری می‌گذارد.
- وضعیت «جاری/آینده/پایان‌یافته» (`statusLabel`) از روی خودِ تاریخ
  محاسبه می‌شود، نه فلگ دستی.

## تعطیلات رسمی (#65)
جدول `holidays` (`name`, `observed_on` یکتا):

- کارت «تعطیلات رسمی» در صفحهٔ تنظیمات بیرون از فرمِ تنظیمات قرار دارد
  تا دکمه‌هایش فرم اصلی را submit نکنند.
- تکرار تاریخ به‌جای استثنای خام، پیام فارسی در همان فرم می‌دهد.
- `CalendarBuilder::grid` تعطیل ماه را با `Holiday::mapBetween` و
  `whereDate()` می‌آورد؛ تقویم خانهٔ آن روز را با نشان «تعطیل» مشخص
  می‌کند ولی جلسه را پاک نمی‌کند.
- **جمعه** جدول جدا لازم ندارد: شبکهٔ هفتگی از شنبه شروع می‌شود و جمعه
  ستون آخر است.

## نقش‌ها و دسترسی
`App\Enums\Role` و `App\Enums\Section` منبع واحدِ «چه بخشی هست و چه کسی
می‌تواند ببیند»اند. مسیرها در `routes/web.php` با `role:` محافظت می‌شوند و
عملیات حساس در Livewire با `canSee(Section::X)` بررسی می‌شوند:

| نقش | دسترسی کلی |
|---|---|
| `admin` | همهٔ بخش‌ها |
| `deputy` | اساتید، دوره‌ها، تقویم، حضور، نمره، حقوق، تنظیمات (نه مالی) |
| `finance` | فاکتورها، پرداخت‌ها، گزارش مالی و سود و زیان |
| `reception` | ثبت‌نام، فهرست دوره‌ها، فاکتور اولیه |
| `teacher` | «کلاس‌های من»، حضور، نمره، ساعت کارکرد |

`activity_logs` با IP و مقدار قبل/بعد هر تغییر حساس را نگه می‌دارد
(`ActivityLogTest`).

## بازیابی رمز عبور و سیاست ورود (#82)
- جدول `password_reset_tokens` (در migration اولیهٔ `users`) + جریان
  `Password::sendResetLink` / `Password::reset` با توکن هش‌شده و یک‌بارمصرف.
- مسیرها (گروه `guest`): `GET/POST /forgot-password` (`password.request`،
  `password.email`) و `GET /reset-password/{token}` (`password.reset`) و
  `POST /reset-password` (`password.update`).
- `App\Notifications\ResetPasswordNotification` با متن فارسی و لینک
  `password.reset`؛ مدت اعتبار `auth.passwords.users.expire` = ۶۰ دقیقه.
  پاسخ درخواست برای ایمیل موجود و ناموجود یکسان است (عدم افشای ایمیل‌ها) و
  درخواست پیاپی با پیام فارسی throttle می‌شود.
- `App\Rules\StrongPassword`: حداقل ۸ کاراکتر و ترکیب حرف و رقم — در ایجاد/ویرایش
  کاربر (`/users`)، تغییر رمز موقت (`/password/change`) و بازنشانی اعمال است.
- محدودیت تلاش ورود (از قبل): ۵ تلاش ناموفق برای هر `email|ip`، پنجرهٔ ۳۰۰ ثانیه
  با پیام فارسیِ باقی‌ماندهٔ زمان.
- پس از بازنشانی، `must_change_password` صفرو `remember_token` تازه می‌شود؛
  تست‌ها: `tests/Feature/PasswordResetTest.php`.

## نقش «کارمند» (#87)
- `Role::Staff = 'staff'` با برچسب «کارمند»: بخش‌های `dashboard`، `students`،
  `courses`، `enrollments`، `finance`، `profile`.
- در `routes/web.php` کنار `reception` در مسیرهای دانش‌آموزان، دوره‌ها،
  ثبت‌نام‌ها و مالی/فاکتورها/گزارش وصولی مجاز است؛ به نمره، حضور، اساتید،
  گزارش‌های مدیریتی، تنظیمات و کاربران دسترسی ندارد (۴۰۳).
- `database/factories/UserFactory` با `role(Role::Staff)` پشتیبانی می‌شود؛
  تست‌ها در `tests/Feature/StaffRoleTest.php`.

## سوپر ادمین و مرز اختیارات مدیران (#85)
- `Role::SuperAdmin` (برچسب «سوپر ادمین») بالاتر از `Admin` است: همهٔ بخش‌ها را
  می‌بیند و از `EnsureUserHasRole` در همهٔ مسیرهای `role:...` عبور می‌کند.
- فقط سوپر ادمین می‌تواند حساب `admin`/`super_admin` بسازد، ویرایش کند،
  غیرفعال کند یا حذف کند — مدیر عادی این گزینه‌ها را حتی در فرم نمی‌بیند
  (`User.end:roleOptions`).
- محافظت‌ها: آخرین حساب مدیریتی (`admin`+`super_admin`) و آخرین سوپر ادمین
  قابل حذف/غیرفعال‌سازی/تغییر نقش نیستند؛ ویرایش حساب خود هر کسی آزاد است.
- `DatabaseSeeder` حساب `admin@academy.test` را «سوپر ادمین» می‌سازد و یک
  نمونهٔ `admin` هم دارد.

## کاربران و رمز موقت (#84، #77)
صفحهٔ `/users` (`resources/views/pages/users/⚡index.blade.php`) جای دموی
maryUI («Mary» و «Giovanna») را گرفت و فقط برای `admin` باز است:

- جستجو، فیلتر نقش/وضعیت، ایجاد/ویرایش، فعال/غیرفعال‌سازی، صدور رمز موقت و
  حذف با تأیید؛ آخرین حساب مدیر و حسابِ خودِ کاربر محافظت‌شده‌اند.
- `App\Support\TempPassword`: اگر هنگام ایجاد کاربر رمز خالی بماند، رمز
  ۱۰ کاراکتری حرف+عدد صادر و **تنها یک بار** به مدیر نشان داده می‌شود؛ در
  دیتابیس فقط هش آن می‌ماند و `must_change_password` روشن می‌شود.
- `EnsurePasswordChanged` (alias `must-change-password`) روی گروه مسیرهای
  نیازمند ورود: حساب دارای رمز موقت تا پیش از تغییر رمز فقط به
  `/password/change` می‌تواند برسد. `AuthController::login` هم مستقیماً به
  همان صفحه هدایت می‌کند.
- `password_changed_at` زمان تعیین رمز دائمی را نگه می‌دارد.
- **عکس پروفایل (#76)**: ستون `avatar_path` و بارگذاری JPG/PNG/WebP تا ۲MB
  در صفحهٔ `/profile`؛ فایل در `public/avatars` ذخیره و با جایگزینی/حذف،
  عکس پیشین پاک می‌شود؛ بدون عکس، حرف نخست نام نمایش داده می‌شود.

## پشتیبان‌گیری
مسیر و تعداد نسخه‌های نگه‌داشته‌شده در `Setting::BACKUP_PATH` و
`Setting::BACKUP_KEEP` (پیش‌فرض ۱۴) تنظیم می‌شوند؛ جزئیات در
[پشتیبان‌گیری و بازیابی](../backup-restore.md).

## تست‌ها
`SettingsPageTest`, `AcademicTermTest`, `HolidayTest`, `RoleAccessTest`,
`NavigationTest`, `ActivityLogTest`, `DatabaseBackupTest`, `DashboardPageTest`.

## باقی‌مانده

## تنظیمات پیامک و واتساپ (#72)
صفحهٔ `/settings/messaging` (`settings.messaging`، کامپوننت
`pages::settings.messaging`) با مجوز `role:admin` — فقط مدیر می‌تواند کلید
درگاه را بخواند/بنویسد؛ اکشن‌های کامپوننت هم `canSee(Section::Settings)` چک
می‌کنند و مسیرهای تنظیمات عمومی کلید را نشان نمی‌دهند.

### کلیدها در `settings` (گروه `messaging`)
`messaging.provider` (`App\Enums\MessagingProvider`: none/kavenegar/ghasedak/webhook)،
`messaging.mode` (`App\Enums\MessagingMode`: log/http)، `messaging.api_key`،
`messaging.sender`، `messaging.webhook_url`، `messaging.sms_enabled`،
`messaging.whatsapp_enabled`، `messaging.last_test_at`،
`messaging.last_test_result`. مدل `Setting` کمک‌روش‌های مربوط و
`maskedMessagingApiKey()` («••••••XXXX») را فراهم می‌کند؛ کلید کامل هرگز در HTML
یا لاگ فاش نمی‌شود.

### سرویس `App\Services\MessagingGateway`
- `status()`: وضعیت اتصال، سرویس، حالت، وجود کلید، کانال‌های فعال و آخرین
  آزمایش (تاریخ شمسی) را برمی‌گرداند.
- `send($to, $message, $channel)`: اعتبارسنجی موبایل ایران با ارقام فارسی،
  بررسی فعال‌بودن کانال و درگاه. حالت **log** (پیش‌فرض) پیام را بدون تماس
  بیرونی در لاگ ثبت می‌کند تا آزمایش ایمن و رایگان باشد؛ حالت **http** با کلید
  API به پاسخ Kavenegar/Ghasedak/Webhook می‌رود و خطاهای شبکه/کد ناموفق را به
  پیام فارسی تبدیل می‌کند.
- `sendTest()`: ارسال آزمایشی + ثبت تاریخ و نتیجه در `settings`.

### تست
`tests/Feature/MessagingSettingsTest.php` (۷ تست، ۴۸ assert): مجوزها، ذخیره و
عدم نشت کلید، حفظ کلید قبلی در صورت خالی‌ماندن فیلد، آزمایشی در حالت log و
ثبت لاگ بدون کلید، رد شماره/کانال/کلید نامعتبر، ارسال واقعی با `Http::fakeSequence`
و ثبت وضعیت اتصال.

## پایه‌ها و مقاطع تحصیلی (#94 — بخش ۲ اطلاعات پایه)
- جدول `grade_levels` با `name`، `code` **یکتا** (`A-Za-z0-9_-`)، `sort_order`
  و `is_active` و مدل `App\Models\GradeLevel`؛ اعتبارسنجی در مدل: نام و کد الزامی،
  عدم تکرار نام/کد، ترتیب غیرمنفی، نرمال‌سازی فاصله‌ها. `scopeOrdered()` و
  `scopeActive()` ترتیب و گزینه‌های فعال را یکسان نگه می‌دارند.
- ستون `grade_level_id` (nullable FK با `nullOnDelete`) روی `subjects` و
  `courses` به همراه رابطهٔ `gradeLevel()` و افزودن به `fillable`؛ حذف پایهٔ
  متصل ممنوع است (به‌جای حذف، غیرفعال‌سازی)، تا اتصال درس/دوره بی‌صدا قطع نشود.
  درس/دورهٔ بدون `grade_level_id` معتبر می‌ماند.
- صفحهٔ `/settings/grade-levels` (`settings.grade-levels`، کامپوننت
  `pages::settings.grade-levels`) با مجوز `role:admin`: ایجاد، ویرایش، ترتیب،
  فعال/غیرفعال‌سازی و حذف پایه‌ها؛ لینک از صفحهٔ تنظیمات.
- فهرست دوره‌ها ستون «پایه» و فیلتر «پایه» دارد: پایهٔ دوره وگرنه پایهٔ درسش
  نمایش/فیلتر می‌شود (`pages::courses.index`؛ فرم ایجاد/ویرایش دوره هم فیلد
  اختیاری «پایه» گرفت). گزینه‌های فیلتر فقط پایه‌های فعال‌اند.
- **پایهٔ دانش‌آموز** (`#98`): ستون `grade_level_id` روی `students` (nullable FK
  با `nullOnDelete`، نه `student_profiles` — پروندهٔ آموزشی اختیاری است و واجدیت
  ثبت‌نام باید برای همهٔ دانش‌آموزان کار کند). فرم ایجاد/ویرایش دانش‌آموز فیلد
  انتخاب «پایهٔ تحصیلی» دارد، فهرست دانش‌آموزان ستون و فیلتر «پایه»، و پروندهٔ
  دانش‌آموز نام پایه را نشان می‌دهد؛ بدون پایه «—» می‌آید. مجوز همان مسیر
  `/students` است (`role:admin,deputy,finance,staff,reception`).
- `EnrollmentEligibility` پایهٔ مؤثر دوره (پایهٔ خود دوره، وگرنه پایهٔ درسش) را با
  پایهٔ دانش‌آموز مقایسه می‌کند و دلیل `grade_mismatch` با پیام «این دوره برای
  پایهٔ ... نیست.» می‌دهد. دو شکل داده به هم وصل می‌شوند: اگر هر دو `grade_level_id`
  داشته باشند شناسه‌شان مقایسه می‌شود، و اگر یک طرف legacy باشد (`subjects.grade_level`
  عدد خام) با `grade_levels.code` پل می‌خورد. دانش‌آموزِ بدون پایه یا درسِ بدون
  پایه هرگز رد نمی‌شوند — نبودِ داده یعنی «معلوم نیست»، نه «اشتباه است».
  پارامتر قدیمی `forStudent($student, gradeLevel: 12)` همچنان حرف اول را می‌زند.
- تست: `tests/Feature/GradeLevelTest.php` (۹ تست، ۶۸ assert) — schema، اعتبارسنجی
  مدل، روابط، مجوز تنظیمات، CRUD/ترتیب/فعال‌سازی، جلوگیری از حذف متصل، فیلتر و
  نمایش فهرست دوره‌ها و ایجاد دورهٔ پایه‌دار. `tests/Feature/StudentGradeLevelTest.php`
  (۱۱ تست) ستون، رابطه، فرم، فیلتر و نمایش پایهٔ دانش‌آموز را می‌سنجد و
  `EnrollmentEligibilityTest` مقایسهٔ پایهٔ دانش‌آموز با دوره را.
