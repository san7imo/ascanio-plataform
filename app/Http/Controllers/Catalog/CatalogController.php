<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogRequest;
use App\Modules\Catalog\Actions\SaveArtistProfile;
use App\Modules\Catalog\Actions\SaveRecording;
use App\Modules\Catalog\Actions\SaveRelease;
use App\Modules\Catalog\Data\CatalogInput;
use App\Modules\Catalog\Data\CatalogKind;
use App\Modules\Catalog\Queries\CatalogQueries;
use App\Modules\IdentityAccess\Models\Tenant;
use App\Modules\IdentityAccess\Queries\WorkspaceQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CatalogController extends Controller
{
    public function index(Request $request, Tenant $workspace, string $catalog_kind, CatalogQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = CatalogKind::from($catalog_kind);
        $request->validate(['search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('catalog/Index', ['catalogKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'records' => $queries->listing($request->user(), $workspace, $kind, $request->string('search')->toString()), 'search' => $request->string('search')->toString(), 'canCreate' => Gate::allows('create', [$kind->model(), $workspace])]);
    }

    public function create(Request $request, Tenant $workspace, string $catalog_kind, CatalogQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = CatalogKind::from($catalog_kind);
        Gate::authorize('create', [$kind->model(), $workspace]);

        return Inertia::render($kind === CatalogKind::Release ? 'catalog/ReleaseEdit' : 'catalog/Edit', ['catalogKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => null, 'choices' => $queries->choices($request->user(), $workspace, $kind, null)]);
    }

    public function store(CatalogRequest $request, Tenant $workspace, string $catalog_kind, SaveRecording $recordings, SaveArtistProfile $profiles, SaveRelease $releases)
    {
        $kind = $request->catalogKind();
        $record = (match ($kind) {
            CatalogKind::Recording => $recordings, CatalogKind::ArtistProfile => $profiles, CatalogKind::Release => $releases
        })->execute($request->user(), $workspace, null, $request->safe()->only(CatalogInput::fields($kind)));

        return to_route($kind->route().'.show', [$workspace, $record->id]);
    }

    public function show(Request $request, Tenant $workspace, string $resource, string $catalog_kind, CatalogQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = CatalogKind::from($catalog_kind);
        $record = $queries->find($request->user(), $workspace, $kind, $resource);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);

        return Inertia::render('catalog/Show', ['catalogKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $kind, $record), 'revisions' => $queries->revisions($request->user(), $workspace, $kind, $record)]);
    }

    public function edit(Request $request, Tenant $workspace, string $resource, string $catalog_kind, CatalogQueries $queries, WorkspaceQueries $spaces)
    {
        $kind = CatalogKind::from($catalog_kind);
        $record = $queries->find($request->user(), $workspace, $kind, $resource);
        Gate::authorize('update', [$record, $workspace]);

        return Inertia::render($kind === CatalogKind::Release ? 'catalog/ReleaseEdit' : 'catalog/Edit', ['catalogKind' => $kind->value, 'workspace' => $spaces->projection($workspace), 'record' => $queries->detail($request->user(), $workspace, $kind, $record), 'choices' => $queries->choices($request->user(), $workspace, $kind, $record)]);
    }

    public function update(CatalogRequest $request, Tenant $workspace, string $resource, string $catalog_kind, SaveRecording $recordings, SaveArtistProfile $profiles, SaveRelease $releases)
    {
        $kind = $request->catalogKind();
        $record = (match ($kind) {
            CatalogKind::Recording => $recordings, CatalogKind::ArtistProfile => $profiles, CatalogKind::Release => $releases
        })->execute($request->user(), $workspace, $resource, $request->safe()->only(CatalogInput::fields($kind)));

        return to_route($kind->route().'.show', [$workspace, $record->id]);
    }
}
