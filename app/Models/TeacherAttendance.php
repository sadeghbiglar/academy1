<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * حضور و غیاب یک استاد در یک جلسه (شماره 67).
 *
 * مدلی مستقل از `Attendance` (حضور دانش‌آموز). هر دو روی همان `ClassSession`
 * می‌نشینند ولی معنای متفاوتی دارند: غیاب دانش‌آموز درصد حضور او را خراب
 * می‌کند، غیاب استاد ساعت کارکرد و حقوق استاد را. به همین دلیل یک جدول
 * جدا و یکتایی روی (جلسه، استاد) دارد.
 */
class TeacherAttendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'class_session_id',
        'teacher_id',
        'status',
        'arrival_minute',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => AttendanceStatus::class,
            'arrival_minute' => 'integer',
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** آیا استاد در این جلسه سر کلاس بوده است؟ تأخیر هم «بله» است. */
    public function attended(): bool
    {
        return $this->status?->attended() ?? false;
    }

    /**
     * ثبت حضور استاد برای یک جلسه — یک سطر به ازای هر جلسه.
     *
     * updateOrCreate به‌جای create عمده است: اجرای دوبارهٔ ورقهٔ همان روز
     * نباید ردیف دوم بسازد، چون یکتایی (جلسه، استاد) در پایگاه داده هست
     * و درج دوم با خطای ساختاری می‌شکند.
     *
     * @param  array{teacher_id: int, status?: string, arrival_minute?: int|null, notes?: string|null}  $row
     */
    public static function recordFor(ClassSession $session, array $row): void
    {
        self::updateOrCreate(
            [
                'class_session_id' => $session->id,
                'teacher_id' => $row['teacher_id'],
            ],
            [
                'status' => $row['status'] ?? AttendanceStatus::Present->value,
                'arrival_minute' => $row['arrival_minute'] ?? null,
                'notes' => $row['notes'] ?? null,
            ],
        );
    }

    /**
     * خلاصهٔ حضور یک استاد برای نمایش در صفحهٔ خودِ استاد.
     *
     * هر سه عدد از همین جدول می‌آیند تا نسبت «حضور از کل» همیشه راست
     * بماند: اگر جلسات برنامه‌ریزی‌شده از روی دوره و حاضرها از روی این
     * جدول می‌آمدند، استادِ جایگزین می‌توانست «حضور بیشتر از جلسه» بگیرد.
     *
     * @return array{recorded: int, attended: int, hours: float}
     */
    public static function summaryFor(?Teacher $teacher): array
    {
        if ($teacher === null) {
            return ['recorded' => 0, 'attended' => 0, 'hours' => 0.0];
        }

        $rows = self::query()
            ->where('teacher_id', $teacher->id)
            ->with('classSession')
            ->get()
            ->filter(fn (self $row) => $row->classSession !== null);

        $attended = $rows->filter(fn (self $row) => $row->attended());

        return [
            'recorded' => $rows->count(),
            'attended' => $attended->count(),
            'hours' => round(
                $attended->sum(fn (self $row) => $row->classSession->durationMinutes()) / 60,
                2,
            ),
        ];
    }

    /**
     * دقیقه‌های حاضرِ هر استاد در یک بازه — ستون «ساعت حاضر» گزارش کارکرد.
     *
     * بازه همیشه میلادی می‌آید، مثل بقیهٔ سرویس‌های گزارش. مدرکِ اینجا
     * خودِ ثبت حضور استاد است، نه حضور دانش‌آموزان: جلسه‌ای که دانش‌آموزی
     * ثبت نشده ولی استاد آمده، باید در ساعت حاضر حساب شود.
     *
     * @return Collection<int, array{attended_sessions: int, attended_minutes: int}>
     */
    public static function attendedMinutesByTeacher(?string $from = null, ?string $to = null): Collection
    {
        return self::query()
            ->whereHas('classSession', fn ($query) => $query
                ->whereNotNull('session_date')
                ->when($from, fn ($query) => $query->whereDate('session_date', '>=', $from))
                ->when($to, fn ($query) => $query->whereDate('session_date', '<=', $to)))
            ->with('classSession:id,session_date,start_minute,end_minute')
            ->get()
            ->filter(fn (self $row) => $row->classSession !== null && $row->attended())
            ->groupBy('teacher_id')
            ->map(fn ($rows) => [
                'attended_sessions' => $rows->count(),
                'attended_minutes' => (int) $rows->sum(
                    fn (self $row) => $row->classSession->durationMinutes()
                ),
            ]);
    }
}
