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
