<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Iam\Models\Permission;
use Illuminate\Http\JsonResponse;

class PermissionController
{
    /** GET /permissions: the catalogue grouped by module, for the role editor. */
    public function index(): JsonResponse
    {
        $grouped = Permission::query()->orderBy('key')->get(['key', 'module', 'description', 'is_sensitive'])
            ->groupBy('module')
            ->map(fn ($items) => $items->values());

        return response()->json(['data' => $grouped]);
    }
}
