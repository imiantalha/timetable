<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTimeSlotRequest;
use App\Models\TimeSlot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TimeSlotController extends Controller
{
    public function index(Request $request): JsonResponse { $items=TimeSlot::query()->when($request->user()?->institution_id, fn ($query, $id) => $query->where('institution_id', $id))->when($request->filled('institution_id'), fn ($query) => $query->where('institution_id', $request->integer('institution_id')))->orderBy('day_of_week')->orderBy('starts_at')->paginate(max(1, min($request->integer('per_page', 100), 100))); return response()->json(['data'=>$items]); }
    public function store(StoreTimeSlotRequest $request): JsonResponse { return response()->json(['data'=>TimeSlot::create($request->validated())],201); }
    public function show(TimeSlot $timeSlot): JsonResponse { return response()->json(['data'=>$timeSlot->load('institution')]); }
    public function update(StoreTimeSlotRequest $request, TimeSlot $timeSlot): JsonResponse
    {
        $updated = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $timeSlot): TimeSlot {
            $locked = TimeSlot::query()->whereKey($timeSlot->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->timetableEntries()->exists(), 409, 'Time slots used by timetable entries cannot be modified.');
            $locked->update($request->validated());

            return $locked->fresh();
        });

        return response()->json(['data' => $updated]);
    }

    public function destroy(TimeSlot $timeSlot): JsonResponse
    {
        abort_unless(request()->user()?->role === 'admin', 403);

        \Illuminate\Support\Facades\DB::transaction(function () use ($timeSlot): void {
            $locked = TimeSlot::query()->whereKey($timeSlot->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->timetableEntries()->exists(), 409, 'Time slots used by timetable entries cannot be deleted.');
            $locked->delete();
        });

        return response()->json(null, 204);
    }
}
