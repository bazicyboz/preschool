<?php

namespace App\Support\Http;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Default API resource: the model's visible attributes plus any loaded
 * relations. Modules add their own resources where fields need shaping
 * (masking, computed values).
 */
class ModelResource extends JsonResource
{
    public function toArray($request): array
    {
        return $this->resource->toArray();
    }
}
