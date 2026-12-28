<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * یک فصل از سرفصل دوره (شماره 69).
 *
 * ترتیب فصل‌ها با position نگه داشته می‌شود و اگر هنگام ساخت داده نشود،
 * خودکار به انتهای فهرست می‌چسبد؛ شمارهٔ قابل‌اعتماد برای نمایش نمی‌خواهیم.
 */
class CourseChapter extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'title',
        'description',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $chapter) {
            if (trim((string) $chapter->title) === '') {
                throw ValidationException::withMessages(['title' => 'عنوان فصل نمی‌تواند خالی باشد.']);
            }

            if (! $chapter->position) {
                $chapter->position = (int) static::query()
                    ->where('course_id', $chapter->course_id)
                    ->max('position') + 1;
            }
        });

        static::updating(function (self $chapter) {
            if (trim((string) $chapter->title) === '') {
                throw ValidationException::withMessages(['title' => 'عنوان فصل نمی‌تواند خالی باشد.']);
            }
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function resources(): HasMany
    {
        return $this->hasMany(CourseResource::class, 'chapter_id')->orderBy('id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }
}
