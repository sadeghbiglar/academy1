# بخش ۲: اساتید

## هدف
مدیریت کامل کادر تدریس: ایجاد و ویرایش استاد، پروندهٔ پرسنلی، تخصص‌ها،
سوابق، ارتباط با حساب کاربری دبیر، حقوق و ساعت کارکرد.

## مدل‌ها و جدول‌ها
- `Teacher` (`teachers`): هویت، تماس، رشته و تاریخ استخدام
- `TeacherProfile` (یک‌به‌یک، `cascadeOnDelete`): وضعیت استخدام و اطلاعات پرسنلی
- `TeacherSubject` (پیوند به `Subject`) و `TeacherExperience`
- `Course.teacher_id` (`nullOnDelete`) و `Payroll.teacher_id` (`nullOnDelete`)

## مسیرها
| مسیر | نام | مجوز |
|---|---|---|
| `/teachers` | `teachers.index` | فقط `admin,deputy` |
| `/teachers/attendance` | `teachers.attendance` | فقط `admin,deputy` |
| `/reports/teacher-hours` | `reports.teacher-hours` | `admin,deputy,teacher` |
| `/payrolls` | `payrolls.index` | `admin,deputy` |
| `/payrolls/{payroll}/print` | `payroll.print` | `admin,deputy` |

## رابط کاربری (#5 تا #8)
`resources/views/pages/teachers/⚡index.blade.php` یک کامپوننت تک‌فایلی
Livewire است:

- **ایجاد/ویرایش** در یک مودال؛ `editingTeacherId` تعیین می‌کند عنوان و
  دکمهٔ «ثبت» یا «ذخیرهٔ تغییرات» باشد.
- تاریخ تولد و استخدام از `jalali-date-picker` می‌آیند و ISO ذخیره می‌شوند.
- کد ملی با `IranianNationalCode` + یکتا؛ موبایل با `^09\d{9}$` + یکتا.
  ارقام فارسی کیبورد پیش از اعتبارسنجی با `to_english_digits()` عادی
  می‌شوند؛ در ویرایش، `Rule::unique()->ignore($editingTeacherId)` جلوی
  برخورد با رکورد خودش را می‌گیرد.
- رشتهٔ خالی پیش از ذخیره `null` می‌شود تا به ستون `date` نرود.
- **حذف** فقط با مودال تأیید و هشدار وقتی دوره دارد؛ دوره‌ها می‌مانند و
  `teacher_id` آن‌ها خالی می‌شود.
- **جزئیات** شامل هویت، تخصص (`specialtyLabel`)، سوابق (`experiencesLabel`)،
  وضعیت پرونده، تعداد دوره‌ها و **خلاصهٔ حضور و غیاب** است.

## حضور و غیاب اساتید (#67)
- جدول `teacher_attendances` — مستقل از `attendances` دانش‌آموزان، با یکتایی
  روی (جلسه، استاد). استاد صریح ذخیره می‌شود نه از روی دوره، تا استاد
  جایگزین ثبت شود و عوض‌شدن استادِ دوره سوابق قبلی را به کس دیگری نچسباند.
- `/teachers/attendance` ورقهٔ ثبت است: تاریخ فقط از `jalali-date-picker`،
  جلسه‌های همان روز که استاد دارند، وضعیت هر کدام با پیش‌فرض «حاضر» و
  دکمهٔ «همه حاضر». `updateOrCreate` روی یکتایی، پس اجرای چندباره ردیف
  تکراری نمی‌سازد.
- خلاصهٔ هر استاد در مودال «جزئیات استاد» نمایش داده می‌شود: جلسات
  ثبت‌شده، جلسات حاضر و ساعت حاضر.
- `TeacherAttendance::summaryFor()` و `attendedMinutesByTeacher()` تنها
  منابع محاسبه‌اند؛ view هیچ کوئری مستقیم نمی‌زند.

## قواعد مهم
- حذف استاد نباید Course/Payroll را پاک کند: FKها `nullOnDelete`اند؛
  فقط `teacher_profiles`/`teacher_experiences`/`teacher_subjects`
  `cascadeOnDelete`اند.
- حساب کاربری نقش `teacher` در `DatabaseSeeder` به استادی وصل می‌شود که
  واقعاً دوره دارد، تا «کلاس‌های من» خالی نماند.

## تست‌ها
`TeacherCrudTest` (۱۴ تست), `TeacherIndexTest`, `TeacherModelTest`,
`TeacherRecordTest`, `TeacherUserLinkTest`, `TeacherHoursTest`, `PayrollTest`.

## باقی‌مانده
- **#67 حضور و غیاب اساتید**: فعلاً فقط حضور دانش‌آموزان ثبت می‌شود.
- **#68 ارزیابی عملکرد استاد**: جدول/فرم ارزیابی وجود ندارد.
