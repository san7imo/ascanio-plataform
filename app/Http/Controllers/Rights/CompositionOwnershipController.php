<?php

namespace App\Http\Controllers\Rights;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Data\SensitiveProof;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use App\Modules\Rights\Actions\CopyCompositionOwnership;
use App\Modules\Rights\Actions\ReviewCompositionOwnership;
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
        $request->validate(['page' => ['nullable', 'integer', 'min:1'], 'reviews_page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('ownerships/Show', ['workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $record), 'revisions' => $queries->revisions($request->user(), $workspace, $record), 'reviews' => $queries->reviews($request->user(), $workspace, $record), 'mfaReady' => (bool) ($request->user()->two_factor_secret && $request->user()->two_factor_confirmed_at)]);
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

    public function review(Request $request, Tenant $workspace, string $ownership, ReviewCompositionOwnership $action)
    {
        return $this->transition($request, $workspace, $ownership, $action, false);
    }

    public function activate(Request $request, Tenant $workspace, string $ownership, ReviewCompositionOwnership $action)
    {
        return $this->transition($request, $workspace, $ownership, $action, true);
    }

    private function transition(Request $request, Tenant $workspace, string $ownership, ReviewCompositionOwnership $action, bool $activate)
    {
        $request->validate(['password' => ['required', 'string', 'max:1000'], 'code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        $action->execute($request->user(), $workspace, $ownership, $request->except(['password', 'code', '_token', '_method']), new SensitiveProof($request->string('password')->toString(), $request->string('code')->toString()), $activate);

        return to_route('composition-ownerships.show', [$workspace, $ownership]);
    }

    public function correct(Request $request, Tenant $workspace, string $ownership, CopyCompositionOwnership $action)
    {
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $draft = $action->execute($request->user(), $workspace, $ownership, $request->integer('version'));

        return to_route('composition-ownerships.edit', [$workspace, $draft->id]);
    }
}
