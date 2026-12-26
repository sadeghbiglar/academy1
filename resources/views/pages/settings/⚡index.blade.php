<?php

use App\Enums\Section;
use App\Models\AcademicTerm;
use App\Models\Holiday;
use App\Models\Setting;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/**
 * تنظیمات آموزشگاه و مالی (شماره 63).
 *
 * نشانی/لوگو، واحد پول، درصد مالیات، شمارهٔ فاکتور بعدی و سال/ترم جاری —
 * همه از این صفحه خوانده می‌شوند و به سربرگ چاپ می‌روند. به همین دلیل
 * ذخیره باید قابل اعتبارسنجی باشد: واحد پول و درصد مالیات روی سندِ مالی
 * خانواده اثر می‌گذارند.
 *
 * مجوز در لایه route اعمال شده (`role:admin`)؛ این‌جا دوباره چک می‌شود چون
 * متد save از جاوااسکریپت هم صدا زده می‌شود و امنیت نباید به رندر view
 * وابسته باشد.
 */
new #[Layout('layouts::academy')]
class extends Component
{
    use Toast;
    use WithFileUploads;

    public string $title = 'تنظیمات آموزشگاه';

    public string $academyName = '';

    public string $academyAddress = '';

    public string $academyPhone = '';

    /**
     * لوگو هنگام آپلود. باید untyped بماند تا Livewire بتواند فایل موقت را
     * در property بنشاند؛ مسیرِ ذخیره‌شده در Setting::ACADEMY_LOGO نگه داشته
     * می‌شود نه در همین property.
     *
     * @var \Illuminate\Http\UploadedFile|string|null
     */
    public $logo = null;

    public string $currency = 'تومان';

    /** همیشه لاتین در property؛ کاربر فارسی تایپ می‌کند و normalize می‌شود. */
    public string $taxPercent = '0';

    /** رقمِ شمارهٔ بعدی، بدون پیشوند IN-. خالی یعنی دست نزدن به تنظیم فعلی. */
    public string $invoiceNext = '';

    public string $academicYear = '';

    // ── بازهٔ سال/ترم تحصیلی ───────────────────────────────
    // این‌ها برای جدول ترم‌ها هستند (issue #66)، نه برای سربرگ چاپ:
    // `academicYear`/`term` بالا فقط رشتهٔ نمایشی‌اند و هیچ‌جا با تاریخ
    // مقایسه نمی‌شوند. بازهٔ واقعی اینجا ثبت می‌شود.

    public string $termName = '';

    /** میلادی ISO؛ نمایش و ورود شمسی است (R2). */
    public string $termStart = '';

    public string $termEnd = '';

    // ── تعطیلات رسمی (issue #65) ───────────────────────────

    public string $holidayName = '';

    /** میلادی ISO؛ نمایش و ورود شمسی است (R2). */
    public string $holidayDate = '';

    public string $term = '';

    /** مسیر پوشهٔ پشتیبان — مسیر مطلق سرور، فقط دست مدیر. */
    public string $backupPath = '';

    /** همیشه لاتین در property؛ کاربر فارسی تایپ می‌کند و normalize می‌شود. */
    public string $backupKeep = '';

