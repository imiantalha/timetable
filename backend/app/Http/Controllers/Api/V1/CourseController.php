<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCourseRequest;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $courses = Course::query()
            ->when($request->user()?->institution_id, fn ($query, $id) => $query->whereHas('department', fn ($department) => $department->where('institution_id', $id)))
            ->with('department:id,name,code')
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->integer('department_id')))
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request): void {
                $search = mb_strtolower($request->string('search')->toString());
                $pattern = "%{$search}%";
                $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(code) LIKE ?', [$pattern]));
            })
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return response()->json(['data' => $courses]);
    }

    public function store(StoreCourseRequest $request): JsonResponse
    {
        $course = Course::create($request->validated());
        return response()->json(['data' => $course->load('department')], 201);
    }

    public function show(Course $course): JsonResponse
    {
        return response()->json(['data' => $course->load('department')]);
    }

    public function update(StoreCourseRequest $request, Course $course): JsonResponse
    {
        $course->update($request->validated());
        return response()->json(['data' => $course->fresh()->load('department')]);
    }

    public function destroy(Course $course): JsonResponse
    {
        abort_unless(request()->user()?->role === 'admin', 403);

        abort_if(
            $course->timetableEntries()->exists(),
            409,
            'Courses assigned to timetable entries cannot be deleted. Deactivate the course instead.',
        );

        $course->delete();
        return response()->json(null, 204);
    }
}
