# بخش ۵: مالی و حقوق

## هدف
صدور فاکتور شهریه، ثبت پرداخت، قسط و تخفیف، ثبت هزینه‌های آموزشگاه،
محاسبهٔ حقوق اساتید و چاپ رسید و فیش.

## مدل‌ها و جدول‌ها
| مدل | نقش |
|---|---|
| `Invoice` | فاکتور با شمارهٔ یکتا، مبلغ، تخفیف، `payable` و وضعیت (`InvoiceStatus`) |
| `Payment` | پرداخت و سطر معکوس (`reverse`)؛ وضعیت فاکتور از پرداخت حساب می‌شود |
| `Installment` | برنامهٔ اقساط فاکتور |
| `Discount` | تخفیف درصدی/ثابت، با بازهٔ اعتبار و پیش‌نیاز دوره/دانش‌آموز |
| `Expense` | هزینه با دستهٔ `ExpenseCategory` |
| `Payroll` | حقوق ماهانهٔ استاد با اضافه‌کار، بیمه، مالیات و `net` |

## مسیرها
| مسیر | نام | مجوز |
|---|---|---|
| `/finance/invoices` | `finance.index` | `admin,finance,reception` |
| `/finance/invoices/{invoice}` | `finance.show` | همان |
| `/finance/invoices/{invoice}/print` | `finance.invoice.print` | همان |
| `/finance/payments/{payment}/receipt` | `finance.receipt.print` | همان |
| `/payrolls` | `payrolls.index` | `admin,deputy` |
| `/payrolls/{payroll}/print` | `payroll.print` | `admin,deputy` |

## قواعد مهم
- **`Payment::pay(...)` تنها دروازهٔ ثبت پرداخت است**: مبلغ صفر را رد
  می‌کند، برای روش‌های نیازمند شمارهٔ پیگیری الزام می‌گذارد و انتهایش
  `Invoice::syncStatus()` را صدا می‌زند تا وضعیت فاکتور از خود پرداخت
  بیرون بیاید، نه حدس ثبت‌کننده.
- **`Payment::reverse()`** سطر منفی می‌سازد و سطر اصلی را دست‌نخورده می‌گذارد؛
  تاریخچهٔ پرداخت نباید پاک شود.
- **`Payroll::net`** ستونی است که کاربر نمی‌نویسد؛ در هوک `saving` از
  `gross - insurance - tax` حساب می‌شود و منفی بودنش خطاست. دقت: در
  `DatabaseSeeder` چون `WithoutModelEvents`_active است، هوک خاموش است و
  `OperationsSeeder` مقدار `net` را خودش روی مدل می‌گذارد.
- **تاریخ پرداخت** در فرم تنها از `JalaliDatePicker` (Livewire) می‌آید و
  پراپرتی ISO است؛ آخرین `<input type="date">` میلادی پروژه در #64 حذف شد.
- ارقام مبالغ و تاریخ در نمایش فارسی است (`to_persian_digits`,
  `jalali_date_fa`).

## تست‌ها
`InvoiceTest`, `PaymentFormTest`, `InstallmentTest`, `DiscountTest`,
`FinancePageTest`, `BalanceReportTest`, `ProfitAndLossTest`, `PayrollTest`,
`ExportServiceTest`, `AcademyFlowTest`.

## باقی‌مانده
- **#79 ترازنامهٔ جریان نقدی**: سود و زیان به تفکیک ماه هست، ولی جریان
  نقدیِ ورودی/خروجی با موجودی انباشته نداریم.
- **#71 یادآوری پیامکی/واتساپ بدهی** و **#72 تنظیمات پیامک و واتساپ**.

## صفحه‌های مدیریت هزینه‌ها و تخفیف‌ها (#81)
پیش از این `Expense` و `Discount` فقط از طریق seeder/tinker پر می‌شدند؛ حالا دو
صفحهٔ Livewire مالی اضافه شده‌اند (هر دو با `role:admin,finance`):

