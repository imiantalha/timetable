<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Scheduling\AvailabilityConstraint;
use App\Domain\Scheduling\ConflictDetector;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Models\Timetable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class TimetableController extends Controller
{
    public function __construct(
        private readonly ConflictDetector $conflictDetector,
        private readonly AvailabilityConstraint $availability,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $items = Timetable::query()->when($request->user()?->institution_id, fn ($query, $id) => $query->where('institution_id', $id))->with('semester.academicYear')->orderByDesc('created_at')->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $data = $request->validate([
            'institution_id' => ['required','integer','exists:institutions,id'],
            'semester_id' => ['required','integer','exists:semesters,id'],
            'name' => ['required','string','max:255'],
            'status' => ['sometimes', Rule::in(['draft'])],
        ]);

        if ($request->user()?->institution_id !== null
            && (int) $request->user()->institution_id !== (int) $data['institution_id']) {
            abort(404);
        }

        $semester = Semester::with('academicYear')->findOrFail($data['semester_id']);

        if ((int) $semester->academicYear->institution_id !== (int) $data['institution_id']) {
            throw ValidationException::withMessages([
                'semester_id' => ['The selected semester does not belong to the selected institution.'],
            ]);
        }

        if (! $semester->is_active || ! $semester->academicYear->is_active) {
            throw ValidationException::withMessages([
                'semester_id' => ['A timetable can only be created for an active semester and academic year.'],
            ]);
        }

        $item = Timetable::create($data);

        return response()->json(['data' => $item->load('semester.academicYear')], 201);
    }

    public function show(Timetable $timetable): JsonResponse
    {
        return response()->json(['data' => $timetable->load(['semester.academicYear','entries.course','entries.teacher','entries.section','entries.room','entries.timeSlot'])]);
    }

    public function publish(Request $request, Timetable $timetable): JsonResponse
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $published = DB::transaction(function () use ($timetable, $request): Timetable {
            $locked = Timetable::query()->whereKey($timetable->id)->lockForUpdate()->firstOrFail();

            $institutionId = $request->user()?->institution_id;
            abort_if(
                $institutionId !== null && (int) $locked->institution_id !== (int) $institutionId,
                404,
            );

            $locked->loadMissing('semester.academicYear');

            if (! $locked->semester?->is_active || ! $locked->semester?->academicYear?->is_active) {
                throw ValidationException::withMessages([
                    'timetable' => ['Publishing requires an active semester and academic year.'],
                ]);
            }

            if ($locked->status !== 'draft') {
                throw new ConflictHttpException('Only draft timetables can be published.');
            }

            $entries = $locked->entries()
                ->with(['course.department', 'teacher', 'section.department', 'room', 'timeSlot'])
                ->get();

            if ($entries->isEmpty()) {
                throw ValidationException::withMessages([
                    'timetable' => ['Add at least one valid timetable entry before publishing.'],
                ]);
            }

            $issues = collect();

            foreach ($entries as $entry) {
                $slot = $entry->timeSlot;
                $course = $entry->course;
                $teacher = $entry->teacher;
                $section = $entry->section;
                $room = $entry->room;

                $resourcesMatchInstitution = $course?->department
                    && $section?->department
                    && (int) $course->department->institution_id === (int) $locked->institution_id
                    && (int) $section->department->institution_id === (int) $locked->institution_id
                    && (int) $teacher?->institution_id === (int) $locked->institution_id
                    && (int) $room?->institution_id === (int) $locked->institution_id
                    && (int) $slot?->institution_id === (int) $locked->institution_id;

                if (! $resourcesMatchInstitution || ! $course?->is_active || ! $section?->is_active
                    || ! $course?->department?->is_active || ! $section?->department?->is_active
                    || ! $teacher?->is_active || ! $room?->is_active
                    || (int) $course?->department_id !== (int) $section?->department_id
                    || (int) $entry->session_number > (int) ($course?->sessions_per_week ?? 0)) {
                    $issues->push("Entry {$entry->id} uses an inactive scheduling resource.");
                }

                if (! $slot || $slot->is_break) {
                    $issues->push("Entry {$entry->id} uses a missing or break time slot.");
                    continue;
                }

                if ($course && Carbon::parse($slot->starts_at)->diffInMinutes(Carbon::parse($slot->ends_at)) < (int) $course->duration_minutes) {
                    $issues->push("Entry {$entry->id} is assigned to a slot shorter than its course duration.");
                }

                if ($teacher && ! $this->availability->teacherAvailable((int) $teacher->id, $slot)) {
                    $issues->push("Entry {$entry->id} uses a teacher who is unavailable in that slot.");
                }

                if ($room && ! $this->availability->roomAvailable((int) $room->id, $slot)) {
                    $issues->push("Entry {$entry->id} uses a room that is unavailable in that slot.");
                }

                foreach ($this->conflictDetector->detect($entry) as $conflict) {
                    $issues->push($conflict['message']);
                }
            }

            if ($issues->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'timetable' => $issues->unique()->values()->all(),
                ]);
            }

            $locked->update(['status' => 'published', 'published_at' => now()]);

            return $locked->fresh();
        });

        return response()->json(['data' => $published]);
    }
}
