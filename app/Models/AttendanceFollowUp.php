<?php

namespace App\Models;

use App\Enums\FollowUpAction;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** یک اقدام برای پیگیری غیبت دانش‌آموز (شماره 95). */
class AttendanceFollowUp extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'course_id',
        'created_by',
        'action_type',
        'note',
        'followed_up_at',
    ];

    protected function casts(): array
    {
        return [
            'action_type' => FollowUpAction::class,
            'followed_up_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $followUp) {
            if (trim((string) $followUp->note) === '') {
                throw ValidationException::withMessages([
                    'note' => 'یادداشت اقدام نمی‌تواند خالی باشد.',
                ]);
            }

            if ($followUp->followed_up_at !== null
                && $followUp->followed_up_at->toDateString() > today()->toDateString()) {
                throw ValidationException::withMessages([
                    'followedUp' => 'تاریخ اقدام نمی‌تواند در آینده باشد.',
                ]);
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function actionLabel(): string
    {
        return $this->action_type?->label() ?? '—';
    }

    public function actionColor(): string
    {
        return $this->action_type?->color() ?? 'badge-ghost';
    }

    public function followedAtJalali(): ?string
    {
        return $this->followed_up_at ? jalali_date($this->followed_up_at) : null;
    }
}