| مسیر | نام | فایل | امکانات |
|---|---|---|---|
| `/finance/expenses` | `expenses.index` | `resources/views/pages/expenses/⚡index.blade.php` | فهرست با جست‌وجو، فیلتر دسته و بازهٔ شمسی، جمع مبلغ فیلترها، ایجاد/ویرایش با مودال، حذف با تأیید |
| `/finance/discounts` | `discounts.index` | `resources/views/pages/discounts/⚡index.blade.php` | فهرست با جست‌وجو و فیلتر وضعیت (فعال/آیندهٔ/منقضی)، دامنه (همه/دوره/دانش‌آموز)، بازهٔ اعتبار شمسی، ایجاد/ویرایش/حذف با تأیید |

- **هزینه:** تاریخ خرج (شمسی) با `App\Rules\ValidJalaliDate` اعتبارسنجی و با
  `miladi_date()` به میلادی تبدیل و در `spent_at` ذخیره می‌شود؛ ایجاد با
  `Expense::record()` انجام می‌شود تا قواعد مدل (مبلغ مثبت) دوباره نوشته نشوند.
  نمایش در جدول هم شمسی است (`spentAtJalali()`).
- **تخفیف:** `Discount::create/update` قواعد مدل (درصد ≤ ۱۰۰، مقدار مثبت،
  انقضا ≥ شروع) را اجرا می‌کند و `ValidationException` مدل به خطای فرم
  برگردانده می‌شود. مقدار با `DiscountType::applyTo` محاسبه می‌شود و مبلغ
  فاکتورهای قدیمی دست نمی‌خورد.
- **`ValidJalaliDate`:** سال شمسی باید ۱۳۰۰–۱۴۹۹ و تاریخ واقعی باشد؛ ورودی
  میلادی مانند `2026-10-04` رد می‌شود (تبدیل «-» به «/» آن را شبیه شمسی می‌کرد).
- **لینک‌ها:** از سربرگ صفحهٔ مالی (`finance/index.blade.php`) به این دو صفحه و
  متقابلاً بین هزینه‌ها/تخفیف‌ها.
- **تست‌ها:** `tests/Feature/FinanceManagementPagesTest.php` — مجوز نقش‌ها، ثبت
  شمسی/نمایش شمسی و عدم نشت ISO، خطای تاریخ/مبلغ صفر، ویرایش/حذف با تأیید، فیلتر
  دسته/بازه، تخفیف درصدی و ثابت، خطای مدل (۱۲۰٪، بازهٔ برعکس)، فیلتر وضعیت.

## صدور خودکار شهریه (#83)
دوره‌ها حالا می‌توانند الگوی صدور خودکار شهریه داشته باشند؛ فاکتور دستی همچنان
کار می‌کند و پیش‌فرض است.

### روی دوره (`courses`)
- `billing_cycle` (`App\Enums\BillingCycle`): `once` یک‌بار، `monthly` ماهانهٔ
  شمسی، `per_session` جلسه‌ای؛ `null` یعنی صدور خودکار خاموش (فاکتور دستی).
- `billing_installments`: تعداد دوره‌ها/اقساط (۱ تا ۶۰). مبلغ کل `base_fee` است
  و بین دوره‌ها تقسیم می‌شود (باقی‌مانده به آخرین دوره).
- در فرم ایجاد/ویرایش دوره (`pages/courses`) دو فیلد «صدور خودکار شهریه» و
  «تعداد دفعات / دوره‌ها» اضافه شد.

### موتور (`App\Services\TuitionBilling`)
- فقط ثبت‌نام‌های `Confirmed` دوره‌های دارای `billing_cycle` و `base_fee > 0`؛
  ثبت‌نام در آینده یا دوره‌های بدون الگو رد می‌شوند.
