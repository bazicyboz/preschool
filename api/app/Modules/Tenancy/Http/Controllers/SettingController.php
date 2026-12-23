<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Setting;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Key/value settings per tenant, optionally overridden per school.
 * GET returns the merged view for a school (school value wins).
 */
class SettingController
{
    public function __construct(private TenantContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $schoolId = $this->schoolId($request);

        $rows = Setting::query()
            ->where(fn ($q) => $q->whereNull('school_id')->when($schoolId, fn ($w) => $w->orWhere('school_id', $schoolId)))
            ->get();

        $merged = $rows->sortBy(fn ($r) => $r->school_id === null ? 0 : 1)
            ->mapWithKeys(fn ($r) => [$r->key => $r->value]);

        return response()->json(['data' => ['school_id' => $schoolId, 'settings' => $merged->isEmpty() ? new \stdClass : $merged]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school_id' => ['nullable', 'uuid'],
            'settings' => ['required', 'array', 'min:1'],
        ]);
        foreach (array_keys($data['settings']) as $key) {
            abort_unless(preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', (string) $key), 422, "Invalid setting key: $key");
        }
        $schoolId = $this->schoolId($request);

        DB::transaction(function () use ($data, $schoolId) {
            foreach ($data['settings'] as $key => $value) {
                $setting = Setting::query()->where('key', $key)
                    ->when($schoolId, fn ($q) => $q->where('school_id', $schoolId), fn ($q) => $q->whereNull('school_id'))
                    ->first() ?? new Setting(['key' => $key, 'school_id' => $schoolId]);

                if ($value === null) {
                    $setting->exists && $setting->delete();

                    continue;
                }
                $setting->value = $value;
                $setting->save();
            }
        });

        return $this->index($request);
    }

    private function schoolId(Request $request): ?string
    {
        $schoolId = $request->input('school_id', $request->query('school_id'));
        if ($schoolId === null) {
            abort_if($request->isMethod('PUT') && $this->context->schoolIds() !== null, 403, __('messages.school_not_allowed'));

            return null;
        }

        abort_unless(School::query()->whereKey($schoolId)->exists() && $this->context->canAccessSchool($schoolId), 404);

        return $schoolId;
    }
}
