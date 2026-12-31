<?php

declare(strict_types=1);
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDepartmentRequest;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
class DepartmentController extends Controller {
 public function index(Request $request): JsonResponse { $items=Department::query()->when($request->user()?->institution_id, fn ($query, $id) => $query->where('institution_id', $id))->with('institution:id,name,code')->when($request->string('search')->isNotEmpty(),function($q)use($request){$s=mb_strtolower($request->string('search')->toString());$pattern="%{$s}%";$q->where(fn($x)=>$x->whereRaw('LOWER(name) LIKE ?',[$pattern])->orWhereRaw('LOWER(code) LIKE ?',[$pattern]));})->orderBy('name')->paginate(min(max($request->integer('per_page', 15), 1), 100)); return response()->json(['data'=>$items]); }
 public function store(StoreDepartmentRequest $request): JsonResponse { $item=Department::create($request->validated()); return response()->json(['data'=>$item->load('institution')],201); }
 public function show(Department $department): JsonResponse { return response()->json(['data'=>$department->load('institution','courses','sections')]); }
 public function update(StoreDepartmentRequest $request, Department $department): JsonResponse { $department->update($request->validated()); return response()->json(['data'=>$department->fresh()->load('institution')]); }
 public function destroy(Department $department): JsonResponse
 {
  abort_unless(request()->user()?->role === 'admin', 403);

  abort_if(
   $department->courses()->exists() || $department->sections()->exists(),
   409,
   'Departments with courses or sections cannot be deleted. Deactivate the department instead.',
  );

  $department->delete();
  return response()->json(null, 204);
 }
}
