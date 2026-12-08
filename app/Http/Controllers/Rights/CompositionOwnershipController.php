<?php

namespace App\Http\Controllers\Rights;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use App\Modules\Rights\Actions\SaveCompositionOwnership;
use App\Modules\Rights\Models\CompositionOwnership;
use App\Modules\Rights\Queries\CompositionOwnershipQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CompositionOwnershipController extends Controller
{
    public function index(Request $request, Tenant $workspace, CompositionOwnershipQueries $queries, WorkspaceQueries $spaces)
    {
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('ownerships/Index', ['workspace' => $spaces->projection($workspace), 'records' => $queries->listing($request->user(), $workspace, $request->string('search')->toString()), 'search' => $request->string('search')->toString(), 'canCreate' => Gate::allows('create', [CompositionOwnership::class, $workspace])]);
    }

    public function create(Request $request, Tenant $workspace, CompositionOwnershipQueries $queries, WorkspaceQueries $spaces)
    {
        Gate::authorize('create', [CompositionOwnership::class, $workspace]);

        return Inertia::render('ownerships/Edit', ['workspace' => $spaces->projection($workspace), 'record' => null, 'choices' => $queries->choices($request->user(), $workspace, null)]);
    }

    public function store(Request $request, Tenant $workspace, SaveCompositionOwnership $action)
    {
        $record = $action->execute($request->user(), $workspace, null, $request->all());

        return to_route('composition-ownerships.show', [$workspace, $record->id]);
    }

    public function show(Request $request, Tenant $workspace, string $ownership, CompositionOwnershipQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $ownership);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('ownerships/Show', ['workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $record), 'revisions' => $queries->revisions($request->user(), $workspace, $record)]);
    }

    public function edit(Request $request, Tenant $workspace, string $ownership, CompositionOwnershipQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $ownership);
        Gate::authorize('update', [$record, $workspace]);

        return Inertia::render('ownerships/Edit', ['workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $record), 'choices' => $queries->choices($request->user(), $workspace, $record)]);
    }

    public function update(Request $request, Tenant $workspace, string $ownership, SaveCompositionOwnership $action)
    {
        $record = $action->execute($request->user(), $workspace, $ownership, $request->all());

        return to_route('composition-ownerships.show', [$workspace, $record->id]);
    }
}
