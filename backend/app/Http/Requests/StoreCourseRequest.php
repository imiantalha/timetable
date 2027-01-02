<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Course;
use App\Models\Department;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user?->role !== 'admin') {
            return false;
        }

        $departmentId = $this->input('department_id');
        $department = $departmentId === null ? null : Department::find($departmentId);

        return $department === null
            || $user->institution_id === null
            || (int) $department->institution_id === (int) $user->institution_id;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $department = Department::query()->find($this->integer('department_id'));
            if ($department && ! $department->is_active) {
                $validator->errors()->add('department_id', 'Courses can only be assigned to an active department.');
                return;
            }

            $course = $this->route('course');
            if (! $course instanceof Course) {
                return;
            }

            $entries = $course->timetableEntries()->with('timeSlot')->get();

            if ((int) $course->department_id !== $this->integer('department_id') && $entries->isNotEmpty()) {
                $validator->errors()->add(
                    'department_id',
                    'A course assigned to timetable entries cannot be moved to another department.',
                );
            }

            if ($entries->contains(fn ($entry) => (int) $entry->session_number > $this->integer('sessions_per_week'))) {
                $validator->errors()->add('sessions_per_week', 'Weekly sessions cannot be lower than a session number already used in a timetable.');
            }

            if ($entries->contains(function ($entry): bool {
                $slot = $entry->timeSlot;
                return $slot && Carbon::parse($slot->starts_at)->diffInMinutes(Carbon::parse($slot->ends_at)) < $this->integer('duration_minutes');
            })) {
                $validator->errors()->add('duration_minutes', 'Course duration cannot exceed the length of a time slot already assigned to this course.');
            }
        }];
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'credits' => ['required', 'integer', 'min:1', 'max:12'],
            'sessions_per_week' => ['required', 'integer', 'min:1', 'max:14'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:240'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
