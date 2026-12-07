<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Queries\WorkQueries;
use App\Modules\IdentityAccess\Actions\ShareWork;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use Illuminate\Http\Request;
use Inertia\Inertia;

class WorkSharingController extends Controller
{
    public function index(Request $request, Tenant $workspace, string $work, WorkQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $work);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('works/Sharing', ['workspace' => $spaces->projection($workspace), 'work' => $queries->detail($request->user(), $workspace, $record),
            'invitations' => $queries->sharing($request->user(), $workspace, $record), 'mfaReady' => (bool) ($request->user()->two_factor_secret && $request->user()->two_factor_confirmed_at)]);
    }

    public function store(Request $request, Tenant $workspace, string $work, ShareWork $action)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'projection' => ['required', 'in:summary,credits,editor'], 'days' => ['required', 'integer', 'between:1,14'], 'password' => ['required', 'string'], 'code' => ['required', 'digits:6'],
            'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'], 'capability' => ['prohibited'], 'work_id' => ['prohibited']]);
        $action->invite($request->user(), $workspace, $work, $data['email'], $data['projection'], (int) $data['days'], new SensitiveProof($data['password'], $data['code']));

        return back()->with('status', 'Invitación creada. Revisa el estado de entrega.');
    }

    public function revoke(Request $request, Tenant $workspace, string $work, string $invitation, ShareWork $action)
    {
        $action->manage($request->user(), $workspace, $work, $invitation, false);

        return back();
    }

    public function resend(Request $request, Tenant $workspace, string $work, string $invitation, ShareWork $action)
    {
        $action->manage($request->user(), $workspace, $work, $invitation, true);

        return back();
    }
}
