<?php

namespace App\Models;

use App\Enums\BillingCycle;
use App\Enums\CourseStatus;
use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/**
 * دورهٔ آموزشی.
 *
 * دوره «نمونه‌ای از یک درس با یک استاد در یک بازه» است — ظرفیت و شهریهٔ خودش را
 * دارد. درس، ظرفیت سالانهٔ کل آموزشگاه را نگه می‌دارد.
 */
class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'code',
        'subject_id',
        'grade_level_id',
        'teacher_id',
        'capacity',
        'session_count',
        'session_duration',
        'base_fee',
        'billing_cycle',
        'billing_installments',
        'status',
        'starts_at',
        'description',
    ];

    /** پیش‌فرض‌های سمت مدل تا شیء درست بعد از create() هم کامل باشد. */
    protected $attributes = [
        'status' => 'open',
        'capacity' => 0,
        'session_count' => 0,
        'session_duration' => 90,
        'base_fee' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => CourseStatus::class,
            'starts_at' => 'date',
            'capacity' => 'integer',
            'session_count' => 'integer',
            'session_duration' => 'integer',
            'base_fee' => 'integer',
            'billing_cycle' => BillingCycle::class,
            'billing_installments' => 'integer',
        ];
    }

    /** تعداد دوره‌های شهریه‌ای که مبلغ کل دوره روی آن‌ها تقسیم می‌شود. */
    public function billingPeriods(): int
    {
        return max(1, (int) ($this->billing_installments ?? 1));
    }

    public function billingLabel(): string
    {
        return $this->billing_cycle?->label() ?? 'دستی';
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(CourseChapter::class)->orderBy('position')->orderBy('id');
    }

    /** همهٔ منابع دوره، چه عمومی (chapter_id=null) چه فصل‌ها. */
    public function resources(): HasMany
    {
        return $this->hasMany(CourseResource::class)->orderBy('id');
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    protected static function booted(): void
    {
        static::saving(function (self $course) {
            // ظرفیت صفر یعنی «بی‌نهایت»، پس منفی معنا ندارد
            if ($course->capacity < 0) {
                throw ValidationException::withMessages([
                    'capacity' => 'ظرفیت نمی‌تواند منفی باشد.',
                ]);
            }

            // شهریهٔ منفی یعنی آموزشگاه به دانش‌آموز بدهکار می‌شود
            if ($course->base_fee < 0) {
                throw ValidationException::withMessages([
                    'base_fee' => 'شهریه نمی‌تواند منفی باشد.',
                ]);
            }

            if ($course->session_duration <= 0) {
                throw ValidationException::withMessages([
                    'session_duration' => 'مدت هر جلسه باید بیشتر از صفر باشد.',
                ]);
            }

            // کد خالی یعنی «هنوز کد ندارد»، نه رشتهٔ خالی. رشتهٔ خالی چند
            // دورهٔ متفاوت را در جست‌وجوی کد یکی نشان می‌دهد
            $code = trim((string) $course->code);

            $course->code = $code === '' ? null : $code;
        });
    }

    public function statusLabel(): string
    {
        return $this->status?->label() ?? '—';
    }

    /** مدت کل دوره بر حسب ساعت — چیزی که آموزشگاه واقعاً برنامه‌ریزی می‌کند. */
    public function totalHours(): float
    {
        return $this->session_count * $this->session_duration / 60;
    }

    public function startsAtJalali(): ?string
    {
        return jalali_date($this->starts_at);
    }

    /**
     * تعداد ثبت‌نام‌های قطعی که جایی از ظرفیت را گرفته‌اند.
     *
     * نه pending و نه waitlisted. اگر رزروهای تأییدنشده شمرده شوند، ظرفیت قبل از
     * پرداخت خانواده پر می‌شود و کسی که پول داده جا نمی‌گیرد.
     */
    public function enrolledCount(): int
    {
        return $this->enrollments()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->count();
    }

    /** جای خالی. ظرفیت صفر یعنی بی‌نهایت، پس جای خالی‌اش هم بی‌نهایت است. */
    public function freeSeats(): ?int
    {
        if ($this->capacity === 0) {
            return null;
        }

        return max(0, $this->capacity - $this->enrolledCount());
    }

    /**
     * آیا ظرفیت پر است؟
     *
     * $except اجازه می‌دهد یک ثبت‌نام موجود را در شمارش نادیده بگیریم — بدون آن،
     * تأیید یک ثبت‌نامِ در صف انتظار همیشه «ظرفیت پر» جواب می‌داد، چون خودِ
     * آن ثبت‌نام یک جا اشغال می‌کرد و با یک جای دیگر اشتباه می‌شد.
     */
    public function isFull(?int $exceptEnrollmentId = null): bool
    {
        if ($this->capacity === 0) {
            return false;
        }

        $count = $this->enrollments()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->when($exceptEnrollmentId, fn ($query) => $query->whereKeyNot($exceptEnrollmentId))
            ->count();

        return $count >= $this->capacity;
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    /** یک دوره چند جلسه در هفته دارد، پس رابطه یک‌به‌چند است نه یک‌به‌یک. */
    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    /** الگوی هفتگی، بدون جلسه‌های تک‌روزِ ثبت‌شده. */
    public function weeklySchedule(int $week = 1)
    {
        return $this->sessions()
            ->where('week_number', $week)
            ->orderBy('week_day')
            ->orderBy('start_minute')
            ->get();
    }

    /**
     * آیا این دوره اجازهٔ حذف دارد؟
     *
     * تصمیم آگاهانه: دوره‌ای که ثبت‌نام قطعی دارد حذف نمی‌شود. آن ثبت‌نام‌ها
     * همان چیزی هستند که فاکتور شهریه و کارنامه به آن ارجاع می‌دهند، و حذف
     * والد آن‌ها را بی‌صدا با خود می‌برد. راه برگشتِ برگشت‌پذیر، بایگانی کردن
     * است نه حذف.
     */
    public function isDeletable(): bool
    {
        return $this->enrollments()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->doesntExist();
    }

    public function confirmedEnrollmentsCount(): int
    {
        return $this->enrollments()
            ->where('status', EnrollmentStatus::Confirmed->value)
            ->count();
    }

    public function scopeStatus(Builder $query, CourseStatus|string $status): Builder
    {
        return $query->where('status', $status instanceof CourseStatus ? $status->value : $status);
    }

    /** فقط دوره‌هایی که هنوز می‌شود در آن ثبت‌نام کرد. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', CourseStatus::Open->value);
    }
}
