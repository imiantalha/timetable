<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Scheduling\AvailabilityConstraint;
use App\Domain\Scheduling\ConflictDetector;
use App\Http\Controllers\Controller;
use App\Models\TimetableEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

final class ConflictController extends Controller
{
    public function __construct(
        private readonly ConflictDetector $detector,
        private readonly AvailabilityConstraint $availability,
    ) {}

    public function check(TimetableEntry $timetableEntry): JsonResponse
    {
        $timetableEntry->loadMissing([
            'course',
            'teacher',
            'section',
            'room',
            'timeSlot',
        ]);

        $conflicts = $this->detector->detect($timetableEntry);
        $slot = $timetableEntry->timeSlot;
        $entryId = (int) $timetableEntry->id;

        if (! $timetableEntry->course?->is_active
            || ! $timetableEntry->section?->is_active
            || ! $timetableEntry->teacher?->is_active
            || ! $timetableEntry->room?->is_active) {
            $conflicts->push([
                'type' => 'inactive_resource',
                'message' => 'The entry uses an inactive course, section, teacher or room.',
                'entry_id' => $entryId,
            ]);
        }

        if ($slot?->is_break) {
            $conflicts->push([
                'type' => 'break_time_slot',
                'message' => 'A timetable entry cannot be assigned to a break time slot.',
                'entry_id' => $entryId,
            ]);
        }

        if ($slot && $timetableEntry->course
            && Carbon::parse($slot->starts_at)->diffInMinutes(Carbon::parse($slot->ends_at)) < (int) $timetableEntry->course->duration_minutes) {
            $conflicts->push([
                'type' => 'insufficient_slot_duration',
                'message' => 'The time slot is shorter than the course duration.',
                'entry_id' => $entryId,
            ]);
        }

        if ($slot && $timetableEntry->teacher
            && ! $this->availability->teacherAvailable((int) $timetableEntry->teacher_id, $slot)) {
            $conflicts->push([
                'type' => 'teacher_unavailable',
                'message' => 'The assigned teacher is unavailable during this time slot.',
                'entry_id' => $entryId,
            ]);
        }

        if ($slot && $timetableEntry->room
            && ! $this->availability->roomAvailable((int) $timetableEntry->room_id, $slot)) {
            $conflicts->push([
                'type' => 'room_unavailable',
                'message' => 'The assigned room is unavailable during this time slot.',
                'entry_id' => $entryId,
            ]);
        }

        $conflicts = $conflicts
            ->unique(fn (array $conflict) => $conflict['type'].'-'.$conflict['entry_id'])
            ->values();

        return response()->json([
            'data' => [
                'valid' => $conflicts->isEmpty(),
                'conflicts' => $conflicts,
            ],
        ]);
    }
}
