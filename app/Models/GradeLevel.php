<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * پایه یا مقطع تحصیلی (شماره 94): مثل «دهم» با کد 10 یا «ابتدایی».
 *
 * کد یکتا و پایدار است تا برای اتصال‌های بعدی (انتخاب واحد بر اساس پایه) قابل
 * ارجاع باشد؛ نام قابل تغییر است. sort_order ترتیب نمایش در فهرست‌ها را می‌گوید
 * و is_active پایه‌های بازنشسته را از انتخاب‌های تازه کنار می‌گذارد بدون آنکه
 * داده‌های قدیمی را پاک کند.
 */
class GradeLevel extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'sort_order',
        'is_active',
    ];

    protected $attributes = [
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $level) {
            $level->name = trim((string) $level->name);
            $level->code = trim((string) $level->code);

            if ($level->name === '') {
                throw ValidationException::withMessages(['name' => 'نام پایه نمی‌تواند خالی باشد.']);
            }

            if (mb_strlen($level->name) > 100) {
                throw ValidationException::withMessages(['name' => 'نام پایه حداکثر ۱۰۰ نویسه است.']);
            }

            if ($level->code === '') {
                throw ValidationException::withMessages(['code' => 'کد پایه نمی‌تواند خالی باشد.']);
            }

            if (! preg_match('/^[A-Za-z0-9_-]+$/', $level->code) || mb_strlen($level->code) > 30) {
                throw ValidationException::withMessages(['code' => 'کد پایه فقط حروف لاتین، عدد، خط تیره و زیرخط (حداکثر ۳۰ نویسه) است.']);
            }

            if ((int) $level->sort_order < 0) {
                throw ValidationException::withMessages(['sort_order' => 'ترتیب نمایش نمی‌تواند منفی باشد.']);
            }

            $duplicateCode = self::query()
                ->where('code', $level->code)
                ->when($level->exists, fn ($q) => $q->whereKeyNot($level->id))
                ->exists();

            if ($duplicateCode) {
                throw ValidationException::withMessages(['code' => 'این کد پایه قبلاً ثبت شده است.']);
            }

            $duplicateName = self::query()
                ->where('name', $level->name)
                ->when($level->exists, fn ($q) => $q->whereKeyNot($level->id))
                ->exists();

            if ($duplicateName) {
                throw ValidationException::withMessages(['name' => 'پایه‌ای با این نام وجود دارد.']);
            }
        });
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function label(): string
    {
        return $this->name;
    }
}
