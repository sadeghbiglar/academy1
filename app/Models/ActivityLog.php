<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * یک رویداد ثبت‌شده روی یک رکورد حساس (مالی یا نمره).
 *
 * جدولِ «چه کسی، چه چیزی را، کی و از کجا عوض کرد» — پاسخ به این پرسش که وقتی
 * خانواده دربارهٔ نمره یا مبلغ شکایت می‌کند، مدرک دست کیست.
 *
 * ذخیرهٔ خام (before/after) کارِ همین مدل است؛ نمایشِ شمسی و فارسی‌سازی
 * اعداد هم اینجا انجام می‌شود چون view نباید تبدیل تاریخ را خودش بکند.
 */
class ActivityLog extends Model
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const DELETED = 'deleted';

    protected $fillable = [
        'user_id',
        'event',
        'subject_type',
        'subject_id',
        'before',
        'after',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * ثبت یک رویداد.
     *
     * @param  array<string, mixed>|null  $before  مقادیر پیش از تغییر (فقط ستون‌های عوض‌شده)
     * @param  array<string, mixed>|null  $after  مقادیر پس از تغییر
     */
    public static function record(Model $subject, string $event, ?array $before, ?array $after): ?self
    {
        // لاگِ لاگ: هر ذخیره نباید دو ردیف بسازد
        if ($subject instanceof self) {
            return null;
        }

        // ذخیرهٔ بدون تغییر رویداد نیست: هر بار باز کردنِ صفحه‌ای که ذخیره
        // دارد نباید یک «ویرایش» بی‌معنا بسازد
        if ($event === self::UPDATED && blank($before) && blank($after)) {
            return null;
        }

        return static::create([
            // کاربرِ واردنشده (کنسول، seed، صف) null می‌ماند، نه اینکه ردیف ساخته نشود
            'user_id' => auth()->id(),
            'event' => $event,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'before' => $before ?: null,
            'after' => $after ?: null,
            'ip_address' => request()->ip(),
        ]);
    }

    // ── نمایش ──────────────────────────────────────────────

    public function eventLabel(): string
    {
        return match ($this->event) {
            self::CREATED => 'ایجاد',
            self::UPDATED => 'ویرایش',
            self::DELETED => 'حذف',
            default => $this->event,
        };
    }

    public function eventColor(): string
    {
        return match ($this->event) {
            self::CREATED => 'badge-success',
            self::UPDATED => 'badge-warning',
            self::DELETED => 'badge-error',
            default => 'badge-ghost',
        };
    }

    /** رکوردِ مربوطه، مثلاً «فاکتور IN-000123» یا «نمره تکلیف اول». */
    public function subjectLabel(): string
    {
        $name = match ($this->subject_type) {
            Invoice::class => 'فاکتور',
            Payment::class => 'پرداخت',
            Expense::class => 'هزینه',
            Payroll::class => 'حقوق',
            Grade::class => 'نمره',
            default => class_basename($this->subject_type),
        };

        // شناسه فقط وقتی چیز بهتری نیست: شمارهٔ فاکتور و عنوانِ نمره از خودِ
        // مقادیرِ قبل/بعد می‌آیند، چون رکوردِ حذف‌شده دیگر قابل خواندن نیست
        $key = $this->after['number']
            ?? $this->before['number']
            ?? $this->after['title']
            ?? $this->before['title']
            ?? null;

        return $key ? $name.' '.$key : $name.' #'.$this->subject_id;
    }

    /** زمانِ رخداد به شمسی — نمایش همیشه شمسی، ذخیره همیشه میلادی. */
    public function timeLabel(): ?string
    {
        return jalali_date_time($this->created_at);
    }

    public function ipLabel(): string
    {
        return $this->ip_address ?? '—';
    }

    public function userLabel(): string
    {
        return $this->user?->display_name ?? 'سیستم';
    }

    /**
     * ستون‌های عوض‌شده به‌همراه مقدار قبل و بعد، آمادهٔ نمایش.
     *
     * @return array<int, array{field: string, before: string, after: string}>
     */
    public function changes(): array
    {
        $fields = array_unique(array_merge(
            array_keys($this->before ?? []),
            array_keys($this->after ?? []),
        ));

        $changes = [];

        foreach ($fields as $field) {
            $changes[] = [
                'field' => $this->fieldLabel($field),
                'before' => $this->valueLabel($field, $this->before[$field] ?? null),
                'after' => $this->valueLabel($field, $this->after[$field] ?? null),
            ];
        }

        return $changes;
    }

    /** برچسب فارسیِ ستون؛ نامِ خامِ ستون وقتی معادلی ندارد. */
    private function fieldLabel(string $field): string
    {
        return match ($field) {
            'amount' => 'مبلغ',
            'payable' => 'قابل پرداخت',
            'discount_amount' => 'تخفیف',
            'discount_value' => 'مقدار تخفیف',
            'status' => 'وضعیت',
            'number' => 'شماره',
            'issued_at' => 'تاریخ صدور',
            'due_at' => 'موعد',
            'paid_at' => 'تاریخ پرداخت',
            'method' => 'روش پرداخت',
            'reference' => 'پیگیری',
            'score' => 'نمره',
            'max_score' => 'نمرهٔ حداکثر',
            'graded_at' => 'تاریخ نمره',
            'title' => 'عنوان',
            'notes' => 'یادداشت',
            'category' => 'دسته',
            'gross' => 'ناخالص',
            'net' => 'خالص',
            'insurance' => 'بیمه',
            'tax' => 'مالیات',
            'user_id' => 'ثبت‌کننده',
            'student_id' => 'دانش‌آموز',
            'course_id' => 'دوره',
            'teacher_id' => 'استاد',
            'updated_at' => 'زمان ویرایش',
            default => $field,
        };
    }

    /**
     * مقدار یک ستون برای نمایش: اعداد با ارقام فارسی، تاریخ‌ها شمسی،
     * enum‌ها با برچسب فارسیِ خودشان.
     */
    private function valueLabel(string $field, mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'بله' : 'خیر';
        }

        $enum = $this->enumLabel($field, $value);

        if ($enum !== null) {
            return $enum;
        }

        $string = (string) $value;

        // تاریخ/زمان میلادی ذخیره‌شده → شمسی برای نمایش
        if (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $string)) {
            return str_contains($string, ' ') ? jalali_date_time($string) : jalali_date($string);
        }

        // عدد → ارقام فارسی با جداکنندهٔ هزارگان
        if (preg_match('/^-?\d+(\.\d+)?$/', $string)) {
            $decimals = str_contains($string, '.') ? strlen(strrchr($string, '.')) - 1 : 0;

            return to_persian_digits(number_format((float) $string, $decimals));
        }

        return $string;
    }

    /**
     * اگر ستون به enum می‌رسد، برچسب فارسیِ همان enum.
     *
     * مقدار خامِ ذخیره‌شده («paid») برای نمایش بی‌معناست؛ ولی خام نگه‌داشتنِ
     * آن در جدول درست است چون سابقه باید قابل خواندنِ ماشین هم بماند.
     */
    private function enumLabel(string $field, mixed $value): ?string
    {
        $type = $this->subject_type;

        if (! is_string($type) || ! class_exists($type)) {
            return null;
        }

        $cast = (new $type)->getCasts()[$field] ?? null;

        if (! is_string($cast) || ! enum_exists($cast) || ! is_subclass_of($cast, \BackedEnum::class)) {
            return null;
        }

        if (! method_exists($cast, 'label')) {
            return null;
        }

        return $cast::tryFrom((string) $value)?->label();
    }
}
