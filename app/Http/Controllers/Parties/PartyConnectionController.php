<?php

namespace App\Http\Controllers\Parties;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use App\Modules\Parties\Actions\SavePartyConnection;
use App\Modules\Parties\Data\ConnectionKind;
use App\Modules\Parties\Queries\PartyConnectionQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PartyConnectionController extends Controller
{
    public function index(Request $request, Tenant $workspace, string $connection_kind, PartyConnectionQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = ConnectionKind::from($connection_kind);
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('connections/Index', ['connectionKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'records' => $queries->listing($request->user(), $workspace, $kind, $request->string('search')->toString()), 'search' => $request->string('search')->toString(), 'canCreate' => Gate::allows('create', [$kind->model(), $workspace, $kind])]);
    }

    public function create(Request $request, Tenant $workspace, string $connection_kind, PartyConnectionQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = ConnectionKind::from($connection_kind);
        Gate::authorize('create', [$kind->model(), $workspace, $kind]);

        return Inertia::render('connections/Edit', ['connectionKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => null, 'choices' => $queries->choices($request->user(), $workspace, $kind, null)]);
    }

    public function store(Request $request, Tenant $workspace, string $connection_kind, SavePartyConnection $action)
    {
        $kind = ConnectionKind::from($connection_kind);
        $record = $action->execute($request->user(), $workspace, $kind, null, $request->all());

        return to_route($kind->route().'.show', [$workspace, $record->id]);
    }

    public function show(Request $request, Tenant $workspace, string $connection, string $connection_kind, PartyConnectionQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = ConnectionKind::from($connection_kind);
        $record = $queries->find($request->user(), $workspace, $kind, $connection);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('connections/Show', ['connectionKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $kind, $record), 'revisions' => $queries->revisions($request->user(), $workspace, $kind, $record)]);
    }

    public function edit(Request $request, Tenant $workspace, string $connection, string $connection_kind, PartyConnectionQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = ConnectionKind::from($connection_kind);
        $record = $queries->find($request->user(), $workspace, $kind, $connection);
        Gate::authorize('update', [$record, $workspace, $kind]);

        return Inertia::render('connections/Edit', ['connectionKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $kind, $record), 'choices' => $queries->choices($request->user(), $workspace, $kind, $record)]);
    }

    public function update(Request $request, Tenant $workspace, string $connection, string $connection_kind, SavePartyConnection $action)
    {
        $kind = ConnectionKind::from($connection_kind);
        $record = $action->execute($request->user(), $workspace, $kind, $connection, $request->all());

        return to_route($kind->route().'.show', [$workspace, $record->id]);
    }
}
