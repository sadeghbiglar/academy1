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
| نقش «کارمند» (شماره 87)
|--------------------------------------------------------------------------|
| کارمند امور دفتری است: پرونده دانش‌آموزان، ثبت‌نام، دوره‌ها و مالی اولیه را
| می‌بیند، ولی به نمره، حضور، اساتید، گزارش‌های مدیریتی و تنظیمات راه ندارد.
*/

class StaffRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_sections_are_the_front_office_sections(): void
    {
        $this->assertSame(
            ['dashboard', 'students', 'courses', 'enrollments', 'finance', 'profile'],
            array_map(fn (Section $section) => $section->value, Role::Staff->sections()),
        );
        $this->assertSame('کارمند', Role::Staff->label());
        $this->assertFalse(Role::Staff->isPrivileged());
    }

    public function test_staff_can_open_students_courses_and_finance(): void
    {
        $staff = User::factory()->role(Role::Staff)->create();

        $this->actingAs($staff)->get(route('students.index'))->assertOk();
        $this->actingAs($staff)->get(route('courses.index'))->assertOk();
        $this->actingAs($staff)->get(route('finance.index'))->assertOk();
        $this->actingAs($staff)->get(route('profile'))->assertOk();
    }

    public function test_staff_is_forbidden_from_grades_attendance_teachers_reports_settings_and_users(): void
    {
        $staff = User::factory()->role(Role::Staff)->create();

        foreach (['attendance.index', 'teachers.index', 'reports.academic', 'reports.profit-and-loss', 'settings.index', 'users.index'] as $route) {
            $this->actingAs($staff)->get(route($route))->assertForbidden();
        }
    }

    public function test_admin_can_create_a_staff_account_with_a_temp_password(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('pages::users.index')
            ->call('openCreate')
            ->set([
                'name' => 'کارمند جدید',
                'email' => 'staff@academy.ir',
                'role' => Role::Staff->value,
            ])
            ->call('saveUser')
            ->assertHasNoErrors();

        $created = User::query()->where('email', 'staff@academy.ir')->sole();

        $this->assertSame(Role::Staff, $created->role);
        $this->assertTrue((bool) $created->must_change_password);
    }

    public function test_staff_sees_the_students_link_in_the_menu(): void
    {
        $html = $this->actingAs(User::factory()->role(Role::Staff)->create())
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('href="'.route('students.index').'"', $html);
        $this->assertStringNotContainsString('href="'.route('teachers.index').'"', $html);
    }
}
