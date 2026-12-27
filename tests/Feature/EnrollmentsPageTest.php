<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------|
| صفحهٔ ثبت‌نام‌ها و لیست انتظار (شماره 92)
|--------------------------------------------------------------------------|
| صف کاری پذیرش/کارمند: دیدن درخواست‌های در انتظار و صف انتظار، تأیید با
| بررسی دوبارهٔ ظرفیت و تداخل، و لغو با حفظ سابقه.
*/

class EnrollmentsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_roles_can_open_the_page_and_others_get_403(): void
    {
        foreach ([Role::Admin, Role::Deputy, Role::Staff, Role::Reception] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->get(route('enrollments.index'))
                ->assertOk();
        }

        foreach ([Role::Teacher, Role::Finance, Role::Student] as $role) {
            $user = $role === Role::Student
                ? User::factory()->student()->create()
                : User::factory()->role($role)->create();

            $this->actingAs($user)->get(route('enrollments.index'))->assertForbidden();
        }
    }

    public function test_the_page_lists_pending_and_waitlisted_enrollments_with_filters(): void
    {
        $course = Course::factory()->create(['title' => 'حسابداری مقدماتی']);
        $otherCourse = Course::factory()->create(['title' => 'گرافیک رایانه‌ای']);

        $student = Student::factory()->create(['first_name' => 'سارا', 'last_name' => 'احمدی']);
        $other = Student::factory()->create(['first_name' => 'رضا', 'last_name' => 'کریمی']);

        CourseEnrollment::factory()->create([
            'student_id' => $student->id, 'course_id' => $course->id, 'status' => EnrollmentStatus::Pending,
        ]);
        CourseEnrollment::factory()->waitlisted()->create([
            'student_id' => $other->id, 'course_id' => $course->id,
        ]);
        CourseEnrollment::factory()->confirmed()->create([
            'student_id' => $other->id, 'course_id' => $otherCourse->id,
        ]);

        $reception = User::factory()->role(Role::Reception)->create();

        Livewire::actingAs($reception)
            ->test('pages::enrollments.index')
            ->assertSee('سارا احمدی')
            ->assertSee('رضا کریمی')
            ->set('statusFilter', EnrollmentStatus::Pending->value)
            ->assertSee('سارا احمدی')
            ->assertDontSee('کریمی')
            ->set('statusFilter', EnrollmentStatus::Cancelled->value)
            ->assertSee('ثبت‌نامی با این فیلترها پیدا نشد')
            ->set('statusFilter', '')
            ->set('courseFilter', (string) $otherCourse->id)
            ->assertSee('کریمی')
            ->assertDontSee('سارا احمدی');
    }

    public function test_confirming_a_pending_enrollment_marks_it_confirmed(): void
    {
        $enrollment = CourseEnrollment::factory()->create(['status' => EnrollmentStatus::Pending]);

        Livewire::actingAs(User::factory()->role(Role::Staff)->create())
            ->test('pages::enrollments.index')
            ->call('confirmEnrollment', $enrollment->id);

        $enrollment->refresh();

        $this->assertSame(EnrollmentStatus::Confirmed, $enrollment->status);
        $this->assertNotNull($enrollment->confirmed_at);
    }

    public function test_confirming_fails_with_a_clear_message_when_the_course_is_full(): void
    {
        $course = Course::factory()->create(['capacity' => 1]);
        CourseEnrollment::factory()->confirmed()->create(['course_id' => $course->id]);

        $pending = CourseEnrollment::factory()->create([
            'course_id' => $course->id, 'status' => EnrollmentStatus::Pending,
        ]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test('pages::enrollments.index')
            ->call('confirmEnrollment', $pending->id);

        $this->assertSame(EnrollmentStatus::Pending, $pending->fresh()->status);
    }

    public function test_cancelling_keeps_the_record_with_a_cancelled_status(): void
    {
        $enrollment = CourseEnrollment::factory()->create(['status' => EnrollmentStatus::Pending]);

        Livewire::actingAs(User::factory()->role(Role::Reception)->create())
            ->test('pages::enrollments.index')
            ->call('cancelEnrollment', $enrollment->id);

        $enrollment->refresh();

        $this->assertSame(EnrollmentStatus::Cancelled, $enrollment->status);
        $this->assertNotNull($enrollment->cancelled_at);
        $this->assertDatabaseHas('course_enrollments', ['id' => $enrollment->id]);
    }

    public function test_the_menu_now_links_to_the_enrollments_page_for_reception(): void
    {
        $html = $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('href="'.route('enrollments.index').'"', $html);
    }
}
