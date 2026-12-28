<?php

namespace App\Models;

use App\Enums\ResourceKind;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * منبع/کتاب دوره یا یک فصل (شماره 69).
 *
 * chapter_id خالی یعنی منبع عمومی خود دوره. منبع پیوندی بدون نشانی معنا
 * ندارد و هنگام ذخیره رد می‌شود.
 */
class CourseResource extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'chapter_id',
        'kind',
        'title',
        'author',
        'publisher',
        'url',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ResourceKind::class,
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $resource) {
            if (trim((string) $resource->title) === '') {
                throw ValidationException::withMessages(['title' => 'عنوان منبع نمی‌تواند خالی باشد.']);
            }

            if ($resource->kind === ResourceKind::Link && trim((string) $resource->url) === '') {
                throw ValidationException::withMessages(['url' => 'برای منبع پیوندی، نشانی (URL) لازم است.']);
            }

            if ($resource->chapter_id !== null) {
                $chapterCourseId = CourseChapter::query()->whereKey($resource->chapter_id)->value('course_id');

                if ((int) $chapterCourseId !== (int) $resource->course_id) {
                    throw ValidationException::withMessages([
                        'chapter_id' => 'فصل انتخاب‌شده به این دوره تعلق ندارد.',
                    ]);
                }
            }
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(CourseChapter::class, 'chapter_id');
    }

    public function kindLabel(): string
    {
        return $this->kind?->label() ?? 'سایر';
    }
}
