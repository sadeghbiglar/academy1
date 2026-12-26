<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\Role;
use App\Models\Course;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| ایجاد، ویرایش، حذف و جزئیات استاد (#5 تا #8)
|--------------------------------------------------------------------------|
| صفحهٔ اساتید فقط فهرست و جستجو داشت؛ استاد فقط از seeder/factory می‌آمد و
| هیچ راهی برای ثبتش از داخل سامانه نبود.
*/

class TeacherCrudTest extends TestCase
{
    use RefreshDatabase;

    /** کد ملی معتبر ۱۰ رقمی (الگوریتم رقم کنترل). */
    private const VALID_CODE = '0440256054';

    private function fill(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'مریم',
            'last_name' => 'کاظمی',
            'national_code' => self::VALID_CODE,
            'father_name' => 'حسن',
            'birth_date' => '1986-05-12',
            'gender' => Gender::Female->value,
            'mobile' => '09123456789',
            'phone' => '02412345678',
            'email' => 'maryam@academy.ir',
            'subject' => 'ریاضی',
            'hire_date' => '2024-09-01',
        ], $overrides);
    }

    // ── ایجاد ────────────────────────────────────────────────

    public function test_a_teacher_is_created_from_the_page(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set('showFormModal', true)
            ->set($this->fill())
            ->call('saveTeacher')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $teacher = Teacher::sole();

        $this->assertSame('مریم', $teacher->first_name);
        $this->assertSame('کاظمی', $teacher->last_name);
        $this->assertSame('1986-05-12', $teacher->birth_date->toDateString());
        $this->assertSame('2024-09-01', $teacher->hire_date->toDateString());
        $this->assertSame(Gender::Female, $teacher->gender);
    }

    public function test_persian_digits_in_national_code_and_mobile_are_normalized(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill([
                'national_code' => '۰۴۴۰۲۵۶۰۵۴',
                'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
            ]))
            ->call('saveTeacher')
            ->assertHasNoErrors();

        $teacher = Teacher::sole();

        $this->assertSame(self::VALID_CODE, $teacher->national_code);
        $this->assertSame('09123456789', $teacher->mobile);
    }

    public function test_optional_fields_may_be_left_empty(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill([
                'father_name' => '',
                'birth_date' => '',
                'phone' => '',
                'email' => '',
                'subject' => '',
                'hire_date' => '',
            ]))
            ->call('saveTeacher')
            ->assertHasNoErrors();

        $teacher = Teacher::sole();

        // رشتهٔ خالی نباید به ستون date برود (وگرنه Carbon خطا می‌دهد)
        $this->assertNull($teacher->birth_date);
        $this->assertNull($teacher->hire_date);
        $this->assertNull($teacher->email);
    }

    // ── اعتبارسنجی ──────────────────────────────────────────

    public function test_required_fields_are_enforced(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set('first_name', '')
            ->set('last_name', '')
            ->set('national_code', '')
            ->set('gender', '')
            ->set('mobile', '')
            ->call('saveTeacher')
            ->assertHasErrors(['first_name', 'last_name', 'national_code', 'gender', 'mobile']);

        $this->assertSame(0, Teacher::count());
    }

    public function test_an_invalid_national_code_is_rejected(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill(['national_code' => '1234567890']))
            ->call('saveTeacher')
            ->assertHasErrors(['national_code']);

        $this->assertSame(0, Teacher::count());
    }

    public function test_an_invalid_mobile_is_rejected(): void
    {
        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill(['mobile' => '02122222222']))
            ->call('saveTeacher')
            ->assertHasErrors(['mobile']);

        $this->assertSame(0, Teacher::count());
    }

    public function test_a_national_code_cannot_be_used_twice(): void
    {
        Teacher::factory()->create(['national_code' => self::VALID_CODE]);

        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill())
            ->call('saveTeacher')
            ->assertHasErrors(['national_code']);

        $this->assertSame(1, Teacher::count());
    }

    public function test_a_mobile_cannot_be_used_twice(): void
    {
        Teacher::factory()->create(['mobile' => '09123456789']);

        Livewire::test('pages::teachers.index')
            ->call('openCreate')
            ->set($this->fill())
            ->call('saveTeacher')
            ->assertHasErrors(['mobile']);

        $this->assertSame(1, Teacher::count());
    }

    // ── ویرایش ──────────────────────────────────────────────

    public function test_the_form_is_filled_with_the_teacher_and_saves_changes(): void
    {
        $teacher = Teacher::factory()->create([
            'first_name' => 'قدیمی',
            'last_name' => 'نام',
            'national_code' => self::VALID_CODE,
            'mobile' => '09123456789',
            'email' => 'old@academy.ir',
        ]);

        Livewire::test('pages::teachers.index')
            ->call('openEdit', $teacher->id)
            ->assertSet('first_name', 'قدیمی')
            ->assertSet('mobile', '09123456789')
            ->set('first_name', 'جدید')
            ->set('email', 'new@academy.ir')
            ->call('saveTeacher')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $teacher->refresh();

        $this->assertSame('جدید', $teacher->first_name);
        $this->assertSame('new@academy.ir', $teacher->email);
        $this->assertSame(1, Teacher::count());
    }

    public function test_editing_a_teacher_does_not_collide_with_his_own_unique_fields(): void
    {
        $teacher = Teacher::factory()->create([
            'national_code' => self::VALID_CODE,
            'mobile' => '09123456789',
        ]);

        Livewire::test('pages::teachers.index')
            ->call('openEdit', $teacher->id)
            ->set('first_name', 'تغییر')
            ->call('saveTeacher')
            ->assertHasNoErrors();

        $this->assertSame('تغییر', $teacher->fresh()->first_name);
    }

    // ── جزئیات ──────────────────────────────────────────────

    public function test_the_details_modal_shows_the_teacher(): void
    {
        $teacher = Teacher::factory()->create([
            'first_name' => 'سعید',
            'last_name' => 'نوری',
            'subject' => 'فیزیک',
            'birth_date' => '1986-05-12',
        ]);

        Livewire::test('pages::teachers.index')
            ->call('viewTeacher', $teacher->id)
            ->assertSet('showViewModal', true)
            ->assertSee('سعید نوری')
            ->assertSee('فیزیک')
            // تاریخ تولد شمسی و با ارقام فارسی
            ->assertSee('۱۳۶۵/۰۲/۲۲');
    }

    // ── حذف ─────────────────────────────────────────────────

    public function test_a_teacher_is_deleted_only_after_confirmation(): void
    {
        $teacher = Teacher::factory()->create();

        $component = Livewire::test('pages::teachers.index')
            ->call('confirmDelete', $teacher->id)
            ->assertSet('showDeleteModal', true);

        $this->assertModelExists($teacher);

        $component->call('deleteTeacher')
            ->assertSet('showDeleteModal', false);

        $this->assertModelMissing($teacher);
    }

    public function test_deleting_a_teacher_keeps_his_courses_but_clears_the_owner(): void
    {
        $teacher = Teacher::factory()->create();

        $course = Course::factory()->create(['teacher_id' => $teacher->id]);

        Livewire::test('pages::teachers.index')
            ->call('confirmDelete', $teacher->id)
            ->call('deleteTeacher');

        $this->assertModelMissing($teacher);
        $this->assertModelExists($course);
        $this->assertNull($course->fresh()->teacher_id);
    }

    // ── دسترسی ──────────────────────────────────────────────

    public function test_a_role_without_teachers_access_cannot_open_the_page(): void
    {
        // مسیر فقط admin و deputy است؛ امور مالی و دبیر نباید حتی فهرست را ببینند
        $this->actingAs(User::factory()->create(['role' => Role::Finance]))
            ->get('/teachers')
            ->assertForbidden();
    }
}
