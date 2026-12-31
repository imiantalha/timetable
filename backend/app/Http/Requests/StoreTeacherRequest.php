<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Teacher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTeacherRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user?->role === 'admin'
            && ($this->input('institution_id') === null || $user->institution_id === null || (int) $this->input('institution_id') === (int) $user->institution_id);
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $teacher = $this->route('teacher');
            if ($teacher instanceof Teacher
                && (int) $teacher->institution_id !== $this->integer('institution_id')
                && $teacher->timetableEntries()->exists()) {
                $validator->errors()->add(
                    'institution_id',
                    'A teacher assigned to timetable entries cannot be moved to another institution.',
                );
            }
        }];
    }

    public function rules(): array
    {
        $teacher = $this->route('teacher');
        $teacherId = $teacher instanceof Teacher ? $teacher->id : null;

        return [
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'employee_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('teachers', 'employee_number')
                    ->where(fn ($query) => $query->where('institution_id', $this->input('institution_id')))
                    ->ignore($teacherId),
            ],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
