<?php

namespace App\Modules\Iam\Http\Resources;

use App\Modules\Iam\Models\User;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'email' => $this->email,
            'phone' => $this->phone,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'preferred_locale' => $this->preferred_locale,
            'status' => $this->status,
            'two_factor_enabled' => $this->two_factor_enabled,
            'must_change_password' => (bool) $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601ZuluString('millisecond'),
            'roles' => $this->whenLoaded('roleAssignments', fn () => $this->roleAssignments->map(fn ($a) => [
                'assignment_id' => $a->id,
                'role_id' => $a->role_id,
                'role_key' => $a->role?->key,
                'role_name_en' => $a->role?->name_en,
                'role_name_ar' => $a->role?->name_ar,
                'school_id' => $a->school_id,
            ])->values()),
            'linked_children' => $this->when($this->resource->relationLoaded('linkedChildren'), fn () => $this->resource->getRelation('linkedChildren')),
            'created_at' => $this->created_at?->toIso8601ZuluString('millisecond'),
            'updated_at' => $this->updated_at?->toIso8601ZuluString('millisecond'),
        ];
    }
}
