<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| پایه‌ها و مقاطع تحصیلی (شماره 94)
|--------------------------------------------------------------------------|
| جدول و مدل با کد یکتا و اعتبارسنجی؛ مدیریت در تنظیمات فقط مدیر؛ اتصال به
| درس و دوره، نمایش پایه در فهرست دوره‌ها و فیلتر بر اساس آن.
*/

class GradeLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_has_grade_levels_and_nullable_links_on_subjects_and_courses(): void
    {
        $this->assertTrue(Schema::hasTable('grade_levels'));
        $this->assertTrue(Schema::hasColumns('grade_levels', ['name', 'code', 'sort_order', 'is_active']));
        $this->assertTrue(Schema::hasColumn('subjects', 'grade_level_id'));
        $this->assertTrue(Schema::hasColumn('courses', 'grade_level_id'));
    }

    public function test_model_normalizes_and_rejects_invalid_or_duplicate_values(): void
    {
        $level = GradeLevel::create(['name' => '  دهم  ', 'code' => ' 10 ', 'sort_order' => 2]);

        $this->assertSame('دهم', $level->name);
        $this->assertSame('10', $level->code);
        $this->assertTrue($level->is_active);

        foreach ([
            ['name' => ' ', 'code' => '11'],
            ['name' => 'یازدهم', 'code' => ''],
            ['name' => 'یازدهم', 'code' => 'bad code!'],
            ['name' => 'یازدهم', 'code' => '11', 'sort_order' => -1],
            ['name' => 'دهم', 'code' => '12'],
            ['name' => 'یازدهم', 'code' => '10'],
        ] as $attributes) {
            try {
                GradeLevel::create($attributes);
                $this->fail('باید رد می‌شد: '.json_encode($attributes, JSON_UNESCAPED_UNICODE));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertDatabaseCount('grade_levels', 1);
    }

    public function test_relations_link_subjects_and_courses_to_grade_levels(): void
    {
        $level = GradeLevel::create(['name' => 'دهم', 'code' => '10']);
        $subject = Subject::factory()->create(['grade_level_id' => $level->id]);
        $course = Course::factory()->create(['subject_id' => $subject->id, 'grade_level_id' => $level->id]);

        $this->assertTrue($subject->gradeLevel->is($level));
        $this->assertTrue($course->gradeLevel->is($level));
        $this->assertCount(1, $level->subjects);
        $this->assertCount(1, $level->courses);
    }

    public function test_settings_page_is_admin_only(): void
    {
        GradeLevel::create(['name' => 'دهم', 'code' => '10']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('settings.grade-levels'))
            ->assertOk()
            ->assertSee('پایه‌ها و مقاطع تحصیلی')
            ->assertSee('دهم');

        foreach ([Role::Deputy, Role::Finance, Role::Staff, Role::Reception, Role::Teacher, Role::Student] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('settings.grade-levels'))
                ->assertForbidden();
        }

        auth()->logout();
        $this->get(route('settings.grade-levels'))->assertRedirect(route('login'));
    }

    public function test_admin_can_create_edit_toggle_and_delete_unused_levels(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.grade-levels')
            ->set('name', 'یازدهم')
            ->set('code', '11')
            ->set('sortOrder', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('یازدهم');

        $level = GradeLevel::query()->where('code', '11')->sole();
        $this->assertSame(3, $level->sort_order);

        Livewire::test('pages::settings.grade-levels')
            ->call('edit', $level->id)
            ->assertSet('name', 'یازدهم')
            ->set('name', 'پایه یازدهم')
            ->set('sortOrder', '1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('پایه یازدهم', $level->fresh()->name);
        $this->assertSame(1, $level->fresh()->sort_order);

        Livewire::test('pages::settings.grade-levels')
            ->call('toggleActive', $level->id);
        $this->assertFalse($level->fresh()->is_active);

        Livewire::test('pages::settings.grade-levels')
            ->call('toggleActive', $level->id);
        $this->assertTrue($level->fresh()->is_active);

        Livewire::test('pages::settings.grade-levels')
            ->call('delete', $level->id);
        $this->assertDatabaseMissing('grade_levels', ['id' => $level->id]);
    }

    public function test_level_used_by_subject_or_course_cannot_be_deleted(): void
    {
        $level = GradeLevel::create(['name' => 'دهم', 'code' => '10']);
        Subject::factory()->create(['grade_level_id' => $level->id]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.grade-levels')
            ->call('delete', $level->id)
            ->assertSee('حذف نشد');

        $this->assertDatabaseHas('grade_levels', ['id' => $level->id]);
    }

    public function test_duplicate_or_invalid_input_is_rejected_by_the_settings_form(): void
    {
        GradeLevel::create(['name' => 'دهم', 'code' => '10']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::settings.grade-levels')
            ->set('name', 'دهم')
            ->set('code', '10')
            ->call('save')
            ->assertHasErrors(['name', 'code']);

        Livewire::test('pages::settings.grade-levels')
            ->set('name', ' ')
            ->set('code', 'bad code')
            ->set('sortOrder', '-5')
            ->call('save')
            ->assertHasErrors(['name', 'code', 'sortOrder']);

        $this->assertDatabaseCount('grade_levels', 1);
    }

    public function test_courses_list_displays_grade_level_and_filters_by_it_with_subject_fallback(): void
    {
        $tenth = GradeLevel::create(['name' => 'دهم', 'code' => '10', 'sort_order' => 1]);
        $eleventh = GradeLevel::create(['name' => 'یازدهم', 'code' => '11', 'sort_order' => 2]);
        $inactive = GradeLevel::create(['name' => 'بازنشسته', 'code' => 'old', 'is_active' => false]);

        $direct = Course::factory()->create(['title' => 'ریاضی دهم مستقیم', 'grade_level_id' => $tenth->id]);
        $viaSubject = Course::factory()->create([
            'title' => 'فیزیک از طریق درس',
            'subject_id' => Subject::factory()->create(['grade_level_id' => $tenth->id])->id,
            'grade_level_id' => null,
        ]);
        $other = Course::factory()->create([
            'title' => 'ادبیات یازدهم',
            'subject_id' => Subject::factory()->create(['grade_level_id' => $eleventh->id])->id,
            'grade_level_id' => null,
        ]);
        $retired = Course::factory()->create(['title' => 'دورهٔ پایهٔ غیرفعال', 'grade_level_id' => $inactive->id]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.index')
            ->assertSee('ریاضی دهم مستقیم')
            ->assertSee('فیزیک از طریق درس')
            ->assertSee('ادبیات یازدهم')
            ->assertSee('دهم')
            ->assertSee('یازدهم')
            ->assertSee('بازنشسته')
            ->set('gradeLevelFilter', (string) $tenth->id)
            ->assertSee('ریاضی دهم مستقیم')
            ->assertSee('فیزیک از طریق درس')
            ->assertDontSee('ادبیات یازدهم')
            ->assertDontSee('دورهٔ پایهٔ غیرفعال')
            ->set('gradeLevelFilter', (string) $eleventh->id)
            ->assertSee('ادبیات یازدهم')
            ->assertDontSee('ریاضی دهم مستقیم');
    }

    public function test_course_can_be_created_with_grade_level(): void
    {
        $level = GradeLevel::create(['name' => 'دهم', 'code' => '10']);
        $subject = Subject::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.index')
            ->set('new_title', 'دورهٔ پایه‌دار')
            ->set('new_subject_id', (string) $subject->id)
            ->set('new_grade_level_id', (string) $level->id)
            ->set('new_capacity', '20')
            ->set('new_session_count', '10')
            ->set('new_session_duration', '90')
            ->set('new_base_fee', '5000000')
            ->call('createCourse')
            ->assertHasNoErrors();

        $course = Course::query()->where('title', 'دورهٔ پایه‌دار')->sole();
        $this->assertSame($level->id, $course->grade_level_id);
    }
}
