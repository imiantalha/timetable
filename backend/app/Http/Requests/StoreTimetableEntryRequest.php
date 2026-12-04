<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Course;
use App\Models\Timetable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class StoreTimetableEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user?->role !== 'admin') {
            return false;
        }

        $timetableId = $this->input('timetable_id');
        $timetable = $timetableId === null ? null : Timetable::find($timetableId);

        return $timetable === null
            || $user->institution_id === null
            || (int) $timetable->institution_id === (int) $user->institution_id;
    }

    public function rules(): array
    {
        return [
            'timetable_id' => ['required', 'integer', 'exists:timetables,id'],
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'time_slot_id' => ['required', 'integer', 'exists:time_slots,id'],
            'session_number' => ['required', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $course = Course::query()->find($this->integer('course_id'));

                if ($course && $this->integer('session_number') > (int) $course->sessions_per_week) {
                    $validator->errors()->add(
                        'session_number',
                        'The session number cannot exceed the course weekly session count.',
                    );
                }
            },
        ];
    }
}
