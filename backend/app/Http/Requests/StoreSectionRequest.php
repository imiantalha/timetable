<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Department;
use App\Models\Section;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSectionRequest extends FormRequest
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
                $validator->errors()->add('department_id', 'Sections can only be assigned to an active department.');
                return;
            }

            $section = $this->route('section');
            if ($section instanceof Section && $this->integer('capacity') < $section->students()->count())
                $validator->errors()->add('capacity', 'Section capacity cannot be lower than its current enrolled student count.');
            }
        }];
    }

    public function rules(): array
    {
        return [
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
