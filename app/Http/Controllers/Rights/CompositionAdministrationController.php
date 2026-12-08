<?php

namespace App\Http\Controllers\Rights;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use App\Modules\Rights\Actions\SaveCompositionAdministration;
use App\Modules\Rights\Models\CompositionAdministration;
use App\Modules\Rights\Queries\CompositionAdministrationQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CompositionAdministrationController extends Controller
{
    public function index(Request $request, Tenant $workspace, CompositionAdministrationQueries $queries, WorkspaceQueries $spaces)
    {
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('composition-administrations/Index', ['workspace' => $spaces->projection($workspace), 'records' => $queries->listing($request->user(), $workspace, $request->string('search')->toString()), 'search' => $request->string('search')->toString(), 'canCreate' => Gate::allows('create', [CompositionAdministration::class, $workspace])]);
    }

    public function create(Request $request, Tenant $workspace, CompositionAdministrationQueries $queries, WorkspaceQueries $spaces)
    {
        Gate::authorize('create', [CompositionAdministration::class, $workspace]);

        return Inertia::render('composition-administrations/Edit', ['workspace' => $spaces->projection($workspace), 'record' => null, 'choices' => $queries->choices($request->user(), $workspace, null)]);
    }

    public function store(Request $request, Tenant $workspace, SaveCompositionAdministration $action)
    {
        $record = $action->execute($request->user(), $workspace, null, $request->all());

        return to_route('composition-administrations.show', [$workspace, $record->id]);
    }

    public function show(Request $request, Tenant $workspace, string $administration, CompositionAdministrationQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $administration);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('composition-administrations/Show', ['workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $record), 'revisions' => $queries->revisions($request->user(), $workspace, $record)]);
    }

    public function edit(Request $request, Tenant $workspace, string $administration, CompositionAdministrationQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $administration);
        Gate::authorize('update', [$record, $workspace]);

        return Inertia::render('composition-administrations/Edit', ['workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $record), 'choices' => $queries->choices($request->user(), $workspace, $record)]);
    }

    public function update(Request $request, Tenant $workspace, string $administration, SaveCompositionAdministration $action)
    {
        $record = $action->execute($request->user(), $workspace, $administration, $request->all());

        return to_route('composition-administrations.show', [$workspace, $record->id]);
    }
}
