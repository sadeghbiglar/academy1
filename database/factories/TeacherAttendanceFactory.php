<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\ClassSession;
use App\Models\Teacher;
use App\Models\TeacherAttendance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherAttendance>
 */
class TeacherAttendanceFactory extends Factory
{
    protected $model = TeacherAttendance::class;

    public function definition(): array
    {
        return [
            'class_session_id' => ClassSession::factory(),
            'teacher_id' => Teacher::factory(),
            'status' => AttendanceStatus::Present,
        ];
    }

    public function status(AttendanceStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function absent(): static
    {
        return $this->status(AttendanceStatus::Absent);
    }
}
