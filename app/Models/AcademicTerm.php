<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * سال/ترم تحصیلی با بازهٔ شمسی.
 *
 * قواعد دامنه (در مدل، نه در view — تا هر مسیری که بنویسد همین را رعایت کند):
 *   - پایان باید بعد از شروع باشد
 *   - دو ترم نباید هم‌پوشانی داشته باشند
 *   - فقط یک ترم «جاری» می‌ماند
 *
 * ذخیره همیشه میلادی است (R1)؛ نمایش و ورود شمسی.
 */
class AcademicTerm extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'is_current',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_current' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $term): void {
            $term->assertValidRange();
        });
    }

    // ── قواعد دامنه ────────────────────────────────────────

    /**
     * بازهٔ نامعتبر یا هم‌پوشان، به‌صورت خطای اعتبارسنجی برمی‌گردد نه استثنا.
     *
     * ValidationException از hook مدل هم بیرون می‌آید و Livewire آن را به
     * خطای همان فرم تبدیل می‌کند؛ پس هر دو مسیر (صفحه و فراخوانی مستقیم)
     * یک پیام فارسی می‌گیرند.
     */
    public function assertValidRange(): void
    {
        if ($this->starts_on === null || $this->ends_on === null) {
            throw ValidationException::withMessages([
                'name' => 'شروع و پایان ترم هر دو لازم است.',
            ]);
        }

        if ($this->ends_on->lt($this->starts_on)) {
            throw ValidationException::withMessages([
                'name' => 'پایان ترم نمی‌تواند پیش از شروعش باشد.',
            ]);
        }

        $overlap = static::query()
            ->whereKeyNot($this->id)
            ->where('starts_on', '<=', $this->ends_on->toDateString())
            ->where('ends_on', '>=', $this->starts_on->toDateString())
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages([
                'name' => 'این بازه با یک ترمِ ثبت‌شده هم‌پوشانی دارد.',
            ]);
        }
    }

    /**
     * قرار دادن این ترم به‌عنوان جاری.
     *
     * در یک تراکنش: اگر وسط کار شکست بخورد، نه ترم قبلی جاری‌اش را از دست
     * می‌دهد نه این ترم نیمه‌جاری می‌ماند.
     */
    public function makeCurrent(): self
    {
        DB::transaction(function (): void {
            static::query()->where('is_current', true)->update(['is_current' => false]);
            $this->forceFill(['is_current' => true])->save();
        });

        return $this;
    }

    // ── پرس‌وجوها ──────────────────────────────────────────

    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /** ترم‌ها به ترتیبِ شروع؛ جدیدترین بالا. */
    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('starts_on')->orderByDesc('id');
    }

    // ── نمایش ──────────────────────────────────────────────

    /**
     * وضعیت نسبت به امروز: جاری، آینده یا پایان‌یافته.
     *
     * «باز/بسته» از روی بازهٔ تاریخ درمی‌آید نه از روی یک فلگ دستی، وگرنه
     * ترمی که یک ماه پیش تمام شده همچنان «باز» می‌ماند.
     */
    public function statusLabel(): string
    {
        $today = today();

        if ($today->lt($this->starts_on)) {
            return 'آینده';
        }

        if ($today->gt($this->ends_on)) {
            return 'پایان‌یافته';
        }

        return 'جاری';
    }

    public function statusColor(): string
    {
        return match ($this->statusLabel()) {
            'جاری' => 'badge-success',
            'آینده' => 'badge-info',
            default => 'badge-ghost',
        };
    }

    /** بازهٔ ترم با ارقام فارسی، برای نمایش در لیست و سربرگ چاپ. */
    public function jalaliRange(): string
    {
        // jalali_date ارقام لاتین می‌دهد (در پروژه این‌طور استفاده شده)؛
        // نمایش UI اما فارسی است (R9)، پس این‌جا تبدیل می‌شود.
        return to_persian_digits(jalali_date($this->starts_on))
            .' تا '
            .to_persian_digits(jalali_date($this->ends_on));
    }
}
