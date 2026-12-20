<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/**
 * ثبت رویدادهای یک رکورد حساس در activity_log.
 *
 * به مدل‌هایی می‌چسبد که سابقهٔ تغییرشان ارزش دارد (مالی و نمره). مدل‌های
 * عادی این trait را ندارند: لاگِ هر ذخیره، هم جدول را پر می‌کند و هم سؤال
 * «چه کسی نمره را عوض کرده؟» را در ده‌ها سطر بی‌ربط گم می‌کند.
 *
 * قبل/بعد فقط ستون‌های عوض‌شده را نگه می‌دارند. این از روی رویدادهای خودِ
 * Eloquent درمی‌آید، نه از مقایسهٔ دو نسخهٔ کامل: `updated` فقط وقتی می‌سوزد
 * که واقعاً چیزی dirty باشد، و `getChanges()`/`getPrevious()` دقیقاً همان
 * ستون‌ها را با مقدار جدید و قدیم می‌دهند.
 */
trait LogsActivity
{
    protected static function bootLogsActivity(): void
    {
        static::created(function (Model $model): void {
            ActivityLog::record(
                $model,
                ActivityLog::CREATED,
                null,
                self::auditAttributes($model, $model->getAttributes()),
            );
        });

        static::updated(function (Model $model): void {
            // فقط ستون‌های عوض‌شده؛ getPrevious همان کلیدها را با مقدار قدیم می‌دهد
            $after = $model->getChanges();
            $before = $model->getPrevious();

            if ($after === []) {
                return;
            }

            ActivityLog::record(
                $model,
                ActivityLog::UPDATED,
                self::auditAttributes($model, $before),
                self::auditAttributes($model, $after),
            );
        });

        static::deleted(function (Model $model): void {
            ActivityLog::record(
                $model,
                ActivityLog::DELETED,
                self::auditAttributes($model, $model->getAttributes()),
                null,
            );
        });
    }

    /**
     * حذف فیلدهای پنهان از تصویر قبل/بعد.
     *
     * رمز عبور و توکن نباید حتی به‌صورت هش هم وارد تاریخچهٔ قابل مرور شوند؛
     * کسی که تاریخچه را می‌بیند لازم نیست به آن فیلدها دسترسی داشته باشد.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected static function auditAttributes(Model $model, array $attributes): array
    {
        return array_diff_key($attributes, array_flip($model->getHidden()));
    }
}
