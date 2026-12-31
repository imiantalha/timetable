<?php

declare(strict_types=1);
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoomRequest;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class RoomController extends Controller {
 public function index(Request $request): JsonResponse { $items=Room::query()->when($request->user()?->institution_id, fn ($q, $id) => $q->where('institution_id', $id))->when($request->string('search')->isNotEmpty(),function($q)use($request){$s=mb_strtolower($request->string('search')->toString());$pattern="%{$s}%";$q->where(fn($x)=>$x->whereRaw('LOWER(name) LIKE ?',[$pattern])->orWhereRaw('LOWER(code) LIKE ?',[$pattern]));})->orderBy('name')->paginate(min(max($request->integer('per_page', 15), 1), 100)); return response()->json(['data'=>$items]); }
 public function store(StoreRoomRequest $request): JsonResponse { return response()->json(['data'=>Room::create($request->validated())],201); }
 public function show(Room $room): JsonResponse { return response()->json(['data'=>$room->load('institution','availabilities')]); }
 public function update(StoreRoomRequest $request, Room $room): JsonResponse { $room->update($request->validated()); return response()->json(['data'=>$room->fresh()]); }
 public function destroy(Room $room): JsonResponse
 {
  abort_unless(request()->user()?->role === 'admin', 403);

  abort_if(
   $room->timetableEntries()->exists(),
   409,
   'Rooms assigned to timetable entries cannot be deleted. Deactivate the room instead.',
  );

  $room->delete();
  return response()->json(null,204);
 }
}
