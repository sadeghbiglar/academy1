<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| بازیابی رمز عبور و سیاست ورود (شماره 82)
|--------------------------------------------------------------------------|
| لینک بازنشانی یک‌بارمصرف و منقضی‌شونده است؛ پاسخ درخواست برای ایمیل موجود
| و ناموجود یکسان است تا نشود فهمید کدام ایمیل ثبت شده؛ تلاش‌های ناموفق ورود
| قفل موقت می‌سازند.
*/

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_requesting_a_reset_link_sends_a_notification_with_a_one_time_token(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'forgetful@academy.ir', 'role' => Role::Teacher]);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
            $this->assertTrue(Password::tokenExists($user, $notification->token));

            return true;
        });

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $user->email,
            'token' => 'plain-token-never-stored',
        ]);
    }

    public function test_an_unknown_email_gets_the_same_generic_answer_and_no_notification(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'nobody@academy.ir'])
            ->assertRedirect()
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_the_reset_link_page_opens_with_token_and_email(): void
    {
        $this->get(route('password.reset', ['token' => 'abc123', 'email' => 'a@b.ir']))
            ->assertOk()
            ->assertSee('تعیین رمز عبور تازه')
            ->assertSee('abc123');
    }

    public function test_a_valid_token_resets_the_password_and_clears_the_token(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@academy.ir',
            'password' => 'OldPassword1',
            'must_change_password' => true,
        ]);

        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword45',
            'password_confirmation' => 'NewPassword45',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $user->refresh();

        $this->assertTrue(Hash::check('NewPassword45', $user->password));
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // رمز تازه واقعاً کار می‌کند و رمز قدیمی نه
        $this->post('/login', ['email' => $user->email, 'password' => 'OldPassword1']);
        $this->assertGuest();

        $this->post('/login', ['email' => $user->email, 'password' => 'NewPassword45']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_invalid_token_is_rejected_and_the_old_password_stays(): void
    {
        $user = User::factory()->create(['email' => 'guarded@academy.ir', 'password' => 'OldPassword1']);
        Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => 'wrong-token',
            'email' => $user->email,
            'password' => 'NewPassword45',
            'password_confirmation' => 'NewPassword45',
        ])->assertSessionHasErrors(['email']);

        $this->assertTrue(Hash::check('OldPassword1', $user->fresh()->password));
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'late@academy.ir', 'password' => 'OldPassword1']);
        $token = Password::createToken($user);

        // توکن بعد از ۶۰ دقیقه منقضی می‌شود (config/auth.php)
        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword45',
            'password_confirmation' => 'NewPassword45',
        ])->assertSessionHasErrors(['email']);

        $this->assertTrue(Hash::check('OldPassword1', $user->fresh()->password));
    }

    public function test_a_token_is_single_use(): void
    {
        $user = User::factory()->create(['email' => 'once@academy.ir']);
        $token = Password::createToken($user);

        $payload = [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword45',
            'password_confirmation' => 'NewPassword45',
        ];

        $this->post(route('password.update'), $payload)->assertRedirect(route('login'));
        $this->post(route('password.update'), $payload)->assertSessionHasErrors(['email']);
    }

    public function test_the_new_password_must_be_strong_and_confirmed(): void
    {
        $user = User::factory()->create(['email' => 'weak@academy.ir']);
        $token = Password::createToken($user);

        foreach (['short1', 'onlyletters', '12345678'] as $weak) {
            $this->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => $weak,
                'password_confirmation' => $weak,
            ])->assertSessionHasErrors(['password']);
        }

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword45',
            'password_confirmation' => 'DifferentPass9',
        ])->assertSessionHasErrors(['password']);
    }

    public function test_repeated_requests_are_throttled(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'throttle@academy.ir']);

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors(['email']);

        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_login_locks_after_repeated_failures_and_recovers_after_wait(): void
    {
        $user = User::factory()->create(['email' => 'brute@academy.ir', 'password' => 'RightPass123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
            $this->assertGuest();
        }

        // تلاش ششم حتی با رمز درست هم موقتاً قفل است
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'RightPass123']);

        $response->assertSessionHasErrors(['email']);
        $this->assertGuest();
        $this->assertStringContainsString('تلاش‌های ناموفق زیاد بود', session('errors')->first('email'));

        // پس از پایان پنجرهٔ قفل، رمز درست کار می‌کند
        $this->travel(301)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'RightPass123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_student_account_can_also_recover_its_password(): void
    {
        Notification::fake();

        $user = User::factory()->student()->create(['email' => 'student@academy.ir']);

        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $this->assertSame(Role::Student, $user->fresh()->role);
    }

    public function test_the_forgot_page_shows_the_form(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('بازیابی رمز عبور');
    }
}
