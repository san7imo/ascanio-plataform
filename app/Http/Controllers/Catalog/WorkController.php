<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\WorkRequest;
use App\Modules\Catalog\Actions\SaveWork;
use App\Modules\Catalog\Data\WorkInput;
use App\Modules\Catalog\Models\Work;
use App\Modules\Catalog\Queries\WorkQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceAccess;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class WorkController extends Controller
{
    public function index(Request $request, Tenant $workspace, WorkQueries $queries, WorkspaceQueries $spaces)
    {
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('works/Index', ['workspace' => $spaces->projection($workspace), 'works' => $queries->listing($request->user(), $workspace, $request->string('search')->toString()), 'search' => $request->string('search')->toString(), 'canCreate' => Gate::allows('create', [Work::class, $workspace])]);
    }

    public function create(Request $request, Tenant $workspace, WorkQueries $queries, WorkspaceQueries $spaces)
    {
        Gate::authorize('create', [Work::class, $workspace]);

        return Inertia::render('works/Edit', ['workspace' => $spaces->projection($workspace), 'work' => null, 'choices' => $queries->formChoices($request->user(), $workspace, null)]);
    }

    public function store(WorkRequest $request, Tenant $workspace, SaveWork $action)
    {
        $work = $action->execute($request->user(), $workspace, null, $request->safe()->only(WorkInput::FIELDS));

        return to_route('works.show', [$workspace, $work->id]);
    }

    public function show(Request $request, Tenant $workspace, string $work, WorkQueries $queries, WorkspaceQueries $spaces, WorkspaceAccess $access)
    {
        $record = $queries->find($request->user(), $workspace, $work);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('works/Show', ['workspace' => $spaces->projection($workspace), 'work' => $queries->detail($request->user(), $workspace, $record),
            'revisions' => $access->allows($request->user(), $workspace, 'catalog.work.view') ? $queries->revisions($request->user(), $workspace, $record) : null]);
    }

    public function edit(Request $request, Tenant $workspace, string $work, WorkQueries $queries, WorkspaceQueries $spaces)
    {
        $record = $queries->find($request->user(), $workspace, $work);
        Gate::authorize('update', [$record, $workspace]);

        return Inertia::render('works/Edit', ['workspace' => $spaces->projection($workspace), 'work' => $queries->detail($request->user(), $workspace, $record), 'choices' => $queries->formChoices($request->user(), $workspace, $record)]);
    }

    public function update(WorkRequest $request, Tenant $workspace, string $work, SaveWork $action)
    {
        $record = $action->execute($request->user(), $workspace, $work, $request->safe()->only(WorkInput::FIELDS));

        return to_route('works.show', [$workspace, $record->id]);
    }
}