- **once:** یک فاکتور کامل «شهریهٔ یک‌بارهٔ دوره» با سررسید تاریخ ثبت‌نام؛ اگر
  `billing_installments > 1` باشد `Installment::plan` با سررسید ماه‌های شمسی
  بعدی برنامهٔ اقساط می‌سازد.
- **monthly:** به تعداد `billing_installments` ماه شمسی از ماه ثبت‌نام؛ سررسید
  هر فاکتور **روز اول ماه شمسی** است و فقط دوره‌های سررسیدشده تا تاریخ ملاک
  صادر می‌شوند (`DateTime` میلادی هرگز برای ماه‌بندی استفاده نمی‌شود).
- **per_session:** هر جلسه هفتگی از تاریخ ثبت‌نام، هر فاکتور با سررسید همان
  هفته و یادداشت «شهریهٔ جلسهٔ N».
- **تکرارپذیری:** کلید `billing_period` روی فاکتور (`once:Y/m`،
  `monthly:Y/m`، `session:N`) پیش از ساخت بررسی می‌شود و ایندکس یکتای
  `(student_id, course_id, billing_period)` در DB دو اجرای هم‌زمان را هم ایمن
  می‌کند؛ `UniqueConstraintViolationException` به‌عنوان «تکراری» شمرده می‌شود.
  فاکتورهای دستی قدیمی `billing_period = null` دارند و بدون محدودیت‌اند.
- هر فاکتور از `Invoice::issue` ساخته می‌شود و در `activity_logs` ثبت می‌گردد.

### زمان‌بندی و دستور
- `academy:issue-tuition {--date=Y/m/d}` (شمسی؛ پیش‌فرض امروز) خروجی «فاکتورهای
  تازه / ردشده‌های تکراری» می‌دهد و تاریخ میلادی را رد می‌کند (همان قاعدهٔ
  `ValidJalaliDate`).
- در `routes/console.php` روزانه ساعت ۰۸:۰۰ با `withoutOverlapping()->onOneServer()`.
- تست‌ها: `tests/Feature/TuitionBillingTest.php` (۸ تست، ۴۰ assert) — هر سه
  الگو، قسطی‌شدن once، ماه شمسی و سررسید اول ماه، جلسه‌ای، نادیده‌گرفتن
  Pending/Waitlisted/Cancelled/بدون الگو، تاریخ آینده، دستور با تاریخ شمسی و
  رد تاریخ میلادی، ذخیره/بارگذاری تنظیمات در فرم دوره.

## دانلود واقعی فایل PDF (شماره 75)
پیش از این «PDF» فقط نمای چاپ مرورگر بود (R4/R5)؛ حالا چهار مسیر فایل PDF
واقعی برمی‌گردانند و دکمهٔ «دانلود فایل PDF» در نوار ابزار تمام viewهای چاپی و
صفحه‌های مربوط قرار گرفت:

| مسیر | نام | مجوز | خروجی |
|---|---|---|---|
| `/finance/invoices/{invoice}/pdf` | `finance.invoice.pdf` | `admin,finance,staff,reception` | `invoice-{number}.pdf` |
| `/finance/payments/{payment}/receipt/pdf` | `finance.receipt.pdf` | همان نقش‌ها | `receipt-{id}.pdf` |
| `/students/{student}/transcript/pdf` | `students.transcript.pdf` | `admin,deputy,teacher` | `transcript-{id}.pdf` |
| `/courses/{course}/transcript/pdf` | `courses.transcript.pdf` | `admin,deputy,teacher` | `course-transcript-{id}.pdf` |

- `App\Services\PdfGenerator`: `dompdf/dompdf` را با `enable_remote=false`،
  `chroot=base_path()` و فونت بسته‌شدهٔ **Vazirmatn** (`resources/fonts/`،
  Regular/Bold + مجوز OFL) اجرا می‌کند؛ `@font-face { src: local(...) }` در
  viewهای چاپی را به مسیر واقعی فونت تبدیل می‌کند تا حروف فارسی در محیط بدون
  فونت سیستمی هم embed شوند (`/FontFile2` در PDF).
