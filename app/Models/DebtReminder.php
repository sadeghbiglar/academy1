<?php

namespace App\Models;

use App\Enums\ReminderChannel;
use App\Enums\ReminderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** یک تلاش ارسال یادآوری بدهی به سرپرست (شماره 71). */
class DebtReminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'invoice_id',
        'guardian_id',
        'sent_by',
        'channel',
        'recipient',
        'message',
        'status',
        'error',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'channel' => ReminderChannel::class,
            'status' => ReminderStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function maskedRecipient(): string
    {
        $to = $this->recipient;

        return strlen($to) >= 8 ? substr($to, 0, 4).'****'.substr($to, -4) : '••••';
    }

    public function sentAtJalali(): ?string
    {
        return $this->sent_at ? jalali_date($this->sent_at) : null;
    }
}
