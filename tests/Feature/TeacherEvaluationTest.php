<?php

namespace Tests\Feature;

use App\Enums\EvaluationCriterion;
use App\Enums\Role;
use App\Models\Teacher;
use App\Models\TeacherEvaluation;
use App\Models\TeacherEvaluationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| ارزیابی عملکرد استاد (شماره 68)
|--------------------------------------------------------------------------|
| پنج معیار با نمرهٔ ۱ تا ۵، تاریخ شمسی ورودی/نمایش و میلادی ذخیره، ارزیاب
| از کاربر ورودکرده، میانگین در overall_score و تاریخچهٔ هر استاد.
*/

class TeacherEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private function scores(int $value = 4): array
    {
        return array_fill_keys(array_map(fn ($case) => $case->value, EvaluationCriterion::cases()), (string) $value);
    }

    public function test_page_access_roles(): void
    {
        foreach ([Role::Admin, Role::Deputy] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('teachers.evaluations'))
                ->assertOk();
        }

        foreach ([Role::Teacher, Role::Staff, Role::Reception, Role::Finance] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('teachers.evaluations'))
                ->assertForbidden();
        }

        auth()->logout();
        $this->get(route('teachers.evaluations'))->assertRedirect(route('login'));
    }

    public function test_an_evaluation_is_recorded_with_five_criteria_jalali_date_and_evaluator(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = Teacher::factory()->create();

        $this->actingAs($admin);

        Livewire::test('pages::teachers.evaluations.index')
            ->call('openCreate')
            ->set('evaluation_teacher_id', (string) $teacher->id)
            ->set('evaluation_date', '۱۴۰۵/۰۷/۱۲')
            ->set('scores.'.EvaluationCriterion::Teaching->value, '5')
            ->set('scores.'.EvaluationCriterion::Method->value, '4')
            ->set('scores.'.EvaluationCriterion::Discipline->value, '4')
            ->set('scores.'.EvaluationCriterion::Communication->value, '3')
            ->set('scores.'.EvaluationCriterion::Collaboration->value, '4')
            ->set('summary', 'تدریس خوب؛ حضور منظم')
            ->call('saveEvaluation')
            ->assertHasNoErrors()
            ->assertSet('showFormModal', false);

        $evaluation = TeacherEvaluation::query()->sole();

        $this->assertSame($teacher->id, $evaluation->teacher_id);
        $this->assertSame($admin->id, $evaluation->evaluator_id);
        $this->assertSame(miladi_date('1405/07/12'), $evaluation->evaluated_at->format('Y-m-d'));
        $this->assertSame(4.0, $evaluation->overall_score);
        $this->assertSame('تدریس خوب؛ حضور منظم', $evaluation->summary);
        $this->assertCount(5, $evaluation->items);
        $this->assertSame(5, $evaluation->items->firstWhere('criterion', EvaluationCriterion::Teaching)->score);

        $html = $this->actingAs($admin)
            ->get(route('teachers.evaluations'))
            ->assertOk()
            ->assertSee($teacher->full_name)
            ->assertSee(to_persian_digits('۱۴۰۵/۰۷/۱۲'))
            ->assertSee('۴')
            ->getContent();

        // تاریخ میلادی نباید در صفحه نشت کند
        $this->assertStringNotContainsString('2026-10-04', $html);
    }

    public function test_scores_outside_range_missing_score_invalid_and_future_date_are_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = Teacher::factory()->create();

        $this->actingAs($admin);

        // نمرهٔ بیرون بازه
        Livewire::test('pages::teachers.evaluations.index')
            ->call('openCreate')
            ->set('evaluation_teacher_id', (string) $teacher->id)
            ->set('evaluation_date', '۱۴۰۵/۰۷/۱۲')
            ->set('scores', $this->scores())
            ->set('scores.'.EvaluationCriterion::Teaching->value, '7')
            ->call('saveEvaluation')
            ->assertHasErrors(['scores.'.EvaluationCriterion::Teaching->value]);

        // معیار خالی
        $partial = $this->scores();
        unset($partial[EvaluationCriterion::Method->value]);

        Livewire::test('pages::teachers.evaluations.index')
            ->call('openCreate')
            ->set('evaluation_teacher_id', (string) $teacher->id)
            ->set('evaluation_date', '۱۴۰۵/۰۷/۱۲')
            ->set('scores', $partial)
            ->call('saveEvaluation')
            ->assertHasErrors(['scores.'.EvaluationCriterion::Method->value]);

        // تاریخ میلادی/نامعتبر
        Livewire::test('pages::teachers.evaluations.index')
            ->call('openCreate')
            ->set('evaluation_teacher_id', (string) $teacher->id)
            ->set('evaluation_date', '2026-10-04')
            ->set('scores', $this->scores())
            ->call('saveEvaluation')
            ->assertHasErrors(['evaluation_date']);

        // تاریخ آینده
        $future = jalali_date(today()->addDays(3));

        Livewire::test('pages::teachers.evaluations.index')
            ->call('openCreate')
            ->set('evaluation_teacher_id', (string) $teacher->id)
            ->set('evaluation_date', $future)
            ->set('scores', $this->scores())
            ->call('saveEvaluation')
            ->assertHasErrors(['evaluation_date']);

        $this->assertDatabaseCount('teacher_evaluations', 0);
        $this->assertDatabaseCount('teacher_evaluation_items', 0);
    }

    public function test_an_evaluation_is_edited_recalculates_average_and_keeps_history(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = Teacher::factory()->create();

        $evaluation = TeacherEvaluation::record(
            $teacher,
            miladi_date('1405/07/01'),
            array_map('intval', $this->scores(3)),
            'ارزیابی اولیه',
            $admin,
        );

        $this->actingAs($admin);

        Livewire::test('pages::teachers.evaluations.index')
            ->call('openEdit', $evaluation->id)
            ->assertSet('evaluation_date', '1405/07/01')
            ->assertSet('scores.'.EvaluationCriterion::Teaching->value, '3')
            ->set('scores', $this->scores(5))
            ->set('evaluation_date', '۱۴۰۵/۰۷/۱۵')
            ->set('summary', 'بهبود چشمگیر')
            ->call('saveEvaluation')
            ->assertHasNoErrors();

        $evaluation->refresh();
        $this->assertSame(5.0, $evaluation->overall_score);
        $this->assertSame(miladi_date('1405/07/15'), $evaluation->evaluated_at->format('Y-m-d'));
        $this->assertSame('بهبود چشمگیر', $evaluation->summary);
        $this->assertCount(5, $evaluation->items);
        $this->assertDatabaseCount('teacher_evaluations', 1);
        $this->assertDatabaseCount('teacher_evaluation_items', 5);
    }

    public function test_evaluation_can_be_viewed_in_details_and_deleted_with_confirmation(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = Teacher::factory()->create(['first_name' => 'مریم', 'last_name' => 'کریمی']);
        $evaluation = TeacherEvaluation::record($teacher, miladi_date('1405/07/03'), array_map('intval', $this->scores(4)), null, $admin);

        $this->actingAs($admin);

        Livewire::test('pages::teachers.evaluations.index')
            ->call('openDetails', $evaluation->id)
            ->assertSee(EvaluationCriterion::Discipline->label())
            ->assertSee('۴ — خوب');

        Livewire::test('pages::teachers.evaluations.index')
            ->call('confirmDelete', $evaluation->id)
            ->assertSet('showDeleteModal', true)
            ->call('deleteEvaluation')
            ->assertSet('showDeleteModal', false);

        $this->assertDatabaseMissing('teacher_evaluations', ['id' => $evaluation->id]);
        $this->assertDatabaseCount('teacher_evaluation_items', 0);
    }

    public function test_filter_by_teacher_shows_only_that_teachers_history_newest_first(): void
    {
        $admin = User::factory()->admin()->create();
        $first = Teacher::factory()->create(['first_name' => 'استاد', 'last_name' => 'اول']);
        $second = Teacher::factory()->create(['first_name' => 'استاد', 'last_name' => 'دوم']);

        TeacherEvaluation::record($first, miladi_date('1405/06/01'), array_map('intval', $this->scores(3)), 'قدیمی اول', $admin);
        TeacherEvaluation::record($first, miladi_date('1405/07/05'), array_map('intval', $this->scores(5)), 'تازه اول', $admin);
        TeacherEvaluation::record($second, miladi_date('1405/07/06'), array_map('intval', $this->scores(2)), 'ارزیابی دوم', $admin);

        $this->actingAs($admin);

        $component = Livewire::test('pages::teachers.evaluations.index')
            ->set('teacherFilter', (string) $first->id)
            ->assertSee('تازه اول')
            ->assertSee('قدیمی اول')
            ->assertDontSee('ارزیابی دوم');

        $shown = $component->instance()->evaluations;
        $this->assertSame(['تازه اول', 'قدیمی اول'], $shown->pluck('summary')->all());
        $this->assertSame(4.0, (float) $component->instance()->filteredStats['average']);
    }

    public function test_mount_reads_teacher_query_and_teacher_page_links_to_evaluations(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = Teacher::factory()->create();
        $evaluation = TeacherEvaluation::record($teacher, miladi_date('1405/07/07'), array_map('intval', $this->scores(4)), 'بازخورد استاد', $admin);

        $this->actingAs($admin)
            ->get(route('teachers.evaluations', ['teacher' => $teacher->id]))
            ->assertOk()
            ->assertSee('بازخورد استاد');

        Livewire::actingAs($admin)
            ->test('pages::teachers.index')
            ->call('viewTeacher', $teacher->id)
            ->assertSee('ارزیابی عملکرد')
            ->assertSee('بازخورد استاد')
            ->assertSee(to_persian_digits('۱۴۰۵/۰۷/۰۷'))
            ->assertSee(route('teachers.evaluations', ['teacher' => $teacher->id]));
    }

    public function test_model_enforces_score_range_and_record_requires_all_criteria(): void
    {
        $teacher = Teacher::factory()->create();
        $evaluation = TeacherEvaluation::record($teacher, miladi_date('1405/07/08'), array_map('intval', $this->scores(4)));

        try {
            TeacherEvaluationItem::create([
                'teacher_evaluation_id' => $evaluation->id,
                'criterion' => EvaluationCriterion::Teaching->value,
                'score' => 9,
            ]);
            $this->fail('نمرهٔ ۹ باید رد شود.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('score', $exception->errors());
        }

        $this->expectException(ValidationException::class);

        $incomplete = $this->scores();
        unset($incomplete[EvaluationCriterion::Collaboration->value]);

        TeacherEvaluation::record($teacher, miladi_date('1405/07/09'), array_map('intval', $incomplete));
    }
}
