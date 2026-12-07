<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Queries\CatalogQueries;
use App\Modules\IdentityAccess\Actions\ShareCatalogResource;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CatalogSharingController extends Controller
{
    public function index(Request $request, Tenant $workspace, string $resource, string $catalog_kind, CatalogQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = CatalogKind::from($catalog_kind);
        $record = $queries->find($request->user(), $workspace, $kind, $resource);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('catalog/Sharing', ['catalogKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $kind, $record), 'invitations' => $queries->sharing($request->user(), $workspace, $kind, $record), 'mfaReady' => (bool) ($request->user()->two_factor_secret && $request->user()->two_factor_confirmed_at)]);
    }

    public function store(Request $request, Tenant $workspace, string $resource, string $catalog_kind, ShareCatalogResource $action)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'projection' => ['required', 'in:summary,'.CatalogKind::from($catalog_kind)->disclosure().',editor'], 'days' => ['required', 'integer', 'between:1,14'], 'password' => ['required', 'string'], 'code' => ['required', 'digits:6'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'], 'capability' => ['prohibited'], 'resource_id' => ['prohibited'], 'release_id' => ['prohibited'], 'recording_id' => ['prohibited'], 'artist_profile_id' => ['prohibited'], 'catalog_kind' => ['prohibited']]);
        $action->invite($request->user(), $workspace, CatalogKind::from($catalog_kind), $resource, $data['email'], $data['projection'], (int) $data['days'], new SensitiveProof($data['password'], $data['code']));

        return back()->with('status', 'Invitación creada. Revisa el estado de entrega.');
    }

    public function revoke(Request $request, Tenant $workspace, string $resource, string $invitation, string $catalog_kind, ShareCatalogResource $action)
    {
        $action->manage($request->user(), $workspace, CatalogKind::from($catalog_kind), $resource, $invitation, false);

        return back();
    }

    public function resend(Request $request, Tenant $workspace, string $resource, string $invitation, string $catalog_kind, ShareCatalogResource $action)
    {
        $action->manage($request->user(), $workspace, CatalogKind::from($catalog_kind), $resource, $invitation, true);

        return back();
    }
}
