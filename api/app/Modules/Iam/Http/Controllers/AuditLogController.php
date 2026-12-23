<?php

namespace App\Modules\Iam\Http\Controllers;

use App\Modules\Iam\Models\AuditLog;
use App\Support\Http\ApiController;
use App\Support\Http\ModelResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $query = AuditLog::query()
            ->when($request->query('from'), fn ($q, $from) => $q->where('created_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->where('created_at', '<=', $to));

        return ModelResource::collection($this->listQuery(
            $request, $query,
            filters: ['action', 'entity_type', 'entity_id', 'actor_user_id'],
            sorts: ['created_at', 'id'],
        ));
    }
}
