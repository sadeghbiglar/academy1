<?php

namespace App\Livewire;

use App\Enums\PaymentMethod;
use App\Enums\Section;
use App\Models\Invoice;
use App\Models\Payment;
use Livewire\Component;

/**
 * فرم «ثبت پرداخت» روی صفحهٔ فاکتور.
 *
 * قبلاً این‌جا `<input type="date">` بود با برچسب «تاریخ پرداخت (میلادی)» —
 * تنها ورودی میلادیِ باقی‌مانده در سامانه و نقضِ مستقیم قاعدهٔ R2. حالا تاریخ
 * از jalali-date-picker می‌آید: property همیشه ISO می‌ماند (برای ذخیره و
 * مرتب‌سازی درست) و کاربر فقط شمسی می‌بیند و تایپ می‌کند.
 *
 * مجوز در لایهٔ route هم اعمال شده (`role:admin,finance,reception`)؛ این‌جا
 * دوباره چک می‌شود چون متد از جاوااسکریپت صدا زده می‌شود و امنیت نباید به
 * رندر view وابسته باشد.
 */
class PaymentForm extends Component
{
    public int $invoiceId = 0;

    /** همیشه لاتین؛ کاربر ارقام فارسی تایپ می‌کند و normalize می‌شود (R3). */
    public string $amount = '';

    public string $method = PaymentMethod::Cash->value;

    /** میلادی ISO — تبدیل به شمسی کار خودِ pickers است. */
    public string $paidAt = '';

    public string $reference = '';

    public function mount(Invoice $invoice): void
    {
        $this->invoiceId = $invoice->id;
        $this->paidAt = today()->toDateString();

        // مبلغ پیش‌فرض، همان چیزی است که خانواده معمولاً می‌پردازد؛ قبلاً هم
        // همین‌طور بود و پر کردن دستیِ هر بار فقط جاافتادن مبلغ را ساده می‌کرد.
        $remaining = $invoice->remaining();
        $this->amount = $remaining > 0 ? (string) $remaining : '';
    }

    protected function rules(): array
    {
        $methods = implode(',', array_map(fn (PaymentMethod $m) => $m->value, PaymentMethod::cases()));

        return [
            'amount' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', "in:{$methods}"],
            // فرمت ISO، نه صرف «date»: قاعدهٔ date هر رشته‌ای را که strtotime
            // قبول کند می‌پذیرد و 1404/10/05 را هم به‌عنوان تاریخ می‌پذیرد.
            'paidAt' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:60'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Finance), 403);

        // «۲٬۰۰۰٬۰۰۰» باید پیش از اعتبارسنجی عدد شود، نه بعد از آن (R3)
        $this->normalizeNumbers();

        $data = $this->validate();

        $invoice = Invoice::find($this->invoiceId);

        // فاکتور حین باز بودنِ فرم ممکن است بسته یا حذف شده باشد؛ خطای
        // بی‌صدا بهتر از استثناست چون کل کامپوننت را می‌گیرد.
        if ($invoice === null) {
            $this->addError('amount', 'فاکتور پیدا نشد.');

            return;
        }

        if (! $invoice->status->acceptsPayment()) {
            $this->addError('amount', 'این فاکتور در وضعیت فعلی پرداخت نمی‌پذیرد.');

            return;
        }

        Payment::pay(
            $invoice,
            (int) $data['amount'],
            PaymentMethod::from($data['method']),
            $data['paidAt'],
            $data['reference'] ?: null,
            auth()->user(),
        );

        // صفحه باید دوباره ساخته شود تا فهرست پرداخت‌ها، ماندهٔ فاکتور و
        // وضعیتش تازه شود؛ بقیهٔ صفحه Blade است و خودش را refresh نمی‌کند.
        session()->flash('success', 'پرداخت ثبت شد.');

        $this->redirect(route('finance.show', $this->invoiceId), navigate: true);
    }

    /** ورودی عددی فارسی → لاتین؛ غیرعدد همان می‌ماند تا قاعده ردش کند. */
    private function normalizeNumbers(): void
    {
        $amount = parse_number($this->amount);

        $this->amount = $amount === null
            ? trim($this->amount)
            : (string) (int) round($amount);
    }

    public function render()
    {
        return view('livewire.payment-form');
    }
}
