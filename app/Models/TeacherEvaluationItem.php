<?php

namespace App\Models;

use App\Enums\EvaluationCriterion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/** نمرهٔ یک معیار در یک ارزیابی استاد (شماره 68). */
class TeacherEvaluationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'teacher_evaluation_id',
        'criterion',
        'score',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'criterion' => EvaluationCriterion::class,
            'score' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            if ($item->score < 1 || $item->score > 5) {
                throw ValidationException::withMessages([
                    'score' => 'نمرهٔ معیار باید بین ۱ تا ۵ باشد.',
                ]);
            }
        });
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(TeacherEvaluation::class, 'teacher_evaluation_id');
    }

    public function criterionLabel(): string
    {
        return $this->criterion?->label() ?? '—';
    }
}
