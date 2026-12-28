<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * اتاق/فضای آموزشگاه به‌عنوان منبع دارای گنجایش (شماره 70).
 *
 * capacity = 0 یعنی نامحدود؛ جلسه‌ای که در اتاقی با گنجایش کمتر از ظرفیت
 * دوره باشد در ClassSession رد می‌شود.
 */
class Room extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'capacity',
        'location',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $room) {
            $room->name = trim((string) $room->name);

            if ($room->name === '') {
                throw ValidationException::withMessages(['name' => 'نام اتاق نمی‌تواند خالی باشد.']);
            }

            if ((int) $room->capacity < 0) {
                throw ValidationException::withMessages(['capacity' => 'گنجایش اتاق نمی‌تواند منفی باشد.']);
            }
        });
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    public function fits(int $students): bool
    {
        return $this->capacity === 0 || $students <= $this->capacity;
    }

    public function capacityLabel(): string
    {
        return $this->capacity === 0 ? 'نامحدود' : to_persian_digits($this->capacity).' نفر';
    }
}
