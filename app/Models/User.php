<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Enums\Section;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'first_name', 'last_name', 'mobile', 'is_active', 'teacher_id', 'student_id', 'avatar_path'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use CanResetPassword, HasFactory, Notifiable;

    /** ایمیل بازنشانی با متن فارسی و لینک یک‌بارمصرف (شماره 82). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isTeacher(): bool
    {
        return $this->role === Role::Teacher;
    }

    public function isStudent(): bool
    {
        return $this->role === Role::Student;
    }

    public function canSee(string|Section $section): bool
    {
        // نقش مدیر/سوپر ادمین در Role::sections() همهٔ بخش‌ها به‌جز پرتال
        // شخصی دانش‌آموز را دارد؛ برای همین به is_admin نیاز نیست
        return $this->role?->canSee($section) ?? false;
    }

    public function hasRole(Role|string ...$roles): bool
    {
        $roles = collect($roles)
            ->map(fn ($r) => $r instanceof Role ? $r : Role::tryFrom($r))
            ->filter();

        return $roles->contains($this->role);
    }

    /** نام نمایشی: نام و نام خانوادگی اگر هست، وگرنه name، وگرنه ایمیل. */
    public function getDisplayNameAttribute(): string
    {
        $full = trim(($this->first_name ?? '').' '.($this->last_name ?? ''));

        return $full !== '' ? $full : ($this->name ?: $this->email);
    }

    public function getIsAdminAttribute(): bool
    {
        return $this->role === Role::Admin || $this->role === Role::SuperAdmin;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function getRoleLabelAttribute(): string
    {
        return $this->role?->label() ?? '';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** آدرس عمومی عکس پروفایل، یا وقتی عکس نباشد حرفِ نخست. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? asset($this->avatar_path) : null;
    }

    /** تصویر initial برای وقتی هنوز عکسی بارگذاری نشده. */
    public function avatarInitial(): string
    {
        $name = trim($this->display_name);

        return $name === '' ? '؟' : Str::substr($name, 0, 1);
    }

    public function scopeWithRole(Builder $query, Role ...$roles): Builder
    {
        return $query->whereIn('role', array_map(fn ($r) => $r->value, $roles));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }
}
