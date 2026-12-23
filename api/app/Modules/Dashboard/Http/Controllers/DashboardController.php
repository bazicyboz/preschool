<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Modules\Dashboard\Services\DashboardService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController
{
    /** GET /dashboard?school_id= */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service($request)->build()]);
    }

    /** GET /dashboard/layout */
    public function layout(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service($request)->layout()]);
    }

    /** PUT /dashboard/layout {tiles: [{key, visible}]} in the order to show them. */
    public function saveLayout(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tiles' => ['required', 'array', 'max:'.count(DashboardService::TILES)],
            'tiles.*.key' => ['required', 'distinct', Rule::in(array_keys(DashboardService::TILES))],
            'tiles.*.visible' => ['required', 'boolean'],
        ]);

        return response()->json(['data' => $this->service($request)->saveLayout($data['tiles'])]);
    }

    /** DELETE /dashboard/layout: back to the default. */
    public function resetLayout(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->service($request)->resetLayout()]);
    }

    private function service(Request $request): DashboardService
    {
        $context = TenantContext::current();
        $schoolId = $request->query('school_id');
        if ($schoolId !== null) {
            abort_unless(is_string($schoolId) && $context->canAccessSchool($schoolId), 404);
        }

        return new DashboardService($request->user(), $schoolId ? [$schoolId] : $context->schoolIds());
    }
}
