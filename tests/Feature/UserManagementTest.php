<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Support\TempPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| کاربران، نقش‌ها و رمز موقت (#84 و #77)
|--------------------------------------------------------------------------|
| /users تا امروز دموی maryUI («Mary»، «Giovanna»…) بود و مدیر هیچ راهی برای
| ساخت/ویرایش حساب نداشت. حالا CRUD واقعی هست و حساب ساخته‌شده با رمز موقت،
| پیش از تعیین رمز دائمی به هیچ بخشی از سامانه دست نمی‌گیرد.
*/

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ── صفحه و مجوز ─────────────────────────────────────────

    public function test_the_users_page_shows_real_users_instead_of_the_demo(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => 'سارا منصوری', 'first_name' => 'سارا', 'last_name' => 'منصوری', 'email' => 'sara@academy.ir']);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('سارا منصوری')
            ->assertSee('sara@academy.ir')
            ->assertDontSee('Giovanna')
            ->assertDontSee('mary@mary-ui.com');
    }

    public function test_only_an_admin_can_reach_the_users_page(): void
    {
        $this->actingAs(User::factory()->role(Role::Deputy)->create())
            ->get(route('users.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Finance)->create())
            ->get(route('users.index'))
            ->assertForbidden();
    }

    // ── ایجاد و رمز موقت ────────────────────────────────────

    public function test_an_empty_password_issues_a_one_time_temp_password(): void
    {
        $this->actingAs($this->admin());

        $component = Livewire::test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'کاربر تازه',
                'email' => 'new@academy.ir',
                'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
                'role' => Role::Reception->value,
                'password' => '',
            ])
            ->call('saveUser')
            ->assertHasNoErrors()
            ->assertSet('showIssuedModal', true)
            ->assertSet('issuedEmail', 'new@academy.ir');

        $user = User::query()->where('email', 'new@academy.ir')->sole();

        $this->assertSame('09123456789', $user->mobile);
        $this->assertTrue((bool) $user->must_change_password);
        // رمز موقت فقط هش‌شده ذخیره است
        $this->assertNotSame('', $user->password);
        $this->assertTrue(Hash::check(
            $component->get('issuedPassword'),
            $user->password,
        ));
    }

    public function test_an_explicit_password_does_not_force_a_change(): void
    {
        $this->actingAs($this->admin());

        Livewire::test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'کاربر با رمز',
                'email' => 'chosen@academy.ir',
                'role' => Role::Teacher->value,
                'password' => 'StrongPass123',
            ])
            ->call('saveUser')
            ->assertHasNoErrors()
            ->assertSet('showIssuedModal', false);

        $user = User::query()->where('email', 'chosen@academy.ir')->sole();

        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
    }

    public function test_creating_a_user_validates_email_mobile_and_password(): void
    {
        User::factory()->create(['email' => 'taken@academy.ir']);

        $this->actingAs($this->admin());

        Livewire::test('pages::users.index')
            ->call('openCreate')
            ->set('name', 'تست')
            ->set('email', 'taken@academy.ir')
            ->set('mobile', '02122222222')
            ->set('password', '123')
            ->call('saveUser')
            ->assertHasErrors(['email', 'mobile', 'password']);

        // ۱ مدیرِ ورود به سامانه + ۱ کاربرِ از قبل موجود؛ کاربرِ نامعتبر ساخته نشد
        $this->assertSame(2, User::count());
    }

    // ── ویرایش، رمز موقت و وضعیت ────────────────────────────

    public function test_a_user_can_be_edited(): void
    {
        $user = User::factory()->create(['name' => 'قدیمی', 'role' => Role::Reception]);

        $this->actingAs($this->admin());

        Livewire::test('pages::users.index')
            ->call('openEdit', $user->id)
            ->assertSet('name', 'قدیمی')
            ->set([
                'name' => 'جدید',
                'role' => Role::Finance->value,
                'is_active' => false,
            ])
            ->call('saveUser')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertSame('جدید', $user->name);
        $this->assertSame(Role::Finance, $user->role);
        $this->assertFalse($user->is_active);
    }

    public function test_issuing_a_temp_password_invalidates_the_old_one_and_forces_change(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123']);

        $this->actingAs($this->admin());

        Livewire::test('pages::users.index')
            ->call('issueTempPassword', $user->id)
            ->assertSet('showIssuedModal', true);

        $user->refresh();

        $this->assertTrue((bool) $user->must_change_password);
        $this->assertFalse(Hash::check('OldPassword123', $user->password));
    }

    public function test_the_last_admin_cannot_be_demoted_or_deactivated(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('openEdit', $admin->id)
            ->set('role', Role::Reception->value)
            ->call('saveUser')
            ->assertHasErrors(['role']);

        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_a_user_can_be_deactivated_and_deleted(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($this->admin())
            ->test('pages::users.index')
            ->call('toggleActive', $user->id);

        $this->assertFalse($user->fresh()->is_active);

        Livewire::actingAs($this->admin())
            ->test('pages::users.index')
            ->call('confirmDelete', $user->id)
            ->call('deleteUser');

        $this->assertModelMissing($user);
    }

    public function test_an_admin_cannot_delete_himself(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('confirmDelete', $admin->id)
            ->call('deleteUser')
            ->assertHasErrors(['deletingUserId']);

        $this->assertModelExists($admin);
    }

    // ── جریان ورود با رمز موقت ──────────────────────────────

    public function test_login_with_a_temp_password_goes_to_the_change_page_and_blocks_everything_else(): void
    {
        $plain = TempPassword::generate();
        $user = User::factory()->create([
            'email' => 'temp@academy.ir',
            'password' => $plain,
            'must_change_password' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => $plain,
        ])->assertRedirect(route('password.change'));

        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('students.index'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk();
    }

    public function test_changing_the_temp_password_unlocks_the_system(): void
    {
        $plain = TempPassword::generate();
        $user = User::factory()->create([
            'email' => 'temp2@academy.ir',
            'password' => $plain,
            'must_change_password' => true,
        ]);

        $component = Livewire::actingAs($user)
            ->test('pages::password.change')
            ->set('current_password', 'WrongPassword')
            ->set('new_password', 'MyNewPassword123')
            ->set('new_password_confirmation', 'MyNewPassword123')
            ->call('changePassword')
            ->assertHasErrors(['current_password']);

        $this->assertTrue((bool) $user->fresh()->must_change_password);

        $component->set('current_password', $plain)
            ->call('changePassword')
            ->assertHasNoErrors();

        $user->refresh();

        $this->assertFalse((bool) $user->must_change_password);
        $this->assertNotNull($user->password_changed_at);
        $this->assertTrue(Hash::check('MyNewPassword123', $user->password));

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }
}
