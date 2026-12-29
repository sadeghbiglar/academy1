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

## ارزیابی عملکرد استاد (#68)
### جدول‌ها و مدل‌ها
- `teacher_evaluations` (`App\Models\TeacherEvaluation`): `teacher_id`،
  `evaluator_id` (nullable، `nullOnDelete`)، `evaluated_at` (تاریخ میلادیِ
  برگرفته از ورودی شمسی)، `overall_score` (decimal 4,2 = میانگین اقلام)،
  `summary`. ایندکس `(teacher_id, evaluated_at)`.
- `teacher_evaluation_items` (`App\Models\TeacherEvaluationItem`): پنج معیار
  `App\Enums\EvaluationCriterion` (تسلط علمی، روش تدریس، نظم و وقت‌شناسی،
  ارتباط با دانش‌آموزان، همکاری و مسئولیت‌پذیری) با `score` ۱ تا ۵ و یکتایی
  `(teacher_evaluation_id, criterion)`؛ حذف ارزیابی اقلامش را cascade می‌برد.
- `TeacherEvaluation::record()` در تراکنش همهٔ پنج معیار را الزامی می‌کند،
  نمرهٔ بیرون ۱..۵ را با `ValidationException` رد می‌کند، اقلام را
  `updateOrCreate` می‌کند و `overall_score` را میانگین گرد‌شده (۲ رقم) ذخیره
  می‌کند. `TeacherEvaluationItem::saving` هم مرز ۱..۵ را مستقیم روی مدل
  نگه می‌دارد.
- روی `Teacher`: `evaluations()` تازه‌ترین اول و `averageEvaluationScore()`.

### صفحه و نمایش
- `/teachers/evaluations` با نام `teachers.evaluations`، کامپوننت
  `pages::teachers.evaluations.index`، مجوز `role:admin,deputy` (دبیر ارزیابی
  خودش را نمی‌بیند و ثبت نمی‌کند).
- فرم: انتخاب استاد، تاریخ شمسی (با `ValidJalaliDate`؛ تاریخ میلادی و تاریخ
  آینده رد می‌شود)، پنج معیار با نمرهٔ ۱–۵ و برچسب کیفی (عالی..بسیار ضعیف)،
  خلاصه/بازخورد؛ ارزیاب از کاربر ورودکرده (`auth()->user()`). ویرایش، استاد را
  عوض نمی‌کند و میانگین را بازمحاسبه می‌کند. حذف با تأیید.
- فهرست با فیلتر استاد (تاریخچهٔ همان استاد، تازه‌ترین اول)، آمار تعداد/میانگین/
  اساتید بدون ارزیابی و مودال جزئیات با نمرهٔ هر معیار. تاریخ‌ها فقط شمسی نمایش
  داده می‌شوند.
- `?teacher=` در URL فیلتر استاد را پیش‌پر می‌کند؛ مودال «جزئیات استاد» در صفحهٔ
  اساتید بخش «ارزیابی عملکرد» (میانگین کل، تاریخچهٔ کوتاه) و دکمه‌های «تاریخچه»/
  «ثبت ارزیابی» را نشان می‌دهد.
- تست‌ها: `tests/Feature/TeacherEvaluationTest.php` (۸ تست، ۶۴ assert) — نقش‌ها،
  ثبت با تاریخ شمسی و ارزیاب و نبود نشت تاریخ میلادی، نمرهٔ بیرون بازه/معیار
  خالی/تاریخ میلادی/تاریخ آینده، ویرایش و بازمحاسبهٔ میانگین بدون ردیف تکراری،
  جزئیات و حذف با تأیید، فیلتر و ترتیب تاریخچه، `?teacher=` و نمایش در صفحهٔ استاد،
  مرز نمره و الزام همهٔ معیارها در مدل.
