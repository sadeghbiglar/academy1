<?php

namespace App\Models;

use App\Enums\EvaluationCriterion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * یک ارزیابی عملکرد استاد (شماره 68).
 *
 * نمرهٔ هر معیار ۱ تا ۵ است و `overall_score` میانگین همان اقلام است که در
 * تراکنش محاسبه و ذخیره می‌شود تا فهرست‌ها بدون محاسبهٔ دوباره مرتب شوند.
 */
class TeacherEvaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'teacher_id',
        'evaluator_id',
        'evaluated_at',
        'overall_score',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'evaluated_at' => 'date',
            'overall_score' => 'float',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TeacherEvaluationItem::class);
    }

    public function scopeLatestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('evaluated_at')->orderByDesc('id');
    }

    /**
     * ثبت یا ویرایش ارزیابی با همهٔ پنج معیار در یک تراکنش.
     *
     * @param  array<string, int>  $scores  کلید = مقدار EvaluationCriterion
     */
    public static function record(
        Teacher $teacher,
        string $miladiDate,
        array $scores,
        ?string $summary = null,
        ?User $evaluator = null,
        ?self $evaluation = null,
    ): self {
        $values = [];

        foreach (EvaluationCriterion::cases() as $criterion) {
            $score = $scores[$criterion->value] ?? null;

            if (! is_numeric($score) || (int) $score < 1 || (int) $score > 5) {
                throw ValidationException::withMessages([
                    'score_'.$criterion->value => 'نمرهٔ «'.$criterion->label().'» باید بین ۱ تا ۵ باشد.',
                ]);
            }

            $values[$criterion->value] = (int) $score;
        }

        return DB::transaction(function () use ($teacher, $miladiDate, $values, $summary, $evaluator, $evaluation) {
            $overall = round(array_sum($values) / count($values), 2);

            if ($evaluation === null) {
                $evaluation = static::create([
                    'teacher_id' => $teacher->id,
                    'evaluator_id' => $evaluator?->id,
                    'evaluated_at' => $miladiDate,
                    'overall_score' => $overall,
                    'summary' => $summary === '' ? null : $summary,
                ]);
            } else {
                $evaluation->update([
                    'evaluated_at' => $miladiDate,
                    'overall_score' => $overall,
                    'summary' => $summary === '' ? null : $summary,
                ]);
            }

            foreach ($values as $criterion => $score) {
                $evaluation->items()->updateOrCreate(
                    ['criterion' => $criterion],
                    ['score' => $score],
                );
            }

            return $evaluation->load(['items', 'teacher', 'evaluator']);
        });
    }

    public function teacherName(): string
    {
        return $this->teacher?->full_name ?? '—';
    }

    public function evaluatorName(): string
    {
        return $this->evaluator?->full_name ?? $this->evaluator?->name ?? '—';
    }

    public function dateJalali(): string
    {
        return jalali_date($this->evaluated_at);
    }

    public function overallLabel(): string
    {
        return to_persian_digits(number_format((float) $this->overall_score, 2)).' از ۵';
    }

    public function scoreFor(string $criterion): ?int
    {
        return $this->items->firstWhere('criterion', $criterion instanceof EvaluationCriterion ? $criterion->value : $criterion)?->score;
    }
}
