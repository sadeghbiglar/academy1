<?php

namespace App\Models;

use App\Enums\SessionChangeType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** یک ردیف تاریخچهٔ جلسه: جبرانی، تغییر زمان یا تغییر اتاق (شماره 70). */
class SessionChange extends Model
{
    use HasFactory;

    protected $fillable = [
        'class_session_id',
        'changed_by',
        'type',
        'from_date',
        'to_date',
        'from_start_minute',
        'from_end_minute',
        'to_start_minute',
        'to_end_minute',
        'from_room',
        'to_room',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'type' => SessionChangeType::class,
            'from_date' => 'date',
            'to_date' => 'date',
            'from_start_minute' => 'integer',
            'from_end_minute' => 'integer',
            'to_start_minute' => 'integer',
            'to_end_minute' => 'integer',
        ];
    }

    public function classSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function fromDateJalali(): ?string
    {
        return $this->from_date ? jalali_date($this->from_date) : null;
    }

    public function toDateJalali(): ?string
    {
        return $this->to_date ? jalali_date($this->to_date) : null;
    }

    public function fromTimeLabel(): ?string
    {
        return $this->from_start_minute === null ? null : self::minuteLabel($this->from_start_minute, $this->from_end_minute);
    }

    public function toTimeLabel(): ?string
    {
        return $this->to_start_minute === null ? null : self::minuteLabel($this->to_start_minute, $this->to_end_minute);
    }

    public static function minuteLabel(int $start, ?int $end): string
    {
        $label = sprintf('%02d:%02d', intdiv($start, 60), $start % 60);

        if ($end !== null) {
            $label .= sprintf('–%02d:%02d', intdiv($end, 60), $end % 60);
        }

        return to_persian_digits($label);
    }
}
