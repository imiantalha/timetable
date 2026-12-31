<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRoomRequest extends FormRequest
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

            $room = $this->route('room');
            if (! $room instanceof Room) {
                return;
            }

            if ((int) $room->institution_id !== $this->integer('institution_id')
                && $room->timetableEntries()->exists()) {
                $validator->errors()->add(
                    'institution_id',
                    'A room assigned to timetable entries cannot be moved to another institution.',
                );
            }

            $hasOversizedSection = $room->timetableEntries()
                ->with('section:id,capacity')
                ->get()
                ->contains(fn ($entry) => $entry->section && (int) $entry->section->capacity > $this->integer('capacity'));

            if ($hasOversizedSection) {
                $validator->errors()->add('capacity', 'Room capacity cannot be lower than the capacity of a section already assigned to this room.');
            }
        }];
    }

    public function rules(): array
    {
        $room = $this->route('room');
        $roomId = $room instanceof Room ? $room->id : null;

        return [
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('rooms', 'code')
                    ->where(fn ($query) => $query->where('institution_id', $this->input('institution_id')))
                    ->ignore($roomId),
            ],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'type' => ['required', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
