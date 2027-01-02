<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentVacation;
use App\Modules\Students\Services\StudentAccess;
use App\Support\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A child's vacations. While away the child shows as on vacation in Students
 * and on the class register, and comes back by themselves on the return date.
 * Fees carry on as usual.
 */
class VacationController extends ApiController
{
    public function __construct(private StudentAccess $access) {}

    public function index(Student $student): JsonResponse
    {
        $this->authorizeStudent($student);

        return response()->json(['data' => StudentVacation::query()->where('student_id', $student->id)->orderByDesc('from_date')->get()]);
    }

    public function store(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudent($student);
        $data = $this->validated($request);
        $this->noOverlap($student->id, $data['from_date'], $data['return_date']);
        $vacation = StudentVacation::query()->create($data + ['student_id' => $student->id, 'created_by_id' => $request->user()->id]);

        return response()->json(['data' => $vacation], 201);
    }

    public function update(Request $request, StudentVacation $vacation): JsonResponse
    {
        $this->authorizeStudent(Student::query()->findOrFail($vacation->student_id));
        $data = $this->validated($request, $vacation);
        $this->noOverlap($vacation->student_id, $data['from_date'], $data['return_date'], $vacation->id);
        $vacation->update($data);

        return response()->json(['data' => $vacation->fresh()]);
    }

    public function destroy(StudentVacation $vacation): JsonResponse
    {
        $this->authorizeStudent(Student::query()->findOrFail($vacation->student_id));
        $vacation->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?StudentVacation $vacation = null): array
    {
        $data = $request->validate([
            'from_date' => [$vacation ? 'sometimes' : 'required', 'date'],
            'return_date' => [$vacation ? 'sometimes' : 'required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $data['from_date'] ??= $vacation?->from_date?->toDateString();
        $data['return_date'] ??= $vacation?->return_date?->toDateString();
        if ($data['return_date'] <= $data['from_date']) {
            throw ValidationException::withMessages(['return_date' => [__('messages.vacation_return_after')]]);
        }

        return $data;
    }

    private function noOverlap(string $studentId, string $from, string $back, ?string $except = null): void
    {
        $clash = StudentVacation::query()->where('student_id', $studentId)->when($except, fn ($q, $id) => $q->whereKeyNot($id))
            ->whereDate('from_date', '<', $back)->whereDate('return_date', '>', $from)->exists();
        if ($clash) {
            throw ValidationException::withMessages(['from_date' => [__('messages.vacation_overlap')]]);
        }
    }

    private function authorizeStudent(Student $student): void
    {
        abort_unless($this->access->apply(Student::query())->whereKey($student->id)->exists(), 404);
    }
}
