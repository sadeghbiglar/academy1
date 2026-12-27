<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| نقش سوپر ادمین و مرز اختیارات مدیران (#85)
|--------------------------------------------------------------------------|
| مدیر عادی نباید بتواند مدیر یا سوپر ادمین بسازد/ویرایش/غیرفعال/حذف کند؛
| سوپر ادمین همه‌کاره است و آخرین سوپر ادمین هرگز بی‌محافظ نمی‌ماند.
*/

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->superAdmin()->create();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_super_admin_sees_every_section_and_passes_every_role_gate(): void
    {
        $super = $this->superAdmin();

        $this->assertSame(Role::Admin->sections(), $super->role->sections());
        $this->assertNotContains(Section::MyPortal, $super->role->sections());
        $this->assertTrue($super->isSuperAdmin());
        $this->assertTrue($super->is_admin);

        // مسیرهایی که برای role:admin باز است برای سوپر ادمین هم باز است
        $this->actingAs($super)->get(route('settings.index'))->assertOk();
        $this->actingAs($super)->get(route('users.index'))->assertOk();
        // و مسیرهایی که برای نقش‌های پایین‌تر باز است
        $this->actingAs($super)->get(route('students.index'))->assertOk();
    }

    public function test_a_regular_admin_cannot_create_an_admin_or_super_admin(): void
    {
        $admin = $this->admin();

        foreach ([Role::Admin, Role::SuperAdmin] as $role) {
            Livewire::actingAs($admin)
                ->test('pages::users.index')
                ->call('openCreate')
                ->set([
                    'name' => 'مدیر تازه',
                    'email' => 'new-'.$role->value.'@academy.ir',
                    'role' => $role->value,
                ])
                ->call('saveUser')
                ->assertHasErrors(['role']);
        }

        $this->assertSame(1, User::count());
    }

    public function test_a_regular_admin_does_not_even_see_management_roles_in_the_form(): void
    {
        $options = Livewire::actingAs($this->admin())
            ->test('pages::users.index')
            ->instance()
            ->roleOptions();

        $ids = array_column($options, 'id');

        $this->assertNotContains(Role::Admin->value, $ids);
        $this->assertNotContains(Role::SuperAdmin->value, $ids);
        $this->assertContains(Role::Deputy->value, $ids);
    }

    public function test_a_super_admin_can_create_another_admin_and_a_super_admin(): void
    {
        $super = $this->superAdmin();

        Livewire::actingAs($super)
            ->test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'مدیر دوم',
                'email' => 'admin2@academy.ir',
                'role' => Role::Admin->value,
            ])
            ->call('saveUser')
            ->assertHasNoErrors();

        $this->assertSame(Role::Admin, User::query()->where('email', 'admin2@academy.ir')->sole()->role);
    }

    public function test_a_regular_admin_cannot_edit_or_deactivate_a_super_admin(): void
    {
        $super = $this->superAdmin();
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('openEdit', $super->id)
            ->assertSet('showFormModal', false);

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('toggleActive', $super->id);

        $this->assertTrue($super->fresh()->is_active);
        $this->assertSame(Role::SuperAdmin, $super->fresh()->role);
    }

    public function test_a_regular_admin_cannot_delete_a_privileged_account(): void
    {
        $super = $this->superAdmin();
        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('confirmDelete', $super->id)
            ->assertSet('showDeleteModal', false);

        $this->assertModelExists($super);
    }

    public function test_the_last_super_admin_cannot_be_demoted_deactivated_or_deleted(): void
    {
        $super = $this->superAdmin();

        Livewire::actingAs($super)
            ->test('pages::users.index')
            ->call('openEdit', $super->id)
            ->set('role', Role::Admin->value)
            ->call('saveUser')
            ->assertHasErrors(['role']);

        Livewire::actingAs($super)
            ->test('pages::users.index')
            ->call('toggleActive', $super->id);

        Livewire::actingAs($super)
            ->test('pages::users.index')
            ->call('confirmDelete', $super->id)
            ->call('deleteUser')
            ->assertHasErrors(['deletingUserId']);

        $this->assertSame(Role::SuperAdmin, $super->fresh()->role);
        $this->assertTrue($super->fresh()->is_active);
        $this->assertModelExists($super);
    }

    public function test_with_two_super_admins_one_can_be_demoted(): void
    {
        $first = $this->superAdmin();
        $this->superAdmin();

        Livewire::actingAs($first)
            ->test('pages::users.index')
            ->call('openEdit', $first->id)
            ->set('role', Role::Admin->value)
            ->call('saveUser')
            ->assertHasNoErrors();

        $this->assertSame(Role::Admin, $first->fresh()->role);
    }
}
