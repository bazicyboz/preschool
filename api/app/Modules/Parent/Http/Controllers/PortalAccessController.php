<?php

namespace App\Modules\Parent\Http\Controllers;

use App\Modules\Auth\Notifications\AuthLinkNotification;
use App\Modules\Auth\Services\AuthLinkService;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Guardian;
use App\Support\Phone\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * POST /guardians/{guardian}/portal-access: gives a guardian a parent-portal
 * login. Uses an existing login with the same email where there is one, and
 * otherwise creates one and emails an invite. Parents can also sign in with
 * a one-time code to their phone.
 */
class PortalAccessController
{
    public function __construct(private AuthLinkService $links) {}

    public function __invoke(Guardian $guardian): JsonResponse
    {
        abort_if($guardian->user_id !== null, 422, 'This guardian already has a portal login.');
        abort_unless($guardian->email || $guardian->phone, 422, 'Add an email or phone number for this guardian first.');

        $role = Role::query()->whereNull('tenant_id')->where('key', 'parent')->firstOrFail();
        $invite = false;

        $user = DB::transaction(function () use ($guardian, $role, &$invite) {
            $user = $guardian->email ? User::query()->where('email', $guardian->email)->first() : null;
            if (! $user) {
                $user = User::query()->create([
                    'email' => $guardian->email,
                    'phone' => PhoneNumber::normalize($guardian->phone),
                    'first_name' => $guardian->first_name_en,
                    'last_name' => $guardian->last_name_en,
                    'preferred_locale' => $guardian->preferred_locale ?? 'en',
                    'status' => $guardian->email ? 'INVITED' : 'ACTIVE',
                ]);
                $invite = (bool) $guardian->email;
            }
            if (! $user->roleAssignments()->where('role_id', $role->id)->exists()) {
                $user->roleAssignments()->create(['role_id' => $role->id, 'school_id' => null]);
            }
            $guardian->forceFill(['user_id' => $user->id])->save();

            return $user;
        });

        if ($invite) {
            $user->notify(new AuthLinkNotification('invite', $this->links->url('accept-invite', $this->links->create($user, 'INVITE'))));
        }

        return response()->json(['data' => ['user_id' => $user->id, 'invited' => $invite, 'guardian_id' => $guardian->id]], 201);
    }
}
