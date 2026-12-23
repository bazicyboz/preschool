<?php

namespace App\Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        $checks = ['database' => 'ok'];

        try {
            DB::select('select 1');
        } catch (Throwable) {
            $checks['database'] = 'unavailable';
        }

        $healthy = ! in_array('unavailable', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'service' => 'preschool-api',
            'version' => config('app.version', '0.1.0'),
            'time' => now()->utc()->toIso8601ZuluString('millisecond'),
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }
}