    public function mount(): void
    {
        $this->academyName = Setting::get(Setting::ACADEMY_NAME) ?? '';
        $this->academyAddress = Setting::get(Setting::ACADEMY_ADDRESS) ?? '';
        $this->academyPhone = Setting::get(Setting::ACADEMY_PHONE) ?? '';
        $this->currency = Setting::currency();
        $this->taxPercent = to_persian_digits((string) Setting::taxPercent());

        $next = Setting::invoiceNextNumber();
        $this->invoiceNext = $next === null ? '' : to_persian_digits((string) $next);

        $this->academicYear = Setting::academicYear() ?? '';
        $this->term = Setting::term() ?? '';

        $this->backupPath = Setting::backupPath();
        $this->backupKeep = to_persian_digits((string) Setting::backupKeep());
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        // «۹» و «۵۰۰» باید پیش از اعتبارسنجی عدد شوند، نه بعد از آن؛
        // وگرنه قاعده روی ورودیِ خامِ فارسی اجرا می‌شود و رد می‌شود (R3).
        $this->normalizeNumbers();

        $data = $this->validate([
            'academyName' => ['required', 'string', 'max:120'],
            'academyAddress' => ['nullable', 'string', 'max:255'],
            'academyPhone' => ['nullable', 'string', 'max:25'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'currency' => ['required', 'string', 'max:20'],
            'taxPercent' => ['required', 'numeric', 'between:0,100'],
            'invoiceNext' => ['nullable', 'integer', 'min:1'],
            'academicYear' => ['required', 'string', 'max:30'],
            'term' => ['required', 'string', 'max:20'],
            'backupPath' => ['required', 'string', 'max:255'],
            'backupKeep' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        Setting::put(Setting::ACADEMY_NAME, $data['academyName'], 'general');
        Setting::put(Setting::ACADEMY_ADDRESS, $data['academyAddress'] ?: null, 'general');
        Setting::put(Setting::ACADEMY_PHONE, $data['academyPhone'] ?: null, 'general');
        Setting::put(Setting::CURRENCY, $data['currency'], 'finance');
        Setting::put(Setting::TAX_PERCENT, (string) $data['taxPercent'], 'finance');
        Setting::put(Setting::ACADEMIC_YEAR, $data['academicYear'], 'academic');
        Setting::put(Setting::TERM, $data['term'], 'academic');
        Setting::put(Setting::BACKUP_PATH, $data['backupPath'], 'system');
        Setting::put(Setting::BACKUP_KEEP, (string) (int) $data['backupKeep'], 'system');

        // خالی یعنی مدیر به شمارهٔ فاکتور دست نزده؛ تنظیم قبلی پاک نمی‌شود
        if (filled($data['invoiceNext'])) {
            Setting::put(Setting::INVOICE_NEXT_NUMBER, (string) $data['invoiceNext'], 'finance');
        }

        if ($this->logo !== null) {
            $this->storeLogo();
        }

        $this->success('تنظیمات ذخیره شد.', position: 'toast-bottom');
    }

    /** ورودی عددی فارسی → لاتین؛ غیرعدد همان می‌ماند تا قاعده ردش کند. */
    private function normalizeNumbers(): void
    {
        $tax = parse_number($this->taxPercent);
        $this->taxPercent = $tax === null ? trim($this->taxPercent) : (string) $tax;

        $next = parse_number($this->invoiceNext);
        $this->invoiceNext = $next === null
            ? trim($this->invoiceNext)
            : (string) (int) round($next);

        $keep = parse_number($this->backupKeep);
        $this->backupKeep = $keep === null
            ? trim($this->backupKeep)
            : (string) (int) round($keep);
    }

    // ── ترم‌های تحصیلی (issue #66) ─────────────────────────

    public function saveTerm(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $data = $this->validate([
            'termName' => ['required', 'string', 'max:60'],
            // فرمت ISO؛ قاعدهٔ date هر چیزی را که strtotime قبول کند می‌پذیرد
            'termStart' => ['required', 'date_format:Y-m-d'],
            'termEnd' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            AcademicTerm::create([
                'name' => $data['termName'],
                'starts_on' => $data['termStart'],
                'ends_on' => $data['termEnd'],
            ]);
        } catch (ValidationException $e) {
            // قواعد بازه (پایان پیش از شروع، هم‌پوشانی) داخل مدل است تا هر
            // مسیرِ دیگری هم همان را رعایت کند؛ کلیدش اما به نامِ فرم نمی‌خورد،
            // پس این‌جا به `termName` نگاشت می‌شود تا پیام زیر فرم دیده شود.
            // errors() آرایهٔ کلیددار است؛ spread روی کلیدهای رشته‌ای به
            // named argument تبدیل می‌شود و array_merge خطا می‌دهد.
            $this->addError('termName', collect($e->errors())->flatten()->implode(' '));

            return;
        }

        $this->reset(['termName', 'termStart', 'termEnd']);
        $this->success('ترم ثبت شد.', position: 'toast-bottom');
    }

    public function makeCurrentTerm(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $term = AcademicTerm::find($id);

        if ($term === null) {
            $this->error('ترم پیدا نشد.', position: 'toast-bottom');

            return;
        }

        $term->makeCurrent();
        $this->success('ترم جاری عوض شد.', position: 'toast-bottom');
    }

    public function deleteTerm(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        AcademicTerm::find($id)?->delete();
        $this->success('ترم حذف شد.', position: 'toast-bottom');
    }

    // ── تعطیلات رسمی (issue #65) ───────────────────────────

    public function saveHoliday(): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        $data = $this->validate([
            'holidayName' => ['required', 'string', 'max:80'],
            'holidayDate' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            Holiday::create([
                'name' => $data['holidayName'],
                'observed_on' => $data['holidayDate'],
            ]);
        } catch (QueryException $e) {
            // تاریخ تکراری به‌جای استثنای خام، پیام فارسی در همان فرم
            $this->addError('holidayDate', 'تعطیلی روی این تاریخ قبلاً ثبت شده است.');

            return;
        }

        $this->reset(['holidayName', 'holidayDate']);
        $this->success('تعطیل ثبت شد.', position: 'toast-bottom');
    }

    public function deleteHoliday(int $id): void
    {
        abort_unless(auth()->user()?->canSee(Section::Settings), 403);

        Holiday::find($id)?->delete();
        $this->success('تعطیل حذف شد.', position: 'toast-bottom');
    }

    /**
     * لوگو در public/logo ذخیره می‌شود، نه storage: سربرگ چاپ و خروجی PDF
     * هر دو با public_path() دنبالش می‌گردند (ExportService::logoUrl)، و
     * symlink عمومی در این پروژه وجود ندارد.
     */
    private function storeLogo(): void
    {
        $extension = strtolower($this->logo->getClientOriginalExtension() ?: 'png');
        $directory = public_path('logo');
        $target = $directory.'/academy-logo.'.$extension;

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            $this->addError('logo', 'پوشهٔ لوگو ساخته نشد؛ لوگو ذخیره نشد.');

            return;
        }

        // نسخهٔ قبلی با هر پسوندی پاک می‌شود تا لوگوی کهنه پس از آپلودِ
        // جدید روی اسناد چاپ نماند.
        foreach (glob($directory.'/academy-logo.*') ?: [] as $old) {
            @unlink($old);
        }

        // move() اینجا کار نمی‌کند: فایلِ Livewire فایل آپلودِ HTTP نیست و
        // move_uploaded_file روی آن شکست می‌خورد. خواندن از فایل موقتِ
        // Livewire و نوشتن مستقیم، همان کاری است که store() می‌کند.
        if (file_put_contents($target, $this->logo->get()) === false) {
            $this->addError('logo', 'لوگو ذخیره نشد؛ دوباره تلاش کنید.');

            return;
        }

        Setting::put(Setting::ACADEMY_LOGO, 'logo/academy-logo.'.$extension, 'general');
    }

    public function render()
    {
        return view('pages.settings.index', [
            // جدیدترین بازه بالا؛ جاری‌ها در هر حال دیده می‌شوند
            'terms' => AcademicTerm::query()->latestFirst()->get(),
            'holidays' => Holiday::query()->orderBy('observed_on')->get(),
        ]);
    }
}

?>
