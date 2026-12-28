<?php

namespace Tests\Feature;

use App\Enums\ResourceKind;
use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseChapter;
use App\Models\CourseResource;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| سرفصل و منابع دوره (شماره 69)
|--------------------------------------------------------------------------|
| فصل‌ها ترتیب دارند و منابع به فصل یا کل دوره می‌چسبند. ویرایش فقط مدیر،
| معاون و دبیر خودِ دوره؛ بقیه نقش‌ها فقط مشاهده می‌کنند و اکشن‌ها ۴۰۳ دهند.
*/

class CurriculumTest extends TestCase
{
    use RefreshDatabase;

    private function teacherUser(?Teacher $teacher = null): User
    {
        $teacher ??= Teacher::factory()->create();

        return User::factory()->role(Role::Teacher)->create(['teacher_id' => $teacher->id]);
    }

    public function test_page_access_roles(): void
    {
        $course = Course::factory()->create();

        foreach ([Role::Admin, Role::Deputy, Role::Staff, Role::Reception, Role::Teacher] as $role) {
            $user = User::factory()->role($role)->create();

            $this->actingAs($user)
                ->get(route('courses.curriculum', $course))
                ->assertOk()
                ->assertSee('سرفصل');
        }

        $finance = User::factory()->role(Role::Finance)->create();
        $this->actingAs($finance)->get(route('courses.curriculum', $course))->assertForbidden();

        auth()->logout();
        $this->get(route('courses.curriculum', $course))->assertRedirect(route('login'));
    }

    public function test_admin_creates_edits_and_orders_chapters(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $course = Course::factory()->create();

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateChapter')
            ->set('chapter_title', 'فصل اول: مفاهیم پایه')
            ->set('chapter_description', 'آشنایی با مفاهیم')
            ->call('saveChapter')
            ->assertHasNoErrors()
            ->call('openCreateChapter')
            ->set('chapter_title', 'فصل دوم: تمرین')
            ->call('saveChapter')
            ->assertHasNoErrors();

        $chapters = $course->chapters()->get();
        $this->assertCount(2, $chapters);
        $this->assertSame([1, 2], $chapters->pluck('position')->all());
        $this->assertSame(['فصل اول: مفاهیم پایه', 'فصل دوم: تمرین'], $chapters->pluck('title')->all());

        // جابه‌جایی: فصل دوم بالا می‌آید
        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('moveChapter', $chapters[1]->id, -1);

        $this->assertSame(
            ['فصل دوم: تمرین', 'فصل اول: مفاهیم پایه'],
            $course->chapters()->pluck('title')->all(),
        );
        $this->assertSame([1, 2], $course->chapters()->pluck('position')->all());

        // ویرایش
        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openEditChapter', $chapters[0]->id)
            ->assertSet('chapter_title', 'فصل اول: مفاهیم پایه')
            ->set('chapter_title', 'فصل اول: مبانی')
            ->call('saveChapter')
            ->assertHasNoErrors();

        $this->assertSame('فصل اول: مبانی', $chapters[0]->fresh()->title);
    }

    public function test_blank_chapter_title_is_rejected_by_form_and_model(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $course = Course::factory()->create();

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateChapter')
            ->set('chapter_title', '')
            ->call('saveChapter')
            ->assertHasErrors(['chapter_title']);

        $this->expectException(ValidationException::class);
        CourseChapter::create(['course_id' => $course->id, 'title' => '   ']);
    }

