<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Http\\Requests\\StoreTimeSlotRequest;
use App\\Models\\Institution;
use App\\Models\\TimeSlot;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class TimeSlotController extends Controller
{
    public function index(Request $request): JsonResponse { $items=TimeSlot::query()->when($request->user()?->institution_id, fn ($query, $id) => $query->where('institution_id', $id))->when($request->filled('institution_id'), fn ($query) => $query->where('institution_id', $request->integer('institution_id')))->orderBy('day_of_week')->orderBy('starts_at')->paginate(max(1, min($request->integer('per_page', 100), 100))); return response()->json(['data'=>$items]); }

    public function store(StoreTimeSlotRequest $request): JsonResponse
    {
        $data = $request->validated();

        $slot = DB::transaction(function () use ($data): TimeSlot {
            Institution::query()->whereKey($data['institution_id'])->lockForUpdate()->firstOrFail();
            $this->assertNoOverlap($data);

            return TimeSlot::create($data);
        });

        return response()->json(['data' => $slot], 201);
    }

    public function show(TimeSlot $timeSlot): JsonResponse { return response()->json(['data'=>$timeSlot->load('institution')]); }

    public function update(StoreTimeSlotRequest $request, TimeSlot $timeSlot): JsonResponse
    {
        $data = $request->validated();

        $updated = DB::transaction(function () use ($data, $timeSlot): TimeSlot {
            $institutionIds = [(int) $timeSlot->institution_id, (int) $data['institution_id']];
            sort($institutionIds);
            Institution::query()->whereIn('id', array_unique($institutionIds))->orderBy('id')->lockForUpdate()->get();

            $locked = TimeSlot::query()->whereKey($timeSlot->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->timetableEntries()->exists(), 409, 'Time slots used by timetable entries cannot be modified.');
            $this->assertNoOverlap($data, $locked->id);
            $locked->update($data);

            return $locked->fresh();
        });

        return response()->json(['data' => $updated]);
    }

    public function destroy(TimeSlot $timeSlot): JsonResponse
    {
        abort_unless(request()->user()?->role === 'admin', 403);

        DB::transaction(function () use ($timeSlot): void {
            $locked = TimeSlot::query()->whereKey($timeSlot->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->timetableEntries()->exists(), 409, 'Time slots used by timetable entries cannot be deleted.');
            $locked->delete();
        });

        return response()->json(null, 204);
    }

    private function assertNoOverlap(array $data, ?int $exceptId = null): void
    {
        $query = TimeSlot::query()
            ->where('institution_id', $data['institution_id'])
            ->where('day_of_week', $data['day_of_week'])
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at']);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        abort_if(
            $query->exists(),
            422,
            'This time slot overlaps an existing slot for the same day and institution.',
        );
    }
}
