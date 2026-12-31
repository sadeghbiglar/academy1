<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\Role;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| پایهٔ تحصیلی دانش‌آموز (شماره 98 — بخش ۲/۶)
|--------------------------------------------------------------------------
| ستون grade_level_id روی students، انتخاب پایه در فرم، نمایش در پرونده و
| فهرست با فیلتر. پایهٔ دانش‌آموز همان ورودی واجدیت ثبت‌نام است.
*/

class StudentGradeLevelTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'first_name' => 'علی',
        'last_name' => 'رضایی',
        'national_code' => '1234567891',
        'father_name' => 'محمد',
        'birth_date' => '1380/05/12',
        'gender' => Gender::Male,
        'mobile' => '09123456789',
        'guardian_name' => 'محمد رضایی',
        'guardian_mobile' => '09120000000',
        'province' => 'زنجان',
        'city' => 'ابهر',
        'address' => 'خیابان اصلی، پلاک ۱۲',
    ];

    private function level(string $name, string $code, int $order = 1): GradeLevel
    {
        return GradeLevel::create(['name' => $name, 'code' => $code, 'sort_order' => $order]);
    }

    public function test_schema_has_a_nullable_grade_level_on_students(): void
    {
        $this->assertTrue(Schema::hasColumn('students', 'grade_level_id'));

        $column = collect(Schema::getColumns('students'))
            ->firstWhere('name', 'grade_level_id');

        $this->assertNotNull($column, 'ستون grade_level_id باید وجود داشته باشد');
        $this->assertTrue($column['nullable'], 'پایهٔ دانش‌آموز باید اختیاری باشد');
    }

    public function test_student_links_to_its_grade_level_and_the_level_keeps_the_student_on_delete(): void
    {
        $level = $this->level('دهم', '10');
        $student = Student::factory()->create(['grade_level_id' => $level->id]);

        $this->assertTrue($student->gradeLevel->is($level));
        $this->assertSame('دهم', $student->gradeLevelLabel());

        // nullOnDelete: حذف پایه نباید دانش‌آموز را از بین ببرد
        $level->delete();

        $this->assertNull($student->fresh()->grade_level_id);
        $this->assertDatabaseCount('students', 1);
    }

    public function test_create_form_saves_the_selected_grade_level(): void
    {
        $level = $this->level('یازدهم', '11');

        Livewire::test('pages::students.index')
            ->set(self::VALID)
            ->set('new_grade_level_id', (string) $level->id)
            ->call('saveStudent')
            ->assertHasNoErrors();

        $this->assertSame(
            $level->id,
            Student::query()->where('national_code', '1234567891')->sole()->grade_level_id,
        );
    }

    public function test_create_rejects_a_grade_level_that_does_not_exist(): void
    {
        $this->level('دهم', '10');

        Livewire::test('pages::students.index')
            ->set(self::VALID)
            ->set('new_grade_level_id', '999')
            ->call('saveStudent')
            ->assertHasErrors(['new_grade_level_id']);

        $this->assertDatabaseCount('students', 0);
    }

    public function test_edit_form_is_prefilled_and_updates_the_grade_level(): void
    {
        $tenth = $this->level('دهم', '10');
        $eleventh = $this->level('یازدهم', '11', 2);
        $student = Student::factory()->create(['grade_level_id' => $tenth->id]);

        Livewire::test('pages::students.index')
            ->call('editStudent', $student->id)
            ->assertSet('edit_grade_level_id', (string) $tenth->id)
            ->set('edit_grade_level_id', (string) $eleventh->id)
            ->call('updateStudent')
            ->assertHasNoErrors();

        $this->assertSame($eleventh->id, $student->fresh()->grade_level_id);
    }

    public function test_an_invalid_grade_level_never_overwrites_the_saved_one(): void
    {
        $level = $this->level('دهم', '10');
        $student = Student::factory()->create(['grade_level_id' => $level->id]);

        Livewire::test('pages::students.index')
            ->call('editStudent', $student->id)
            ->set('edit_grade_level_id', '999')
            ->call('updateStudent')
            ->assertHasErrors(['edit_grade_level_id']);

        $this->assertSame($level->id, $student->fresh()->grade_level_id);
    }

    public function test_students_list_shows_the_grade_and_filters_by_it(): void
    {
        $tenth = $this->level('دهم', '10');
        $eleventh = $this->level('یازدهم', '11', 2);

        Student::factory()->create([
            'first_name' => 'مریم',
            'grade_level_id' => $tenth->id,
        ]);
        Student::factory()->create([
            'first_name' => 'پارسا',
            'grade_level_id' => $eleventh->id,
        ]);
        Student::factory()->create(['first_name' => 'سارا']); // بدون پایه

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test('pages::students.index')
            ->assertSee('دهم')
            ->assertSee('یازدهم')
            ->set('gradeLevelFilter', (string) $tenth->id)
            ->assertSee('مریم')
            ->assertDontSee('پارسا')
            ->set('gradeLevelFilter', '')
            ->assertSee('سارا');
    }

    public function test_student_record_page_shows_the_grade_level(): void
    {
        $level = $this->level('دهم', '10');
        $student = Student::factory()->create(['grade_level_id' => $level->id]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('پایهٔ تحصیلی')
            ->assertSee('دهم');
    }

    public function test_a_student_without_a_grade_shows_a_dash_not_an_error(): void
    {
        $student = Student::factory()->create(['grade_level_id' => null]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('students.show', $student))
            ->assertOk()
            ->assertSee('پایهٔ تحصیلی')
            ->assertSee('—');
    }

    public function test_the_grade_field_sits_behind_the_students_route_roles(): void
    {
        $this->level('دهم', '10');

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get(route('students.index'))
            ->assertOk()
            ->assertSee('پایه');

        $this->actingAs(User::factory()->role(Role::Teacher)->create())
            ->get(route('students.index'))
            ->assertForbidden();
    }
}