- `html()` همچنین `direction: rtl` و مخفی‌کردن `.no-print` را تضمین
  می‌کند تا نوار دکمه‌ها وارد سند نشود؛ `download()` هدرهای
  `Content-Type: application/pdf` و `Content-Disposition: attachment` می‌دهد.
- مجوزها دقیقاً همان مسیرهای چاپ‌اند (دبیر و معاون به فاکتور/رسید، امور مالی و
  پذیرش به کارنامه دسترسی ندارند).
- تست‌ها: `tests/Feature/PdfDownloadTest.php` (۶ تست، ۸۲ assert) — چهار سند،
  هدرها و امضای `%PDF-`، فونت embedشده، مجوزها، لینک‌های ابزار چاپ و جایگزینی
  `@font-face`.

## یادآوری پیامکی و واتساپ بدهی‌ها (#71)
یادآوری سررسید برای فاکتورهای بدهکار (Issued/Partial/Overdue با `due_at` رسیده
و `remaining() > 0`) به **موبایل سرپرست اصلی** ارسال می‌شود:

- **زمان‌بندی روزانه:** `Schedule::command('academy:send-debt-reminders')->dailyAt('09:00')`
  در `routes/console.php`؛ command `academy:send-debt-reminders {--date=}` تاریخ
  شمسی معتبر می‌پذیرد (`ValidJalaliDate`) و تعداد ارسال‌شده/ناموفق/ردشده را
  با ارقام فارسی چاپ می‌کند.
- **ارسال دستی:** دکمهٔ «ارسال پیامک/واتساپ» در صفحهٔ فاکتور
  (`POST /finance/invoices/{invoice}/reminders` → `finance.debt-reminders.store`)
  و «ارسال یادآوری بدهی‌ها» در فهرست مالی
  (`POST /finance/debt-reminders/send-due` → `finance.debt-reminders.send-due`)،
  هر دو با `role:admin,finance,staff,reception`.
- **درگاه پشت interface:** `App\Contracts\MessagingSender` با پیاده‌سازی
  `MessagingGateway` (شماره 72) و اتصال در `AppServiceProvider`; تست‌ها درگاه را
  mock می‌کنند تا هیچ پیام واقعی ارسال نشود. کانال پیش‌فرض: واتساپ اگر فعال
  باشد وگرنه پیامک؛ اگر هیچ کانالی فعال نباشد ارسال رد (skipped) می‌شود.
- **جدول `debt_reminders`:** هر تلاش (موفق/ناموفق/ردشده) با `channel`،
  `recipient` (فقط در DB؛ در UI و لاگ ماسک `0912****6789`)، `message`، `status`،
  `error`، `sent_at` و `sent_by` ثبت می‌شود. اگر سرپرست شماره نداشته باشد ردیف
  «ردشده» با پیام فارسی ثبت می‌شود و درگاه صدا زده نمی‌شود.
- **جلوگیری از تکرار:** در ارسال گروهی، اگر همان فاکتور و همان کانال امروز
  موفقانه یادآوری شده باشد دوباره ارسال نمی‌شود؛ ارسال دستی همیشه انجام می‌شود.
- **لاگ:** `ActivityLog::record($invoice, 'debt_reminder_sent'|'debt_reminder_failed'|…)`
  با گیرندهٔ ماسک‌شده و بدون شمارهٔ کامل.
- تست‌ها: `tests/Feature/DebtReminderTest.php` (۸ تست، ۴۸ assert) — اتصال
  interface، ارسال دستی و پیام فارسی، خطای درگاه، نبود سرپرست، ارسال گروهی و
  idempotency روزانه، command با تاریخ شمسی، مجوزها و تاریخچهٔ فاکتور.