    public function test_deleting_a_chapter_cascades_its_resources_and_renumbers(): void
    {
        $course = Course::factory()->create();
        $first = CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل یک']);
        $second = CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل دو']);
        CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل سه']);

        $resource = CourseResource::create([
            'course_id' => $course->id,
            'chapter_id' => $first->id,
            'kind' => ResourceKind::Book,
            'title' => 'کتاب فصل یک',
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('confirmDeleteChapter', $first->id)
            ->assertSet('deletingChapterResources', 1)
            ->assertSee('کتاب فصل یک')
            ->call('deleteChapter')
            ->assertSet('showDeleteChapterModal', false);

        $this->assertDatabaseMissing('course_chapters', ['id' => $first->id]);
        $this->assertDatabaseMissing('course_resources', ['id' => $resource->id]);
        $this->assertSame([1, 2], $course->chapters()->pluck('position')->all());
        $this->assertSame(['فصل دو', 'فصل سه'], $course->chapters()->pluck('title')->all());
        $this->assertSame($second->id, $course->chapters()->first()->id);
    }

    public function test_a_teacher_manages_only_their_own_course_and_others_are_read_only(): void
    {
        $ownTeacher = Teacher::factory()->create();
        $otherTeacher = Teacher::factory()->create();
        $ownCourse = Course::factory()->create(['teacher_id' => $ownTeacher->id]);
        $otherCourse = Course::factory()->create(['teacher_id' => $otherTeacher->id]);

        $chapter = CourseChapter::create(['course_id' => $otherCourse->id, 'title' => 'فصل موجود']);

        $teacher = $this->teacherUser($ownTeacher);

        Livewire::actingAs($teacher)
            ->test('pages::courses.curriculum.index', ['course' => $ownCourse])
            ->call('openCreateChapter')
            ->set('chapter_title', 'فصل جدید')
            ->call('saveChapter')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('course_chapters', ['course_id' => $ownCourse->id, 'title' => 'فصل جدید']);

        Livewire::actingAs($teacher)
            ->test('pages::courses.curriculum.index', ['course' => $otherCourse])
            ->assertSee('فقط مشاهده')
            ->assertSee('فصل موجود')
            ->assertDontSee('فصل تازه')
            ->call('openCreateChapter')
            ->assertForbidden();

        Livewire::actingAs($teacher)
            ->test('pages::courses.curriculum.index', ['course' => $otherCourse])
            ->call('deleteChapter')
            ->assertForbidden();

        $this->assertDatabaseHas('course_chapters', ['id' => $chapter->id]);
    }

    public function test_staff_and_reception_can_view_but_any_mutation_is_forbidden(): void
    {
        foreach ([Role::Staff, Role::Reception] as $role) {
            $course = Course::factory()->create();
            CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل نمایشی']);
            $user = User::factory()->role($role)->create();

            Livewire::actingAs($user)
                ->test('pages::courses.curriculum.index', ['course' => $course])
                ->assertSee('فصل نمایشی')
                ->assertSee('فقط مشاهده')
                ->assertDontSee('فصل تازه')
                ->call('openCreateChapter')
                ->assertForbidden();
        }
    }

    public function test_resources_attach_to_a_chapter_or_to_the_whole_course(): void
    {
        $course = Course::factory()->create();
        $chapter = CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل اول']);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateResource', $chapter->id)
            ->set('resource_kind', ResourceKind::Book->value)
            ->set('resource_title', 'ریاضی عمومی')
            ->set('resource_author', 'حسن خسروی')
            ->set('resource_publisher', 'انتشارات مدرسه')
            ->call('saveResource')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateResource')
            ->set('resource_kind', ResourceKind::Link->value)
            ->set('resource_title', 'جزوهٔ آنلاین')
            ->set('resource_url', 'https://example.com/notes')
            ->call('saveResource')
            ->assertHasNoErrors();

        $book = CourseResource::query()->where('title', 'ریاضی عمومی')->sole();
        $this->assertSame($chapter->id, $book->chapter_id);
        $this->assertSame(ResourceKind::Book, $book->kind);

        $link = CourseResource::query()->where('title', 'جزوهٔ آنلاین')->sole();
        $this->assertNull($link->chapter_id);
        $this->assertSame(ResourceKind::Link, $link->kind);

        Livewire::actingAs($admin)
            ->test('pages::courses.curriculum.index', ['course' => $course])
            ->assertSee('ریاضی عمومی')
            ->assertSee('جزوهٔ آنلاین');
    }

    public function test_resource_rules_reject_link_without_url_wrong_chapter_and_external_chapter(): void
    {
        $course = Course::factory()->create();
        $otherCourse = Course::factory()->create();
        $ownChapter = CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل خودم']);
        $foreignChapter = CourseChapter::create(['course_id' => $otherCourse->id, 'title' => 'فصل دیگری']);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateResource')
            ->set('resource_kind', ResourceKind::Link->value)
            ->set('resource_title', 'پیوند بی‌نشانی')
            ->set('resource_url', '')
            ->call('saveResource')
            ->assertHasErrors(['resource_url']);

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openCreateResource')
            ->set('resource_kind', ResourceKind::Book->value)
            ->set('resource_title', 'کتاب فصل بیگانه')
            ->set('resource_chapter_id', (string) $foreignChapter->id)
            ->call('saveResource')
            ->assertHasErrors(['resource_chapter_id']);

        $this->assertDatabaseCount('course_resources', 0);

        $this->expectException(ValidationException::class);
        CourseResource::create([
            'course_id' => $course->id,
            'chapter_id' => $foreignChapter->id,
            'kind' => ResourceKind::Book,
            'title' => 'دور زدن فرم',
        ]);
    }

    public function test_resource_can_be_edited_and_deleted(): void
    {
        $course = Course::factory()->create();
        $resource = CourseResource::create([
            'course_id' => $course->id,
            'kind' => ResourceKind::Handout,
            'title' => 'جزوهٔ قدیم',
        ]);

        $this->actingAs(User::factory()->role(Role::Deputy)->create());

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('openEditResource', $resource->id)
            ->assertSet('resource_kind', ResourceKind::Handout->value)
            ->set('resource_title', 'جزوهٔ جدید')
            ->call('saveResource')
            ->assertHasNoErrors();

        $this->assertSame('جزوهٔ جدید', $resource->fresh()->title);

        Livewire::test('pages::courses.curriculum.index', ['course' => $course])
            ->call('confirmDeleteResource', $resource->id)
            ->call('deleteResource')
            ->assertSet('showDeleteResourceModal', false);

        $this->assertDatabaseCount('course_resources', 0);
    }

    public function test_course_view_modal_shows_chapters_and_resources(): void
    {
        $course = Course::factory()->create();
        $chapter = CourseChapter::create(['course_id' => $course->id, 'title' => 'فصل نمایش در مودال']);
        CourseResource::create([
            'course_id' => $course->id,
            'chapter_id' => $chapter->id,
            'kind' => ResourceKind::Book,
            'title' => 'کتاب نمایش در مودال',
        ]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::courses.index')
            ->call('viewCourse', $course->id)
            ->assertSee('فصل نمایش در مودال')
            ->assertSee('کتاب نمایش در مودال')
            ->assertSee(route('courses.curriculum', $course));
    }
}
